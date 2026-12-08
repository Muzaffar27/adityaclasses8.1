<?php

namespace App\Http\Controllers;

use App\Models\Package;
use App\Models\PackageAccessRequest;
use App\Models\User;
use App\Services\PackageEnrollmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PackageAccessController extends Controller
{
    public function store(Request $request, PackageEnrollmentService $enrollments)
    {
        $data = $request->validate([
            'package_id' => 'required|integer',
            'duration_months' => 'required|integer|in:3,6,12',
        ]);

        DB::transaction(function () use ($request, $data, $enrollments) {
            $userId = $request->user()->id;
            $package = Package::with('items.subject', 'grade')->lockForUpdate()->findOrFail($data['package_id']);
            User::query()->lockForUpdate()->findOrFail($userId);
            abort_unless($package->whole_package && $package->items->isNotEmpty(), 422, 'This package is no longer available. Reload the store.');

            $pending = PackageAccessRequest::where('user_id', $userId)
                ->where('package_id', $package->id)->where('status', 'pending')->first();
            if ($pending) {
                abort_unless((int) $pending->duration_months === (int) $data['duration_months'], 409, 'A request for this package is already awaiting tutor approval.');
                return;
            }

            PackageAccessRequest::create([
                'user_id' => $userId,
                'package_id' => $package->id,
                'package_name' => $package->name,
                'grade_name' => $package->grade->name,
                'group_in_my_courses' => $package->group_in_my_courses,
                'my_courses_group_name' => $package->my_courses_group_name,
                'subjects' => $enrollments->subjects($package),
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

    public function decide(Request $request, PackageAccessRequest $packageRequest, PackageEnrollmentService $enrollments)
    {
        $this->authorizeStaff($request);
        $data = $request->validate(['status' => 'required|in:accepted,refused']);

        DB::transaction(function () use ($packageRequest, $data, $enrollments) {
            if ($packageRequest->package_id) {
                Package::query()->lockForUpdate()->find($packageRequest->package_id);
            }
            User::query()->lockForUpdate()->findOrFail($packageRequest->user_id);
            $packageRequest = PackageAccessRequest::query()->lockForUpdate()->findOrFail($packageRequest->id);
            if ($packageRequest->status === $data['status']) {
                return;
            }
            abort_unless($packageRequest->status === 'pending', 409, 'This request has already been reviewed.');

            $expiry = null;
            if ($data['status'] === 'accepted') {
                $expiry = now()->addMonths((int) $packageRequest->duration_months);
                $enrollments->grantAccess($packageRequest, $packageRequest->subjects, $expiry);
            }

            $packageRequest->update(['status' => $data['status'], 'expires_at' => $expiry]);
        });

        return response()->json(['message' => 'Package request updated']);
    }

    private function authorizeStaff(Request $request): void
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);
    }
}
