<?php

namespace App\Http\Controllers;

use App\Models\LessonAccess;
use App\Models\Package;
use App\Models\User;
use App\Services\ClassroomTopicAccess;
use App\Services\PackageEnrollmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

class ClassroomAccessController extends Controller
{
    public function catalog(Request $request)
    {
        $data = $request->validate(['grade_id' => 'sometimes|integer|exists:grades,id']);

        $packages = Package::with(['grade:id,name', 'items.subject:id,name', 'items.grade:id,name'])
            ->when(isset($data['grade_id']), fn ($query) => $query->where('grade_id', $data['grade_id']))
            ->whereHas('items.subject')->orderBy('name')->orderBy('id')->get()
            ->reject(fn (Package $package) => $package->whole_package && $package->items->contains(fn ($item) => !$item->subject));

        return $packages->map(fn (Package $package) => [
                'id' => $package->id,
                'name' => $package->name,
                'grade_id' => $package->grade_id,
                'grade_name' => $package->grade->name,
                'whole_package' => $package->whole_package,
                'items' => $package->items->filter(fn ($item) => $item->subject)->map(fn ($item) => [
                    'id' => $item->id,
                    'subject_id' => $item->subject_id,
                    'subject' => $item->subject->name,
                    'grade_id' => $item->grade_id ?? $package->grade_id,
                    'grade_name' => $item->grade?->name ?? $package->grade->name,
                ])->values(),
            ])->values();
    }

    public function store(Request $request, PackageEnrollmentService $enrollments)
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['student', 'tutor', 'admin'], true), 403);

        $data = validator([
            'selections' => $request->input('selections', [$request->only('package_id', 'item_ids')]),
        ], [
            'selections' => 'required|array|min:1',
            'selections.*' => 'required|array',
            'selections.*.package_id' => 'required|integer',
            'selections.*.item_ids' => 'sometimes|array|min:1',
            'selections.*.item_ids.*' => 'integer|distinct',
        ])->validate();

        // December registrations belong to the next school year.
        $today = now();
        $expiry = $today->copy()->setDate($today->year, 11, 30)->endOfDay();
        if ($expiry->isPast()) {
            $expiry->addYear();
        }

        $created = DB::transaction(function () use ($user, $data, $enrollments, $expiry) {
            $packages = Package::with('items.subject')->orderBy('id')->lockForUpdate()
                ->findOrFail(array_column($data['selections'], 'package_id'))->keyBy('id');
            User::query()->lockForUpdate()->findOrFail($user->id);

            $created = 0;
            foreach ($data['selections'] as $selection) {
                $package = $packages->get($selection['package_id']);
                $created += $package->whole_package
                    ? (int) $enrollments->submitRequest($package, $user->id, 0, LessonAccess::CLASSROOM, $expiry)
                    : $this->requestSubjects($package, $user->id, $expiry, $selection['item_ids'] ?? []);
            }

            return $created;
        }, 3);

        return response()->json(['message' => $created
            ? 'Request sent. Your tutor will review it.'
            : 'You already have classroom access or a pending request for this selection.']);
    }

    private function requestSubjects(Package $package, int $userId, Carbon $expiry, array $selected): int
    {
        $items = $package->items->whereIn('id', $selected)->filter(fn ($item) => $item->subject);
        abort_unless($items->count() === count($selected), 422, 'A selected subject is no longer available in this package.');
        abort_if($items->isEmpty(), 422, 'Select at least one subject.');

        $created = 0;
        foreach ($items as $item) {
            $scope = [
                'user_id' => $userId,
                'grade_id' => $item->grade_id ?? $package->grade_id,
                'subject_id' => $item->subject_id,
                'source' => LessonAccess::CLASSROOM,
            ];

            $requests = LessonAccess::where($scope);
            if (LessonAccess::forCourse($userId, $scope['grade_id'], $scope['subject_id'])->active()->exists()
                || $requests->where('status', 'pending')->exists()) {
                continue;
            }

            LessonAccess::create($scope + ['duration_months' => 0, 'expires_at' => $expiry]);
            $created++;
        }

        return $created;
    }

    public function courses(Request $request)
    {
        $this->authorizeStaff($request);

        $courses = LessonAccess::with(['grade:id,name', 'subject:id,name'])
            ->where('source', LessonAccess::CLASSROOM)->active()
            ->select('grade_id', 'subject_id')->distinct()->orderBy('grade_id')->orderBy('subject_id')->get();

        return response()->json($courses, 200, ['Cache-Control' => 'private, no-store']);
    }

    public function topics(Request $request, int $grade, int $subject, ClassroomTopicAccess $access)
    {
        $this->authorizeCourse($request, $grade, $subject);

        return response()->json($access->topics($grade, $subject), 200, ['Cache-Control' => 'private, no-store']);
    }

    public function release(Request $request, int $grade, int $subject, ClassroomTopicAccess $access)
    {
        $this->authorizeCourse($request, $grade, $subject);
        $data = $request->validate(['topic' => 'required|string|max:255']);
        $access->setVisibility($grade, $subject, $data['topic'], true);

        return response()->noContent();
    }

    public function updateVisibility(Request $request, int $grade, int $subject, ClassroomTopicAccess $access)
    {
        $this->authorizeStaff($request);
        $data = $request->validate(['topic' => 'required|string|max:255', 'visible' => 'required|boolean']);

        return response()->json($access->setVisibility($grade, $subject, $data['topic'], (bool) $data['visible']));
    }

    private function authorizeCourse(Request $request, int $grade, int $subject): void
    {
        $this->authorizeStaff($request);
        abort_unless(LessonAccess::where('source', LessonAccess::CLASSROOM)->where('grade_id', $grade)
            ->where('subject_id', $subject)->active()->exists(), 404);
    }

    private function authorizeStaff(Request $request): void
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);
    }
}
