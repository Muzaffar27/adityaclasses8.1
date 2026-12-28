<?php

namespace App\Services;

use App\Models\CourseRegistration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class RegistrationCapacity
{
    // These two catalogue entries use the same Saturday classroom.
    private const SHARED_GRADES = ['Grade 12', 'Grade 13'];
    private const SHARED_SUBJECT = 'Mathematics (Sub)';

    public function limitGrades(string $grade, string $subject): array
    {
        return $subject === self::SHARED_SUBJECT && in_array($grade, self::SHARED_GRADES, true)
            ? self::SHARED_GRADES : [$grade];
    }

    // Acquire locks before the first consistent read in the transaction so a
    // waiting submission sees the seats taken by the preceding commit.
    public function lockLimits(): void
    {
        DB::table('registration_capacities')->orderBy('grade')->orderBy('subject')->lockForUpdate()->get();
        DB::table('registration_batch_capacities')->orderBy('grade')->orderBy('subject')->orderBy('batch')->lockForUpdate()->get();
    }

    public function overview(?string $gradeFilter = null): array
    {
        abort_unless(Schema::hasTable('registration_capacities') && Schema::hasTable('registration_batch_capacities'), 503, 'Capacity setup is pending.');
        $capacities = DB::table('registration_capacities')->get()->groupBy('grade');
        $batchCapacities = DB::table('registration_batch_capacities')->get()->groupBy('grade');
        $classes = [];
        foreach (config('registration.catalogue') as $grade => $entry) {
            $limits = ($capacities[$grade] ?? collect())->keyBy('subject');
            $batchLimits = ($batchCapacities[$grade] ?? collect())->groupBy('subject');
            foreach ($entry['courses'] as $course) {
                $subject = $course['name'];
                $combinedLimit = isset($limits[$subject]) ? (int) $limits[$subject]->capacity : null;
                $multiple = count($course['options']) > 1;
                $options = $course['options'];
                if ($multiple) $options[] = ['id' => 'unassigned', 'label' => 'Batch unspecified', 'meetings' => []];
                $subjectLimits = ($batchLimits[$subject] ?? collect())->keyBy('batch');
                foreach ($options as $option) {
                    $batch = $option['id'];
                    $classes[$grade][$subject][$batch] = [
                        'grade' => $grade, 'subject' => $subject,
                        'batch' => $batch, 'batch_label' => $option['label'], 'meetings' => $option['meetings'],
                        'capacity' => $multiple
                            ? (isset($subjectLimits[$batch]) ? (int) $subjectLimits[$batch]->capacity : null)
                            : $combinedLimit,
                        'legacy_capacity' => $multiple && $batch !== 'unassigned' ? $combinedLimit : null,
                        'face_to_face' => 0, 'online' => 0, 'unknown' => 0,
                    ];
                }
            }
        }
        $registrations = CourseRegistration::select('id', 'details');
        if ($gradeFilter !== null) {
            $registrations->whereIn('details->grade', $this->limitGrades($gradeFilter, self::SHARED_SUBJECT));
        }
        foreach ($registrations->lazyById(250) as $registration) {
            $grade = $registration->details['grade'] ?? '';
            foreach ($registration->subjectAttendance() as $subject => $mode) {
                $batch = $registration->subjectBatch($subject);
                if (! isset($classes[$grade][$subject][$batch])) continue;
                $key = match ($mode) {
                    'Face-to-face' => 'face_to_face',
                    'Online' => 'online',
                    default => 'unknown',
                };
                $classes[$grade][$subject][$batch][$key]++;
            }
        }
        $shared = collect(self::SHARED_GRADES)->mapWithKeys(fn ($grade) => [
            $grade => $classes[$grade][self::SHARED_SUBJECT]['standard'],
        ]);
        // If earlier limits disagree, use the smaller until staff set the shared limit.
        foreach (self::SHARED_GRADES as $grade) {
            $classes[$grade][self::SHARED_SUBJECT]['standard']['capacity'] = $shared->min('capacity');
            $classes[$grade][self::SHARED_SUBJECT]['standard']['shared_counts'] = $shared->map(fn ($item) => $item['face_to_face'])->all();
        }

        return collect($classes)->flatMap(fn ($subjects) => collect($subjects)->flatMap(fn ($batches) => array_values($batches)))
            ->filter(fn ($item) => $item['batch'] !== 'unassigned' || $item['face_to_face'] + $item['online'] + $item['unknown'] > 0)
            ->values()->all();
    }

    public function availability(string $grade): array
    {
        $courses = config('registration.catalogue')[$grade]['courses'];
        $ids = array_flip(array_map(fn ($course) => $course['name'], $courses));
        $remaining = [];
        foreach ($this->overview($grade) as $row) {
            if ($row['grade'] !== $grade || $row['batch'] === 'unassigned') continue;
            $limit = $row['capacity'];
            $taken = isset($row['shared_counts']) ? array_sum($row['shared_counts']) : $row['face_to_face'];
            $remaining[$ids[$row['subject']]][$row['batch']] = $limit === null ? null : max(0, $limit - $taken);
        }
        return $remaining;
    }

    public function checkSeats(CourseRegistration $registration, array $subjects): void
    {
        if (! $subjects) return;
        $grade = $registration->details['grade'];
        $remaining = $this->availability($grade);
        foreach (config('registration.catalogue')[$grade]['courses'] as $id => $course) {
            if (! in_array($course['name'], $subjects, true)) continue;
            $batch = $registration->subjectBatch($course['name']);
            if (($remaining[$id][$batch] ?? null) === 0) {
                throw ValidationException::withMessages([
                    'attendance_modes.'.$id => $course['name'].' is fully booked for this time. Choose another batch if available, or select Online.',
                ]);
            }
        }
    }
}
