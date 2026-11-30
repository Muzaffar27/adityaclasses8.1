<?php

namespace App\Http\Controllers;

use App\Models\Grade;
use App\Models\LessonAccess;
use App\Models\Package;
use App\Models\PackageAccessRequest;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

class PackageAccessController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'package_id' => 'required|integer',
            'duration_months' => 'required|integer|in:3,6,12',
        ]);

        DB::transaction(function () use ($request, $data) {
            $userId = $request->user()->id;
            User::query()->lockForUpdate()->findOrFail($userId);
            $package = Package::with('items.subject', 'grade')->findOrFail($data['package_id']);
            abort_unless($package->whole_package && $package->items->isNotEmpty(), 422, 'This package is no longer available. Reload the store.');

            $pending = PackageAccessRequest::where('user_id', $userId)
                ->where('package_id', $package->id)->where('status', 'pending')->first();
            if ($pending) {
                abort_unless((int) $pending->duration_months === (int) $data['duration_months'], 409, 'A request for this package is already awaiting tutor approval.');
                return;
            }

            $subjects = $package->items->map(function ($item) use ($package) {
                abort_unless($item->subject, 409, 'A subject in this package is no longer available.');
                return [
                    'subject_id' => $item->subject_id,
                    'grade_id' => $item->grade_id ?? $package->grade_id,
                    'name' => $item->subject->name,
                ];
            })->values()->all();

            PackageAccessRequest::create([
                'user_id' => $userId,
                'package_id' => $package->id,
                'package_name' => $package->name,
                'grade_name' => $package->grade->name,
                'group_in_my_courses' => $package->group_in_my_courses,
                'my_courses_group_name' => $package->my_courses_group_name,
                'subjects' => $subjects,
                'duration_months' => $data['duration_months'],
                'requested_price' => $package->wholePriceForDuration((int) $data['duration_months']),
                'status' => 'pending',
            ]);
        });

        return response()->json(['message' => 'Package request submitted']);
    }

    public function index(Request $request)
    {
        $this->authorizeStaff($request);

        return PackageAccessRequest::with('user:id,name')->where('status', 'pending')->latest()->get();
    }

    public function decide(Request $request, PackageAccessRequest $packageRequest)
    {
        $this->authorizeStaff($request);
        $data = $request->validate(['status' => 'required|in:accepted,refused']);

        DB::transaction(function () use ($packageRequest, $data) {
            User::query()->lockForUpdate()->findOrFail($packageRequest->user_id);
            $packageRequest = PackageAccessRequest::query()->lockForUpdate()->findOrFail($packageRequest->id);
            if ($packageRequest->status === $data['status']) {
                return;
            }
            abort_unless($packageRequest->status === 'pending', 409, 'This request has already been reviewed.');

            $expiry = null;
            if ($data['status'] === 'accepted') {
                $expiry = now()->addMonths((int) $packageRequest->duration_months);
                $this->grantAccess($packageRequest, $expiry);
            }

            $packageRequest->update(['status' => $data['status'], 'expires_at' => $expiry]);
        });

        return response()->json(['message' => 'Package request updated']);
    }

    private function grantAccess(PackageAccessRequest $packageRequest, Carbon $expiry): void
    {
        foreach ($packageRequest->subjects as $item) {
            abort_unless(Subject::find($item['subject_id']) && Grade::find($item['grade_id']), 409, 'An included subject or grade is no longer available.');
            $scope = [
                'user_id' => $packageRequest->user_id,
                'subject_id' => $item['subject_id'],
                'grade_id' => $item['grade_id'],
            ];
            $grants = LessonAccess::where($scope)->lockForUpdate()->get();
            if ($grants->contains(fn ($grant) => $grant->status === 'accepted'
                && ($grant->expires_at === null || $grant->expires_at->gte($expiry)))) {
                continue;
            }
            $grant = $grants->firstWhere('status', 'accepted') ?? $grants->first() ?? new LessonAccess($scope);
            $grant->fill([
                'status' => 'accepted',
                'duration_months' => $packageRequest->duration_months,
                'expires_at' => $expiry,
            ]);
            $grant->save();
        }
    }

    private function authorizeStaff(Request $request): void
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);
    }
}
