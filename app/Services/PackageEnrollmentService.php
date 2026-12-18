<?php

namespace App\Services;

use App\Models\Grade;
use App\Models\LessonAccess;
use App\Models\Package;
use App\Models\PackageAccessRequest;
use App\Models\Subject;
use App\Models\StoreSubjectRequest;
use App\Models\User;
use Illuminate\Support\Carbon;

class PackageEnrollmentService
{
    public function submitRequest(Package $package, int $userId, int $duration, string $source, ?Carbon $expiry = null): bool
    {
        abort_unless($package->whole_package && $package->items->isNotEmpty(), 422, 'This package is no longer available.');

        $pending = PackageAccessRequest::where('user_id', $userId)->where('package_id', $package->id)
            ->where('source', $source)->where('status', 'pending')->first();
        if ($pending) {
            abort_unless($source === LessonAccess::CLASSROOM || (int) $pending->duration_months === $duration, 409, 'A request for this package is already awaiting tutor approval.');

            return false;
        }

        PackageAccessRequest::create([
            'user_id' => $userId,
            'package_id' => $package->id,
            'package_name' => $package->name,
            'grade_name' => $package->grade->name,
            'group_in_my_courses' => $package->group_in_my_courses,
            'my_courses_group_name' => $package->my_courses_group_name,
            'subjects' => $this->subjects($package),
            'duration_months' => $duration,
            'expires_at' => $expiry,
            'requested_price' => $source === LessonAccess::CLASSROOM ? 0 : $package->wholePriceForDuration($duration),
            'status' => 'pending',
            'source' => $source,
        ]);

        return true;
    }

    public function subjects(Package $package): array
    {
        $package->loadMissing('items.subject');

        return $package->items->map(function ($item) use ($package) {
            abort_unless($item->subject, 409, 'A subject in this package is no longer available.');

            return [
                'subject_id' => $item->subject_id,
                'grade_id' => $item->grade_id ?? $package->grade_id,
                'name' => $item->subject->name,
            ];
        })->values()->all();
    }

    public function syncAddedSubjects(Package $package): void
    {
        $subjects = $this->subjects($package);
        $key = fn ($subject) => $subject['grade_id'].':'.$subject['subject_id'];

        $requests = PackageAccessRequest::where('package_id', $package->id)
            ->whereIn('status', ['pending', 'accepted'])
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->lazyById();

        foreach ($requests as $request) {
            $existing = array_fill_keys(array_map($key, $request->subjects), true);
            $added = array_values(array_filter($subjects, fn ($subject) => !isset($existing[$key($subject)])));
            if (!$added) {
                continue;
            }

            if ($request->status === 'accepted') {
                $expiry = $request->expires_at ?? $request->updated_at->copy()->addMonths((int) $request->duration_months);
                if (!$expiry->isFuture()) {
                    continue;
                }
                User::query()->lockForUpdate()->findOrFail($request->user_id);
                $this->grantAccess($request, $added, $expiry);
                $request->expires_at = $expiry;
            }
            $request->subjects = array_merge($request->subjects, $added);
            $request->save();
        }
    }

    public function grantAccess(PackageAccessRequest $request, array $subjects, Carbon $expiry): void
    {
        foreach ($subjects as $item) {
            abort_unless(Subject::find($item['subject_id']) && Grade::find($item['grade_id']), 409, 'An included subject or grade is no longer available.');
            $scope = [
                'user_id' => $request->user_id,
                'subject_id' => $item['subject_id'],
                'grade_id' => $item['grade_id'],
                'source' => $request->source,
            ];
            if ($request->source === LessonAccess::CLASSROOM && LessonAccess::forCourse(
                $request->user_id, $item['grade_id'], $item['subject_id']
            )->where('source', LessonAccess::STORE)->active()->exists()) {
                continue;
            }
            $grants = LessonAccess::where($scope)->lockForUpdate()->get();
            $grant = $grants->firstWhere('status', 'accepted') ?? $grants->first() ?? new LessonAccess($scope);
            if ($request->source === LessonAccess::STORE) {
                $grant->expireClassroomAccess();
            }
            if ($grants->contains(fn ($grant) => $grant->status === 'accepted'
                && ($grant->expires_at === null || $grant->expires_at->gte($expiry)))) {
                continue;
            }
            $grant->fill([
                'status' => 'accepted',
                'duration_months' => $request->duration_months,
                'expires_at' => $expiry,
            ]);
            $grant->save();
            StoreSubjectRequest::pendingForAccess([$grant->id])->update(['status' => 'accepted']);
        }
    }
}
