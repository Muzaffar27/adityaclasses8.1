<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CourseRegistration extends Model
{
    protected $fillable = ['submission_id', 'reference', 'payload_hash', 'details', 'acknowledged_at'];

    protected $casts = ['details' => 'array', 'acknowledged_at' => 'datetime', 'workflow_version' => 'integer',
        'staff_updated_at' => 'datetime', 'payment_verified_at' => 'datetime'];

    public static function attendanceLabel(?string $mode): string
    {
        return match ($mode) {
            'online' => 'Online',
            'face_to_face' => 'Face-to-face',
            default => 'Not specified',
        };
    }

    public function subjectAttendance(): array
    {
        $meetings = collect($this->details['timetable'] ?? []);
        $overrides = $this->details['staff_attendance_modes'] ?? [];
        return collect($this->details['subjects'] ?? [])->mapWithKeys(function ($subject) use ($meetings, $overrides) {
            $mode = array_key_exists($subject, $overrides)
                ? $overrides[$subject]
                : ($meetings->firstWhere('subject', $subject)['attendance_mode'] ?? null);
            return [$subject => self::attendanceLabel($mode)];
        })->all();
    }

    public function subjectBatch(string $subject): string
    {
        $courses = config('registration.catalogue')[$this->details['grade'] ?? '']['courses'] ?? [];
        foreach ($courses as $id => $course) {
            if ($course['name'] !== $subject) continue;
            $options = collect($course['options']);
            if ($options->count() === 1) return $options->first()['id'];
            $choice = $this->details['batches'][$id] ?? null;
            if ($options->contains('id', $choice)) return $choice;
            $label = collect($this->details['timetable'] ?? [])->firstWhere('subject', $subject)['batch'] ?? null;
            return $options->firstWhere('label', $label)['id'] ?? 'unassigned';
        }

        return 'unassigned';
    }

    public function staffUpdatedBy()
    {
        return $this->belongsTo(User::class, 'staff_updated_by');
    }

    public function paymentVerifiedBy()
    {
        return $this->belongsTo(User::class, 'payment_verified_by');
    }
}
