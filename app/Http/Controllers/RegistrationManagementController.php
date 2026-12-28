<?php

namespace App\Http\Controllers;

use App\Models\CourseRegistration;
use App\Services\RegistrationAcknowledgementService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RegistrationManagementController extends Controller
{
    private function deletionQuery(array $scope): Builder
    {
        $query = CourseRegistration::query();
        return $scope['mode'] === 'selected' ? $query->whereKey($scope['ids'])
            : $query->where('created_at', '<', $scope['cutoff'])->where('id', '<=', $scope['max_id']);
    }

    private function deletionFingerprint($registrations): string
    {
        return hash('sha256', $registrations->map(fn ($registration) =>
            hash('sha256', json_encode($registration->getAttributes(), JSON_THROW_ON_ERROR)))->implode(''));
    }

    private function deletionTicket(Request $request, string $token): array
    {
        try {
            $ticket = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable $exception) {
            abort(422, 'The deletion confirmation is invalid. Review the registrations again.');
        }
        abort_unless(($ticket['staff_id'] ?? null) === $request->user()->id, 403);
        abort_if(($ticket['expires'] ?? 0) <= now()->timestamp, 409,
            'This confirmation expired. Review the registrations again.');
        return $ticket;
    }

    private function deletionReviewPage($registrations, int $page): array
    {
        $last = max(1, (int) ceil($registrations->count() / 25));
        abort_if($page > $last, 422, 'Invalid review page.');
        return [
            'registrations' => $registrations->slice(($page - 1) * 25, 25)->map(fn ($row) => [
                'student' => $row->details['studentName'], 'grade' => $row->details['grade'],
                'reference' => $row->reference, 'submitted_at' => $row->created_at->toIso8601String(),
                'status' => $row->registration_status, 'payment' => $row->payment_status,
            ])->values(),
            'page' => $page, 'last_page' => $last,
        ];
    }

    public function deletionReview(Request $request)
    {
        $this->authorizeStaff($request);
        $data = $request->validate(['token' => ['required', 'string', 'max:20000'],
            'page' => ['required', 'integer', 'min:1']]);
        $ticket = $this->deletionTicket($request, $data['token']);
        $registrations = $this->deletionQuery($ticket['scope'])->orderBy('id')->get();
        abort_if($registrations->count() !== $ticket['count']
            || ! hash_equals($ticket['fingerprint'], $this->deletionFingerprint($registrations)), 409,
            'These registrations changed since your review. Nothing was deleted. Review them again.');
        return response()->json($this->deletionReviewPage($registrations, $data['page']))
            ->header('Cache-Control', 'private, no-store');
    }

    public function previewDeletion(Request $request)
    {
        $this->authorizeStaff($request);
        $data = $request->validate([
            'mode' => ['required', Rule::in(['selected', 'older'])],
            'ids' => ['required_if:mode,selected', 'prohibited_unless:mode,selected', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'min:1', 'distinct'],
        ]);
        $scope = $data['mode'] === 'selected' ? ['mode' => 'selected', 'ids' => $data['ids']]
            : ['mode' => 'older', 'cutoff' => now()->subYearNoOverflow()->toDateTimeString(),
                'max_id' => CourseRegistration::max('id') ?? 0];
        $registrations = $this->deletionQuery($scope)->orderBy('id')->get();
        abort_if($scope['mode'] === 'selected' && $registrations->count() !== count($scope['ids']), 409,
            'Some selected registrations no longer exist. Refresh the list and review again.');
        $ticket = ['scope' => $scope, 'staff_id' => $request->user()->id, 'expires' => now()->addMinutes(10)->timestamp,
            'count' => $registrations->count(), 'fingerprint' => $this->deletionFingerprint($registrations)];
        return response()->json([
            'count' => $registrations->count(), 'mode' => $scope['mode'],
            'cutoff' => isset($scope['cutoff']) ? \Illuminate\Support\Carbon::parse($scope['cutoff'])->toIso8601String() : null,
            ...$this->deletionReviewPage($registrations, 1),
            'token' => $registrations->isEmpty() ? null : Crypt::encryptString(json_encode($ticket, JSON_THROW_ON_ERROR)),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function deleteRegistrations(Request $request)
    {
        $this->authorizeStaff($request);
        $data = $request->validate(['token' => ['required', 'string', 'max:20000'],
            'confirmation' => ['required', Rule::in(['DELETE'])]]);
        $ticket = $this->deletionTicket($request, $data['token']);
        $deleted = DB::transaction(function () use ($ticket) {
            $registrations = $this->deletionQuery($ticket['scope'])->orderBy('id')->lockForUpdate()->get();
            abort_if($registrations->isEmpty() || $registrations->count() !== $ticket['count']
                || ! hash_equals($ticket['fingerprint'], $this->deletionFingerprint($registrations)), 409,
                'These registrations changed since your review. Nothing was deleted. Review them again.');
            // Delete exactly the reviewed IDs, never a newly matched registration or a user account.
            $deleted = 0;
            foreach (array_chunk($registrations->modelKeys(), 500) as $ids) {
                $deleted += CourseRegistration::whereKey($ids)->delete();
            }
            return $deleted;
        });
        return response()->json(['deleted' => $deleted, 'message' => $deleted.' registration(s) permanently deleted.'])
            ->header('Cache-Control', 'private, no-store');
    }

    private function authorizeStaff(Request $request): void
    {
        abort_unless(in_array($request->user()?->role, ['tutor', 'admin'], true), 403);
        abort_unless(Schema::hasColumn('course_registrations', 'registration_status'), 503,
            'Registration management setup is pending.');
    }

    private function filtered(Request $request, bool $includeStatus = true): Builder
    {
        $subjects = collect(config('registration.catalogue'))->flatMap(fn ($grade) => array_column($grade['courses'], 'name'))->unique()->values()->all();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['pending', 'new', 'contacted', 'enrolled', 'all'])],
            'grade' => ['nullable', Rule::in(array_keys(config('registration.catalogue')))],
            'subject' => ['nullable', Rule::in($subjects)],
            'batch' => ['nullable', 'string', 'max:30'],
            'attendance' => ['nullable', Rule::in(['face_to_face', 'online', 'unknown'])],
            'payment' => ['nullable', Rule::in(['unverified', 'verified'])],
            'email' => ['nullable', Rule::in(['pending', 'sent'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', Rule::in([15, 25, 50, 100])],
            'sort' => ['nullable', Rule::in(['newest', 'oldest', 'student'])],
        ]);
        $query = CourseRegistration::query();
        $status = $filters['status'] ?? 'pending';
        if ($includeStatus && $status === 'pending') $query->whereIn('registration_status', ['new', 'contacted']);
        elseif ($includeStatus && $status !== 'all') $query->where('registration_status', $status);
        if ($filters['grade'] ?? null) $query->where('details->grade', $filters['grade']);
        if ($filters['subject'] ?? null) $query->whereJsonContains('details->subjects', $filters['subject']);
        $batch = $filters['batch'] ?? null;
        if ($batch !== null) {
            $course = collect(config('registration.catalogue')[$filters['grade'] ?? '']['courses'] ?? [])
                ->firstWhere('name', $filters['subject'] ?? '');
            $options = array_column($course['options'] ?? [], 'id');
            if (count($options) > 1) $options[] = 'unassigned';
            abort_unless(in_array($batch, $options, true), 422, 'Invalid grade, subject and batch.');
        }
        if (($filters['attendance'] ?? null) || $batch !== null) {
            $label = isset($filters['attendance']) ? CourseRegistration::attendanceLabel($filters['attendance']) : null;
            $ids = [];
            foreach ((clone $query)->select('id', 'details')->lazyById(250) as $registration) {
                if ($batch !== null && $registration->subjectBatch($filters['subject']) !== $batch) continue;
                $attendance = $registration->subjectAttendance();
                if (! empty($filters['subject'])) {
                    $attendance = array_intersect_key($attendance, [$filters['subject'] => true]);
                }
                if ($label === null || in_array($label, $attendance, true)) $ids[] = $registration->id;
            }
            $query->whereIntegerInRaw('id', $ids);
        }
        if ($filters['payment'] ?? null) $query->where('payment_status', $filters['payment']);
        if (($filters['email'] ?? null) === 'pending') $query->whereNull('acknowledged_at');
        elseif (($filters['email'] ?? null) === 'sent') $query->whereNotNull('acknowledged_at');
        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $query->whereIntegerInRaw('id', $this->matchingRegistrationIds($query, $search));
        }

        return match ($filters['sort'] ?? 'newest') {
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            'student' => $query->orderBy('details->studentName')->orderBy('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };
    }

    private function matchingRegistrationIds(Builder $query, string $search): array
    {
        $needle = Str::lower($search);
        $nameNeedle = Str::lower(Str::ascii($search));
        $nameWords = preg_match("/^[a-z][a-z '\\-]*$/", $nameNeedle)
            ? preg_split("/[ '\\-]+/", $nameNeedle, -1, PREG_SPLIT_NO_EMPTY)
            : [];
        $matches = [];

        // Search the filtered inbox in batches before applying pagination or CSV sorting.
        foreach ((clone $query)->select('id', 'reference', 'details')->lazyById(250) as $registration) {
            $details = $registration->details;
            $fields = [$registration->reference, $details['studentName'] ?? '', $details['guardian'] ?? '',
                $details['email'] ?? '', $details['phone'] ?? '', $details['student_phone'] ?? '', $details['school'] ?? ''];
            foreach ($fields as $field) {
                if (str_contains(Str::lower((string) $field), $needle)) {
                    $matches[] = $registration->id;
                    continue 2;
                }
            }

            foreach ([$details['studentName'] ?? '', $details['guardian'] ?? ''] as $name) {
                if ($nameWords && $this->matchesName($nameWords, $name)) {
                    $matches[] = $registration->id;
                    break;
                }
            }
        }

        return $matches;
    }

    private function matchesName(array $searchWords, string $name): bool
    {
        $words = preg_split('/[^a-z]+/', Str::lower(Str::ascii($name)), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($searchWords as $searchWord) {
            foreach ($words as $word) {
                if (str_starts_with($word, $searchWord) || $this->isCloseNameWord($searchWord, $word)) {
                    continue 2;
                }
            }

            return false;
        }

        return true;
    }

    private function isCloseNameWord(string $search, string $word): bool
    {
        $length = strlen($search);
        if ($length < 4) {
            return false;
        }

        $distance = levenshtein($search, $word);
        if ($distance <= ($length >= 8 ? 2 : 1)) {
            return true;
        }

        // A single adjacent letter swap is one common typing mistake.
        if ($distance !== 2 || strlen($word) !== $length) {
            return false;
        }

        for ($index = 0; $index < $length - 1; $index++) {
            $swapped = $search;
            $swapped[$index] = $search[$index + 1];
            $swapped[$index + 1] = $search[$index];
            if ($swapped === $word) {
                return true;
            }
        }

        return false;
    }

    private function summary(CourseRegistration $registration): array
    {
        $details = $registration->details;
        return [
            'id' => $registration->id, 'reference' => $registration->reference,
            'submitted_at' => $registration->created_at->toIso8601String(),
            'student' => $details['studentName'], 'grade' => $details['grade'],
            'guardian' => $details['guardian'], 'email' => $details['email'],
            'subjects' => $details['subjects'], 'monthly_total' => $details['monthly_total'] ?? null,
            'subject_attendance' => $registration->subjectAttendance(),
            'registration_status' => $registration->registration_status,
            'payment_status' => $registration->payment_status,
            'email_status' => $registration->acknowledged_at ? 'sent' : 'pending',
            'email_enabled' => (bool) config('registration.mail_enabled', false),
        ];
    }

    private function detail(CourseRegistration $registration): array
    {
        $registration->load(['staffUpdatedBy:id,name', 'paymentVerifiedBy:id,name']);
        return array_merge($this->summary($registration), [
            'details' => $registration->details, 'staff_notes' => $registration->staff_notes,
            'version' => $registration->workflow_version,
            'acknowledged_at' => $registration->acknowledged_at?->toIso8601String(),
            'staff_updated_at' => $registration->staff_updated_at?->toIso8601String(),
            'staff_updated_by' => $registration->staffUpdatedBy?->name,
            'payment_verified_at' => $registration->payment_verified_at?->toIso8601String(),
            'payment_verified_by' => $registration->paymentVerifiedBy?->name,
        ]);
    }

    public function index(Request $request)
    {
        $this->authorizeStaff($request);
        $query = $this->filtered($request);
        $page = (clone $query)->paginate($request->integer('per_page', 15));
        $totals = CourseRegistration::select('registration_status', DB::raw('count(*) as total'))
            ->groupBy('registration_status')->pluck('total', 'registration_status');
        $filteredTotals = $this->filtered($request, false)->reorder()
            ->select('registration_status', DB::raw('count(*) as total'))
            ->groupBy('registration_status')->pluck('total', 'registration_status');
        return response()->json([
            'data' => $page->getCollection()->map(fn ($registration) => $this->summary($registration)),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(),
                'per_page' => $page->perPage(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
            'counts' => ['new' => (int) ($totals['new'] ?? 0), 'contacted' => (int) ($totals['contacted'] ?? 0),
                'enrolled' => (int) ($totals['enrolled'] ?? 0),
                'pending' => (int) ($totals['new'] ?? 0) + (int) ($totals['contacted'] ?? 0)],
            'filtered_counts' => [
                'new' => (int) ($filteredTotals['new'] ?? 0),
                'contacted' => (int) ($filteredTotals['contacted'] ?? 0),
                'enrolled' => (int) ($filteredTotals['enrolled'] ?? 0),
                'pending' => (int) ($filteredTotals['new'] ?? 0) + (int) ($filteredTotals['contacted'] ?? 0),
            ],
            'groups' => $this->registrationGroups($request, $query),
            'grades' => array_keys(config('registration.catalogue')),
            'subjects' => collect(config('registration.catalogue'))->flatMap(fn ($grade) => array_column($grade['courses'], 'name'))->unique()->sort()->values(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function registrationGroups(Request $request, Builder $query): array
    {
        if ($request->filled('attendance')) return [];
        $level = ! $request->filled('grade') ? 'grade' : (! $request->filled('subject') ? 'subject' : 'attendance');
        $counts = [];
        $attendanceValues = ['Face-to-face' => 'face_to_face', 'Online' => 'online', 'Not specified' => 'unknown'];
        foreach ((clone $query)->reorder()->select('id', 'details')->lazyById(250) as $registration) {
            $values = match ($level) {
                'grade' => [$registration->details['grade'] ?? ''],
                'subject' => array_keys($registration->subjectAttendance()),
                'attendance' => [$attendanceValues[$registration->subjectAttendance()[$request->input('subject')] ?? 'Not specified']],
            };
            foreach (array_unique($values) as $value) {
                if ($value !== '') $counts[$value] = ($counts[$value] ?? 0) + 1;
            }
        }
        if ($level === 'attendance') {
            $counts = array_replace(array_fill_keys(array_values($attendanceValues), 0), $counts);
            if ($counts['unknown'] === 0) unset($counts['unknown']);
        } else {
            $catalogue = config('registration.catalogue');
            $labels = $level === 'grade' ? array_keys($catalogue)
                : array_column($catalogue[$request->input('grade')]['courses'], 'name');
            $counts = array_replace(array_fill_keys($labels, 0), $counts);
            uksort($counts, 'strnatcasecmp');
        }
        return collect($counts)->map(fn ($count, $value) => [
            'value' => $value,
            'label' => $level === 'attendance' ? CourseRegistration::attendanceLabel($value) : $value,
            'count' => $count,
        ])->values()->all();
    }

    public function capacityOverview(Request $request)
    {
        $this->authorizeStaff($request);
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
        foreach (CourseRegistration::select('id', 'details')->lazyById(250) as $registration) {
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
        $rows = collect($classes)->flatMap(fn ($subjects) => collect($subjects)->flatMap(fn ($batches) => array_values($batches)))
            ->filter(fn ($item) => $item['batch'] !== 'unassigned' || $item['face_to_face'] + $item['online'] + $item['unknown'] > 0)
            ->values();
        return response()->json(['classes' => $rows])
            ->header('Cache-Control', 'private, no-store');
    }

    public function saveCapacity(Request $request)
    {
        $this->authorizeStaff($request);
        abort_unless(Schema::hasTable('registration_capacities') && Schema::hasTable('registration_batch_capacities'), 503, 'Capacity setup is pending.');
        $data = $request->validate([
            'grade' => ['required', Rule::in(array_keys(config('registration.catalogue')))],
            'subject' => ['required', 'string'],
            'batch' => ['nullable', 'string', 'max:30'],
            'capacity' => ['present', 'nullable', 'integer', 'min:0', 'max:100000'],
        ]);
        $course = collect(config('registration.catalogue')[$data['grade']]['courses'])->firstWhere('name', $data['subject']);
        abort_unless($course, 422, 'Invalid grade and subject.');
        $options = array_column($course['options'], 'id');
        $multiple = count($options) > 1;
        $batch = $data['batch'] ?? ($multiple ? null : $options[0]);
        abort_unless(in_array($batch, $options, true), 422, 'Select a valid batch.');
        $key = ['grade' => $data['grade'], 'subject' => $data['subject']];
        $table = 'registration_capacities';
        if ($multiple) {
            $table = 'registration_batch_capacities';
            $key['batch'] = $batch;
        }
        if ($data['capacity'] === null) {
            DB::table($table)->where($key)->delete();
        } else {
            DB::table($table)->upsert([$key + ['capacity' => $data['capacity']]], array_keys($key), ['capacity']);
        }
        return $this->capacityOverview($request);
    }

    public function show(Request $request, int $id)
    {
        $this->authorizeStaff($request);
        return response()->json($this->detail(CourseRegistration::findOrFail($id)))
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeStaff($request);
        $registration = CourseRegistration::findOrFail($id);
        $data = $request->validate([
            'registration_status' => ['required', Rule::in(['new', 'contacted', 'enrolled'])],
            'payment_status' => ['required', Rule::in(['unverified', 'verified'])],
            'staff_notes' => ['nullable', 'string', 'max:5000'],
            'version' => ['required', 'integer', 'min:0'],
            'attendance_changes' => ['sometimes', 'array', 'max:'.count($registration->details['subjects'] ?? [])],
            'attendance_changes.*' => ['required', 'array:subject,mode'],
            'attendance_changes.*.subject' => ['required', 'string', 'distinct', Rule::in($registration->details['subjects'] ?? [])],
            'attendance_changes.*.mode' => ['present', 'nullable', Rule::in(['online', 'face_to_face'])],
            'confirm_payment' => $request->input('payment_status') === 'verified' && $registration->payment_status !== 'verified'
                ? ['required', 'accepted'] : ['sometimes', 'boolean'],
        ]);
        $verified = $data['payment_status'] === 'verified';
        $wasVerified = $registration->payment_status === 'verified';
        $changes = [
            'registration_status' => $data['registration_status'], 'payment_status' => $data['payment_status'],
            'staff_notes' => $data['staff_notes'] ?? null,
            'staff_updated_by' => $request->user()->id, 'staff_updated_at' => now(),
            'payment_verified_at' => $verified ? ($wasVerified ? $registration->payment_verified_at : now()) : null,
            'payment_verified_by' => $verified ? ($wasVerified ? $registration->payment_verified_by : $request->user()->id) : null,
            'workflow_version' => DB::raw('workflow_version + 1'), 'updated_at' => now(),
        ];
        if (! empty($data['attendance_changes'])) {
            $details = $registration->details;
            foreach ($data['attendance_changes'] as $attendance) {
                $details['staff_attendance_modes'][$attendance['subject']] = $attendance['mode'];
            }
            $changes['details'] = json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }
        if (! CourseRegistration::whereKey($id)->where('workflow_version', $data['version'])->update($changes)) {
            return response()->json(['message' => 'Another tutor updated this registration. Your edits are still here. Reload the saved details before saving again.'], 409)
                ->header('Cache-Control', 'private, no-store');
        }
        return response()->json($this->detail($registration->fresh()))->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request)
    {
        $this->authorizeStaff($request);
        $query = $this->filtered($request);
        return response()->streamDownload(function () use ($query) {
            $stream = fopen('php://output', 'w');
            // Prevent untrusted form values from becoming spreadsheet formulas.
            $safe = static fn ($value) => preg_match('/^[\s]*[=+\-@]/u', (string) $value) ? "'".$value : $value;
            fputcsv($stream, ['Reference', 'Submitted', 'Student', 'Grade', 'School', 'Returning', 'Guardian',
                'Phone', 'Email', 'Subjects', 'Timetable', 'Monthly tuition', 'Registration status', 'Payment status',
                'Email status', 'Parent notes', 'Contact consent', 'Optional updates consent', 'Internal notes', 'Student phone']);
            $query->chunk(200, function ($registrations) use ($stream, $safe) {
                foreach ($registrations as $registration) {
                    $details = $registration->details;
                    $attendance = $registration->subjectAttendance();
                    $timetable = collect($details['timetable'] ?? [])->map(fn ($item) => implode(' · ', array_filter([
                        $item['subject'], $item['batch'] ?? null, $item['note'] ?? null,
                        ($attendance[$item['subject']] ?? 'Not specified') !== 'Not specified' ? $attendance[$item['subject']] : null,
                        $item['day'], $item['time'], 'Starts '.$item['start'],
                    ])))->implode('; ');
                    fputcsv($stream, array_map($safe, [$registration->reference, $registration->created_at->toIso8601String(),
                        $details['studentName'], $details['grade'], $details['school'], $details['returning'], $details['guardian'],
                        $details['phone'], $details['email'], implode('; ', $details['subjects']), $timetable,
                        $details['monthly_total'] ?? '', $registration->registration_status, $registration->payment_status,
                        $registration->acknowledged_at ? 'sent' : 'pending', $details['message'] ?? '',
                        ! empty($details['consent']) ? 'Yes' : 'No', ! empty($details['updates']) ? 'Yes' : 'No', $registration->staff_notes ?? '', $details['student_phone'] ?? '']));
                }
            });
            fclose($stream);
        }, 'registrations-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function resendAcknowledgement(Request $request, int $id, RegistrationAcknowledgementService $mail)
    {
        $this->authorizeStaff($request);
        $registration = CourseRegistration::findOrFail($id);
        $alreadySent = $registration->acknowledged_at !== null;
        if (! $alreadySent) $mail->send($registration);
        $registration->refresh();
        $sent = $registration->acknowledged_at !== null;
        return response()->json([
            'registration' => $this->detail($registration),
            'message' => $alreadySent ? 'This acknowledgement was already sent. No duplicate email was sent.'
                : (! config('registration.mail_enabled', false) ? 'Email sending is currently disabled. The registration remains saved.'
                : ($sent ? 'Acknowledgement email sent.' : 'The email is still pending. Check the email setup before retrying.')),
        ], $sent ? 200 : 202)->header('Cache-Control', 'private, no-store');
    }
}
