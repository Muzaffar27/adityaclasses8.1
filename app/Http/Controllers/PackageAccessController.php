<?php

namespace App\Http\Controllers;

use App\Models\Package;
use App\Models\LessonAccess;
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
            $enrollments->submitRequest($package, $userId, $data['duration_months'], LessonAccess::STORE);
        });

        return response()->json(['message' => 'Package request submitted']);
    }

    public function index(Request $request)
    {
        $this->authorizeStaff($request);

        $requests = PackageAccessRequest::with('user:id,name')->where('status', 'pending')->latest()->get();

        return response()->json($requests, 200, ['Cache-Control' => 'private, no-store']);
    }

    public function decide(Request $request, PackageAccessRequest $packageRequest, PackageEnrollmentService $enrollments)
    {
        $this->authorizeStaff($request);
        $data = $request->validate(['status' => 'required|in:accepted,refused', 'source' => 'sometimes|required|in:classroom,store']);

        DB::transaction(function () use ($packageRequest, $data, $enrollments) {
            if ($packageRequest->package_id) {
                Package::query()->lockForUpdate()->find($packageRequest->package_id);
            }
            User::query()->lockForUpdate()->findOrFail($packageRequest->user_id);
            $packageRequest = PackageAccessRequest::query()->lockForUpdate()->findOrFail($packageRequest->id);
            abort_if(isset($data['source']) && $data['source'] !== $packageRequest->source,
                409, 'This request has moved. Refresh the queue.');
            if ($packageRequest->status === $data['status']) {
                return;
            }
            abort_unless($packageRequest->status === 'pending', 409, 'This request has already been reviewed.');

            $expiry = null;
            if ($data['status'] === 'accepted') {
                $expiry = (int) $packageRequest->duration_months === 0
                    ? $packageRequest->expires_at
                    : now()->addMonths((int) $packageRequest->duration_months);
                abort_if(!$expiry || $expiry->isPast(), 409, 'The requested school year has ended.');
                $enrollments->grantAccess($packageRequest, $packageRequest->subjects, $expiry);
            }

            $packageRequest->update(['status' => $data['status'], 'expires_at' => $expiry]);
        });

        return response()->json(['message' => 'Package request updated']);
    }

    public function move(Request $request, PackageAccessRequest $packageRequest)
    {
        $this->authorizeStaff($request);
        $data = $request->validate(['source' => 'required|in:classroom,store', 'duration_months' => 'sometimes|required|integer|min:1|max:12']);

        $updated = DB::transaction(function () use ($packageRequest, $data) {
            User::query()->lockForUpdate()->findOrFail($packageRequest->user_id);
            $packageRequest = PackageAccessRequest::query()->lockForUpdate()->findOrFail($packageRequest->id);
            abort_unless($packageRequest->status === 'pending', 409, 'Only pending requests can be moved.');

            if (isset($data['duration_months'])) {
                abort_unless($data['source'] === LessonAccess::STORE && $packageRequest->source === LessonAccess::STORE,
                    409, 'Access length can only be changed for pending online store requests. Refresh the queue.');
                $packageRequest->update(['duration_months' => $data['duration_months'], 'expires_at' => null]);
            }

            if ($packageRequest->source !== $data['source']) {
                $conflict = PackageAccessRequest::where('user_id', $packageRequest->user_id)
                    ->where('source', $data['source'])->where('status', 'pending')
                    ->where('package_id', $packageRequest->package_id)
                    ->when(!$packageRequest->package_id, fn ($query) => $query
                        ->where('package_name', $packageRequest->package_name)->where('grade_name', $packageRequest->grade_name))
                    ->exists();
                abort_if($conflict, 409, 'This account already has a pending request for this package in the destination queue.');

                $packageRequest->update([
                    'submitted_source' => $packageRequest->submitted_source ?? $packageRequest->source,
                    'source' => $data['source'],
                ]);
            }

            return $packageRequest->only('id', 'source', 'submitted_source', 'duration_months', 'expires_at');
        }, 3);

        return response()->json($updated);
    }

    private function authorizeStaff(Request $request): void
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);
    }
}
