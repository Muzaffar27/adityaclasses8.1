<?php

namespace App\Http\Controllers;

use App\Models\CourseRegistration;
use App\Services\RegistrationAcknowledgementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use App\Services\RegistrationCapacity;
use Illuminate\Validation\Rule;

class CourseRegistrationController extends Controller
{
    public function availability(Request $request, RegistrationCapacity $capacity): JsonResponse
    {
        $data = $request->validate(['grade' => ['required', 'string', Rule::in(array_keys(config('registration.catalogue')))]]);
        return response()->json(['remaining' => $capacity->availability($data['grade'])])
            ->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, RegistrationAcknowledgementService $mail, RegistrationCapacity $capacity): JsonResponse
    {
        $catalogue = config('registration.catalogue');
        $grade = $request->input('grade');
        $courses = is_string($grade) ? ($catalogue[$grade]['courses'] ?? []) : [];
        $phoneRules = ['bail', 'required', 'string', 'max:22', 'regex:/^[+0-9 ()-]+$/', function ($attribute, $value, $fail) {
            if (strlen(preg_replace('/\D/', '', $value)) < 7) $fail('Enter a valid contact number.');
        }];
        $rules = [
            'submission_id' => ['required', 'uuid'],
            'studentName' => ['required', 'string', 'max:100'],
            'student_phone' => $phoneRules,
            'grade' => ['required', 'string', Rule::in(array_keys($catalogue))],
            'school' => ['required', 'string', 'max:150'],
            'returning' => ['required', Rule::in(['New student', 'Returning student'])],
            'subjects' => ['required', 'array', 'min:1', 'max:'.max(1, count($courses))],
            'subjects.*' => ['required', 'string', 'distinct', Rule::in(array_column($courses, 'name'))],
            'batches' => ['nullable', 'array:'.implode(',', array_keys($courses))],
            'attendance_modes' => ['required', 'array:'.implode(',', array_keys($courses))],
            'guardian' => ['required', 'string', 'max:100'],
            'phone' => $phoneRules,
            'email' => ['required', 'email:rfc', 'max:200'],
            'message' => ['nullable', 'string', 'max:1000'],
            'consent' => ['required', 'accepted'],
            'updates' => ['required', 'boolean'],
        ];
        foreach ($courses as $id => $course) {
            $selected = in_array($course['name'], (array) $request->input('subjects'), true);
            $rules['batches.'.$id] = [Rule::requiredIf($selected && count($course['options']) > 1),
                'nullable', Rule::in(array_column($course['options'], 'id'))];
            $rules['attendance_modes.'.$id] = [Rule::requiredIf($selected), 'nullable', 'string', Rule::in(['online', 'face_to_face'])];
        }
        $data = $request->validate($rules);

        $submission = $data['submission_id'];
        unset($data['submission_id']);
        $choices = $data['batches'] ?? [];
        $attendance = $data['attendance_modes'];
        $data['batches'] = [];
        $data['attendance_modes'] = [];
        $data['timetable'] = [];
        foreach ($courses as $id => $course) {
            if (! in_array($course['name'], $data['subjects'], true)) continue;
            $option = count($course['options']) === 1 ? $course['options'][0]
                : collect($course['options'])->firstWhere('id', $choices[$id]);
            $data['batches'][$id] = $option['id'];
            $data['attendance_modes'][$id] = $attendance[$id];
            foreach ($option['meetings'] as $meeting) {
                $data['timetable'][] = array_merge($meeting, ['subject' => $course['name'], 'batch' => $option['label'],
                    'attendance_mode' => $attendance[$id]]);
            }
        }
        // Snapshot authoritative prices and schedules, never a client-provided total.
        $data['monthly_fee_per_subject'] = $catalogue[$grade]['fee'];
        $data['monthly_total'] = count($data['subjects']) * $catalogue[$grade]['fee'];
        $hash = hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE));
        $registration = DB::transaction(function () use ($submission, $hash, $data, $capacity) {
            $candidate = new CourseRegistration(['details' => $data]);
            $physical = array_keys($candidate->subjectAttendance(), 'Face-to-face', true);
            if ($physical) $capacity->lockLimits();
            $existing = CourseRegistration::where('submission_id', $submission)->first();
            if ($existing) return $existing;

            $capacity->checkSeats($candidate, $physical);
            return CourseRegistration::firstOrCreate(['submission_id' => $submission], [
                'reference' => 'AC-2027-'.strtoupper((string) Str::ulid()),
                'payload_hash' => $hash, 'details' => $data,
            ]);
        }, 3);

        if (! hash_equals($registration->payload_hash, $hash)) {
            return response()->json(['message' => 'This submission was already used. Start another registration to submit different details.'], 409);
        }

        // Save first. An SMTP failure must never discard a registration.
        $sent = $registration->acknowledged_at !== null;
        if ($registration->wasRecentlyCreated) $sent = $mail->send($registration);

        return response()->json([
            'reference' => $registration->reference,
            'email_status' => $sent ? 'sent' : 'pending',
            'email_enabled' => (bool) config('registration.mail_enabled', false),
        ], $registration->wasRecentlyCreated ? 201 : 200)->header('Cache-Control', 'no-store');
    }
}
