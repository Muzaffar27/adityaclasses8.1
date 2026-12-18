<?php

namespace App\Http\Controllers;

use App\Models\Grade;
use App\Models\LessonAccess;
use App\Models\Package;
use App\Models\StoreSubjectRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LessonAccessController extends Controller
{
    private const VALID_DURATIONS = [3, 6, 12];

    public function count(Request $request)
    {
        return response()->json([
            'count' => LessonAccess::where('status', 'pending')->count()
        ]);
    }

    public function request(Request $request)
    {
        $userId = auth()->id();
        $requests = $this->normalizedAccessRequests($request);

        if ($requests->isEmpty()) {
            return response()->json([
                'message' => 'No valid access request found'
            ], 422);
        }

        DB::transaction(function () use ($requests, $userId) {
            User::query()->lockForUpdate()->findOrFail($userId);
            foreach ($requests as $accessRequest) {
                $query = LessonAccess::where([
                    'user_id' => $userId,
                    'subject_id' => $accessRequest['subject_id'],
                    'grade_id' => $accessRequest['grade_id'],
                    'source' => LessonAccess::STORE,
                ]);

                if ((clone $query)
                    ->active()
                    ->exists()) {
                    continue;
                }

                $existing = (clone $query)
                    ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'refused' THEN 1 ELSE 2 END")
                    ->first();

                if ($existing) {
                    $existing->update([
                        'status' => 'pending',
                        'duration_months' => $accessRequest['duration_months'],
                        'requested_price' => $accessRequest['requested_price'],
                        'submitted_source' => null,
                        'expires_at' => null,
                    ]);
                    StoreSubjectRequest::record($existing);
                    continue;
                }

                $access = LessonAccess::create([
                    'user_id' => $userId,
                    'subject_id' => $accessRequest['subject_id'],
                    'grade_id' => $accessRequest['grade_id'],
                    'source' => LessonAccess::STORE,
                    'status' => 'pending',
                    'duration_months' => $accessRequest['duration_months'],
                    'requested_price' => $accessRequest['requested_price'],
                ]);
                StoreSubjectRequest::record($access);
            }
        });

        return response()->json([
            'message' => 'Request processed'
        ]);
    }

    public function move(Request $request, LessonAccess $access)
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);
        $data = $request->validate(['source' => 'required|in:classroom,store', 'duration_months' => 'sometimes|required|integer|min:1|max:12']);

        $updated = DB::transaction(function () use ($access, $data) {
            User::query()->lockForUpdate()->findOrFail($access->user_id);
            $access = LessonAccess::query()->lockForUpdate()->findOrFail($access->id);
            abort_unless($access->status === 'pending', 409, 'Only pending requests can be moved.');

            if (isset($data['duration_months'])) {
                abort_unless($data['source'] === LessonAccess::STORE && $access->source === LessonAccess::STORE,
                    409, 'Access length can only be changed for pending online store requests. Refresh the queue.');
                $access->update(['duration_months' => $data['duration_months'], 'expires_at' => null]);
            }

            if ($access->source !== $data['source']) {
                $conflict = LessonAccess::where([
                    'user_id' => $access->user_id,
                    'grade_id' => $access->grade_id,
                    'subject_id' => $access->subject_id,
                    'source' => $data['source'],
                ])->where(function ($query) {
                    $query->where('status', 'pending')->orWhere(fn ($active) => $active->active());
                })->exists();
                abort_if($conflict, 409, 'This account already has a pending request or active access for this subject in the destination queue.');

                $access->update([
                    'submitted_source' => $access->submitted_source ?? $access->source,
                    'source' => $data['source'],
                ]);
                StoreSubjectRequest::pendingForAccess([$access->id])->update(['source' => $access->source]);
            }

            return $access->only('id', 'source', 'submitted_source', 'duration_months', 'expires_at');
        }, 3);

        return response()->json($updated);
    }

    public function accept(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);
        $data = $request->validate(['id' => 'required|integer', 'source' => 'sometimes|required|in:classroom,store', 'grade_id' => 'sometimes|required|integer|exists:grades,id']);
        DB::transaction(function () use ($data) {
            $access = $this->lockRequests([$data['id']], $data['source'] ?? null)->first();
            if (!Grade::whereKey($access->grade_id)->exists()) {
                abort_unless($access->status === 'pending' && isset($data['grade_id']), 422, 'Choose a grade before accepting this request.');
                abort_if(LessonAccess::where('user_id', $access->user_id)
                    ->where('subject_id', $access->subject_id)->where('grade_id', $data['grade_id'])
                    ->where('source', $access->source)->exists(), 409, 'This student already has an access record for the selected grade and subject. Review the existing record before accepting.');
                $access->update(['grade_id' => $data['grade_id']]);
                if (($access->submitted_source ?? $access->source) === LessonAccess::STORE) {
                    StoreSubjectRequest::record($access);
                }
            }
            $this->approve($access);
        }, 3);

        return response()->json(['message' => 'Accepted']);
    }

    public function acceptMultiple(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);
        $data = $request->validate(['ids' => 'required|array|min:1', 'ids.*' => 'required|integer|distinct', 'source' => 'sometimes|required|in:classroom,store']);
        DB::transaction(function () use ($data) {
            $this->lockRequests($data['ids'], $data['source'] ?? null)->each(fn ($access) => $this->approve($access));
        }, 3);

        return response()->json(['message' => 'Accepted']);
    }

    private function approve(LessonAccess $access): void
    {
        abort_unless(Grade::whereKey($access->grade_id)->exists(), 422, 'Choose a grade before accepting this request.');
        $expiry = (int) $access->duration_months === 0 ? $access->expires_at : now()->addMonths($access->duration_months);
        abort_if(!$expiry || $expiry->isPast(), 409, 'The requested school year has ended.');

        if ($access->source === LessonAccess::CLASSROOM) {
            abort_if(LessonAccess::forCourse($access->user_id, $access->grade_id, $access->subject_id)
                ->where('source', LessonAccess::STORE)->active()->exists(),
                409, 'Online Store access is already active for this subject.');
        } else {
            $access->expireClassroomAccess();
        }

        $query = $access->source === LessonAccess::CLASSROOM
            ? LessonAccess::whereKey($access->id)->where('status', 'pending')
            : LessonAccess::where([
                'user_id' => $access->user_id,
                'subject_id' => $access->subject_id,
                'grade_id' => $access->grade_id,
                'source' => LessonAccess::STORE,
            ]);

        $affectedIds = (clone $query)->pluck('id');
        $query->update([
            'status' => 'accepted',
            'duration_months' => $access->duration_months,
            'requested_price' => $access->requested_price,
            'expires_at' => $expiry,
            'updated_at' => now(),
        ]);
        StoreSubjectRequest::pendingForAccess($affectedIds)->update(['status' => 'accepted']);
    }

    private function lockRequests(array $ids, ?string $source): Collection
    {
        $userIds = LessonAccess::whereIn('id', $ids)->pluck('user_id')->unique();
        User::whereIn('id', $userIds)->orderBy('id')->lockForUpdate()->get(['id']);
        $rows = LessonAccess::query()->orderBy('id')->lockForUpdate()->findOrFail($ids);
        if ($source !== null) {
            abort_if($rows->contains(fn ($row) => $row->source !== $source || $row->status !== 'pending'),
                409, 'A request has moved or already been reviewed. Refresh the queue.');
        }

        return $rows;
    }

    public function refuseMultiple(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);
        $data = $request->validate(['ids' => 'required|array|min:1', 'ids.*' => 'required|integer|distinct', 'source' => 'sometimes|required|in:classroom,store']);
        $this->refuseRequests($data['ids'], $data['source'] ?? null);

        return response()->json(['message' => 'Refused']);
    }

    public function refuse(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);
        $data = $request->validate(['id' => 'required|integer', 'source' => 'sometimes|required|in:classroom,store']);
        $this->refuseRequests([$data['id']], $data['source'] ?? null);

        return response()->json(['message' => 'Refused']);
    }

    private function refuseRequests(array $ids, ?string $source): void
    {
        DB::transaction(function () use ($ids, $source) {
            $rows = $this->lockRequests($ids, $source);
            foreach ($rows as $access) {
                if ($access->status === 'pending' && !$access->grade && ($access->submitted_source ?? $access->source) === LessonAccess::STORE) {
                    StoreSubjectRequest::record($access);
                }
            }
            LessonAccess::whereIn('id', $ids)
                ->where(fn ($query) => $query->where('source', LessonAccess::STORE)->orWhere('status', 'pending'))
                ->update(['status' => 'refused']);
            StoreSubjectRequest::pendingForAccess($ids)->update(['status' => 'refused']);
        }, 3);
    }

    public function destroy(Request $request, $id)
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);
        DB::transaction(function () use ($id) {
            $access = LessonAccess::findOrFail($id);
            User::query()->lockForUpdate()->findOrFail($access->user_id);
            $access = LessonAccess::lockForUpdate()->findOrFail($id);
            StoreSubjectRequest::pendingForAccess([$access->id])->update(['status' => 'removed']);
            $access->delete();
        });

        return response()->json(['message' => 'Removed']);
    }

    public function leaveCourse(Request $request, int $grade, int $subject)
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);

        LessonAccess::where('user_id', $request->user()->id)
            ->where('grade_id', $grade)
            ->where('subject_id', $subject)
            ->active()
            ->update(['expires_at' => now()]);

        return response()->noContent();
    }

    public function listRequests(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);

        $requests = DB::table('lesson_access')
            ->join('users', 'lesson_access.user_id', '=', 'users.id')
            ->join('subjects', 'lesson_access.subject_id', '=', 'subjects.id')
            ->leftJoin('grades', 'lesson_access.grade_id', '=', 'grades.id')
            ->select(
                'lesson_access.id',
                'lesson_access.status',
                'lesson_access.source',
                'lesson_access.submitted_source',
                'lesson_access.duration_months',
                'lesson_access.requested_price',
                'lesson_access.expires_at',
                'users.id as student_id',
                'users.name as student_name',
                'subjects.name as subject_name',
                'grades.name as grade_name'
            )
            ->where('lesson_access.status', 'pending')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('lesson_access as accepted_access')
                    ->whereColumn('accepted_access.user_id', 'lesson_access.user_id')
                    ->whereColumn('accepted_access.subject_id', 'lesson_access.subject_id')
                    ->whereColumn('accepted_access.grade_id', 'lesson_access.grade_id')
                    ->whereColumn('accepted_access.source', 'lesson_access.source')
                    ->where('accepted_access.status', 'accepted')
                    ->where(function ($query) {
                        $query->whereNull('accepted_access.expires_at')
                            ->orWhere('accepted_access.expires_at', '>', now());
                    });
            })
            ->latest('lesson_access.created_at')
            ->get();

        return response()->json($requests, 200, ['Cache-Control' => 'private, no-store']);
    }

    private function normalizedAccessRequests(Request $request)
    {
        $payload = $request->all();

        $items = isset($payload['package_id']) || isset($payload['subject_id'], $payload['grade_id'])
            ? [$payload]
            : array_values($payload);

        // Prices come from the saved package, never the student's submitted amount.
        validator(['items' => $items], [
            'items' => 'required|array|min:1',
            'items.*' => 'required|array',
            'items.*.package_id' => 'required|integer|exists:packages,id',
            'items.*.package_item_id' => 'required|integer',
            'items.*.duration_months' => 'required|integer|in:3,6,12',
        ], ['required' => 'Please reload the store and select your package again.'])->validate();
        $packages = Package::with('items')->whereIn('id', array_column($items, 'package_id'))->get()->keyBy('id');
        $items = collect($items)->map(function ($item) use ($packages) {
            $package = $packages->get($item['package_id']);
            abort_unless($package && !$package->whole_package, 422, 'This package must be requested together. Reload the store.');
            $packageItem = $package->items->firstWhere('id', $item['package_item_id']);
            abort_unless($packageItem, 422, 'This subject is no longer in the package. Please reload the store.');
            return [
                'subject_id' => $packageItem->subject_id,
                'grade_id' => $packageItem->grade_id ?? $package->grade_id,
                'duration_months' => (int) $item['duration_months'],
                'requested_price' => $package->pricesForDuration((int) $item['duration_months'])[$packageItem->id],
            ];
        });

        return collect($items)
            ->filter(fn($item) => is_array($item) && isset($item['subject_id'], $item['grade_id']))
            ->map(fn($item) => [
                'subject_id' => (int) $item['subject_id'],
                'grade_id' => (int) $item['grade_id'],
                'duration_months' => (int) ($item['duration_months'] ?? 3),
                'requested_price' => round((float) ($item['requested_price'] ?? 0), 2),
            ])
            ->filter(fn($item) => $item['subject_id'] > 0 && $item['grade_id'] > 0)
            ->filter(fn($item) => in_array($item['duration_months'], self::VALID_DURATIONS, true))
            ->unique(fn($item) => $item['subject_id'] . '-' . $item['grade_id'])
            ->values();
    }
}
