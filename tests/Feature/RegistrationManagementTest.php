<?php

namespace Tests\Feature;

use App\Models\CourseRegistration;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Mail;
use App\Mail\RegistrationAcknowledgement;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RegistrationManagementTest extends TestCase
{
    private User $tutor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['registration.mail_enabled' => true, 'cache.default' => 'array', 'session.driver' => 'array', 'database.default' => 'registration_staff_testing',
            'database.connections.registration_staff_testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]);
        $apiPolicy = app(\Illuminate\Cache\RateLimiter::class)->limiter('api');
        $limiter = new \Illuminate\Cache\RateLimiter(app('cache')->store('array'));
        $limiter->for('api', $apiPolicy);
        $this->app->instance(\Illuminate\Cache\RateLimiter::class, $limiter);
        (require database_path('migrations/2014_10_12_000000_create_users_table.php'))->up();
        Schema::table('users', fn (Blueprint $table) => $table->string('role')->default('student'));
        (require database_path('migrations/2026_11_04_000001_create_course_registrations_table.php'))->up();
        (require database_path('migrations/2026_11_04_000002_add_staff_workflow_to_course_registrations.php'))->up();
        (require database_path('migrations/2026_12_25_000001_create_registration_capacities.php'))->up();
        (require database_path('migrations/2026_12_26_000001_create_registration_batch_capacities.php'))->up();
        $this->tutor = User::factory()->create(['role' => 'tutor']);
    }

    protected function tearDown(): void
    {
        DB::purge('registration_staff_testing');
        parent::tearDown();
    }

    private function registration(array $details = [], array $attributes = []): CourseRegistration
    {
        $registration = CourseRegistration::create([
            'submission_id' => (string) Str::uuid(), 'reference' => 'AC-2027-'.Str::ulid(), 'payload_hash' => str_repeat('a', 64),
            'details' => array_replace(['studentName' => 'Pending Student', 'grade' => 'Grade 8', 'school' => 'Test School',
                'returning' => 'New student', 'guardian' => 'Test Guardian', 'phone' => '+230 50000000', 'email' => 'guardian@example.test',
                'subjects' => ['English'], 'timetable' => [['subject' => 'English', 'batch' => null, 'note' => null,
                    'day' => 'Saturday', 'time' => '1:15–2:15 pm', 'start' => '9 January 2027']],
                'monthly_total' => 500, 'monthly_fee_per_subject' => 500, 'consent' => true, 'updates' => false, 'message' => 'Parent question'], $details),
        ]);
        if ($attributes) $registration->forceFill($attributes)->save();
        return $registration->fresh();
    }

    private function changes(CourseRegistration $registration, array $changes = []): array
    {
        return array_replace(['registration_status' => 'contacted', 'payment_status' => 'unverified',
            'staff_notes' => 'Called parent; waiting for reply.', 'version' => $registration->workflow_version], $changes);
    }

    public function test_class_capacity_counts_all_face_to_face_and_filters_mixed_attendance(): void
    {
        $details = ['subjects' => ['English', 'Mathematics'], 'timetable' => [
            ['subject' => 'English', 'attendance_mode' => 'face_to_face'],
            ['subject' => 'Mathematics', 'attendance_mode' => 'online'],
            ['subject' => 'English', 'attendance_mode' => 'face_to_face'],
        ]];
        $this->registration($details, ['registration_status' => 'enrolled', 'payment_status' => 'verified']);
        $this->registration($details);
        $this->registration($details, ['registration_status' => 'enrolled']);
        $this->registration();
        Sanctum::actingAs(User::factory()->create(['role' => 'student']));
        $url = '/api/admin/registrations/capacities';
        $capacity = ['grade' => 'Grade 8', 'subject' => 'English', 'capacity' => 2];
        $this->getJson($url)->assertForbidden();
        $this->putJson($url, $capacity)->assertForbidden();
        Sanctum::actingAs($this->tutor);
        $response = $this->putJson($url, $capacity)->assertOk();
        $classes = collect($response->json('classes'))->where('grade', 'Grade 8')->keyBy('subject');
        $this->assertSame(2, $classes['English']['capacity']);
        $this->assertSame(3, $classes['English']['face_to_face']);
        $this->assertSame(1, $classes['English']['unknown']);
        $this->assertSame(3, $classes['Mathematics']['online']);
        $this->assertNull($classes['Mathematics']['capacity']);
        $this->getJson('/api/admin/registrations?status=all&grade=Grade%208&subject=English&attendance=online')
            ->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/admin/registrations?status=all')->assertOk()
            ->assertJsonPath('groups.0.label', 'Grade 7')->assertJsonPath('groups.0.count', 0)
            ->assertJsonPath('groups.1.label', 'Grade 8')->assertJsonPath('groups.1.count', 4);
        $this->getJson('/api/admin/registrations?status=all&grade=Grade%208')->assertOk()
            ->assertJsonPath('groups.0.label', 'English')->assertJsonPath('groups.0.count', 4)
            ->assertJsonPath('groups.1.label', 'French')->assertJsonPath('groups.1.count', 0)
            ->assertJsonPath('groups.2.label', 'Mathematics')->assertJsonPath('groups.2.count', 3);
        $this->getJson('/api/admin/registrations?status=all&grade=Grade%208&subject=English')->assertOk()
            ->assertJsonPath('groups.0.value', 'face_to_face')->assertJsonPath('groups.0.count', 3)
            ->assertJsonPath('groups.1.value', 'online')->assertJsonPath('groups.1.count', 0)
            ->assertJsonPath('groups.2.value', 'unknown')->assertJsonPath('groups.2.count', 1);
        $this->getJson('/api/admin/registrations?status=enrolled&grade=Grade%208&subject=English&attendance=face_to_face')
            ->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('filtered_counts.pending', 1)->assertJsonPath('filtered_counts.enrolled', 2);
        $this->putJson($url, array_replace($capacity, ['subject' => 'Physics']))->assertUnprocessable();
        $this->putJson($url, array_replace($capacity, ['capacity' => -1]))->assertUnprocessable();
        $this->putJson($url, array_replace($capacity, ['capacity' => null]))->assertOk();
        $this->assertDatabaseCount('registration_capacities', 0);
    }

    public function test_shared_sub_limit_updates_both_grades_and_blocks_staff_overbooking(): void
    {
        Sanctum::actingAs($this->tutor);
        $url = '/api/admin/registrations/capacities';
        $subject = 'Mathematics (Sub)';
        foreach (['Grade 12', 'Grade 13'] as $grade) {
            $registration = $this->registration(['grade' => $grade, 'subjects' => [$subject],
                'timetable' => [['subject' => $subject, 'attendance_mode' => $grade === 'Grade 12' ? 'face_to_face' : 'online']]]);
        }
        $set = ['subject' => $subject, 'grade' => 'Grade 13', 'capacity' => 1];
        $rows = collect($this->putJson($url, $set)->assertOk()->json('classes'))->where('subject', $subject);
        $this->assertSame([1, 1], $rows->pluck('capacity')->all());
        $this->assertSame(['Grade 12' => 1, 'Grade 13' => 0], $rows->first()['shared_counts']);
        $this->putJson('/api/admin/registrations/'.$registration->id, $this->changes($registration, [
            'attendance_changes' => [['subject' => $subject, 'mode' => 'face_to_face']],
        ]))->assertJsonValidationErrors('attendance_modes.mathematics-sub');
        $this->assertSame('Online', $registration->fresh()->subjectAttendance()[$subject]);
        $this->putJson($url, array_replace($set, ['grade' => 'Grade 12', 'capacity' => null]))->assertOk();
        $this->assertDatabaseMissing('registration_capacities', ['subject' => $subject]);
    }

    public function test_main_maths_has_one_limit_for_three_compulsory_lessons(): void
    {
        Sanctum::actingAs($this->tutor);
        $url = '/api/admin/registrations/capacities';
        $key = ['grade' => 'Grade 13', 'subject' => 'Mathematics (Main)'];
        $this->registration(['grade' => 'Grade 13', 'subjects' => [$key['subject']],
            'timetable' => [['subject' => $key['subject'], 'attendance_mode' => 'face_to_face']]]);
        $this->putJson($url, $key + ['batch' => 'statistics', 'capacity' => 9])->assertUnprocessable();
        $this->putJson($url, $key + ['batch' => 'standard', 'capacity' => 25])->assertOk();
        $row = collect($this->getJson($url)->assertOk()->json('classes'))
            ->where('grade', 'Grade 13')->where('subject', $key['subject'])->sole();
        $this->assertSame(1, $row['face_to_face']);
        $this->assertCount(3, $row['meetings']);
        $this->assertSame(25, $row['capacity']);
        $this->putJson($url, $key + ['capacity' => null])->assertOk();
        $this->assertDatabaseMissing('registration_capacities', $key);
    }

    public function test_batch_capacities_and_registration_filters_are_independent(): void
    {
        $base = ['subjects' => ['Mathematics'], 'timetable' => [
            ['subject' => 'Mathematics', 'batch' => 'Batch 1', 'attendance_mode' => 'face_to_face'],
        ]];
        $first = $this->registration($base + ['batches' => ['mathematics' => 'batch-1']]);
        $second = $this->registration(array_replace($base, ['timetable' => [
            ['subject' => 'Mathematics', 'batch' => 'Batch 2', 'attendance_mode' => 'face_to_face'],
        ]]));
        $this->registration(array_replace($base, ['timetable' => [
            ['subject' => 'Mathematics', 'batch' => 'Batch 2', 'attendance_mode' => 'online'],
        ]]));
        $unassigned = $this->registration(array_replace($base, ['timetable' => [
            ['subject' => 'Mathematics', 'attendance_mode' => 'face_to_face'],
        ]]));
        $key = ['grade' => 'Grade 8', 'subject' => 'Mathematics'];
        DB::table('registration_capacities')->insert($key + ['capacity' => 40]);
        Sanctum::actingAs($this->tutor);
        $url = '/api/admin/registrations/capacities';
        $this->putJson($url, $key + ['capacity' => 10])->assertUnprocessable();
        $this->putJson($url, $key + ['batch' => 'unassigned', 'capacity' => 10])->assertUnprocessable();
        $this->putJson($url, $key + ['batch' => 'batch-1', 'capacity' => 10])->assertOk();
        $response = $this->putJson($url, $key + ['batch' => 'batch-2', 'capacity' => 25])->assertOk();
        $classes = collect($response->json('classes'))->where('grade', 'Grade 8')->where('subject', 'Mathematics')->keyBy('batch');
        $this->assertSame(10, $classes['batch-1']['capacity']);
        $this->assertSame(25, $classes['batch-2']['capacity']);
        $this->assertSame(40, $classes['batch-1']['legacy_capacity']);
        $this->assertSame(1, $classes['batch-1']['face_to_face']);
        $this->assertSame(1, $classes['batch-2']['face_to_face']);
        $this->assertSame(1, $classes['batch-2']['online']);
        $this->assertSame(1, $classes['unassigned']['face_to_face']);
        $this->assertNull($classes['unassigned']['capacity']);
        $list = '/api/admin/registrations?status=all&grade=Grade%208&subject=Mathematics&attendance=face_to_face&batch=';
        foreach (['batch-1' => $first, 'batch-2' => $second, 'unassigned' => $unassigned] as $batch => $registration) {
            $this->getJson($list.$batch)->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $registration->id);
        }
        $this->getJson($list.'batch-3')->assertUnprocessable();
        $this->putJson($url, $key + ['batch' => 'batch-1', 'capacity' => null])->assertOk();
        $this->assertDatabaseMissing('registration_batch_capacities', $key + ['batch' => 'batch-1']);
        $this->assertDatabaseHas('registration_batch_capacities', $key + ['batch' => 'batch-2', 'capacity' => 25]);
        $this->assertDatabaseHas('registration_capacities', $key + ['capacity' => 40]);
    }

    public function test_guests_and_students_cannot_list_read_update_or_export_registrations(): void
    {
        $registration = $this->registration();
        foreach (['/api/admin/registrations', '/api/admin/registrations/'.$registration->id, '/api/admin/registrations/export'] as $url) {
            $this->getJson($url)->assertUnauthorized();
        }
        $this->putJson('/api/admin/registrations/'.$registration->id, $this->changes($registration))->assertUnauthorized();
        $this->postJson('/api/admin/registrations/'.$registration->id.'/resend-acknowledgement')->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create(['role' => 'student']));
        foreach (['/api/admin/registrations', '/api/admin/registrations/'.$registration->id, '/api/admin/registrations/export'] as $url) {
            $this->getJson($url)->assertForbidden();
        }
        $this->putJson('/api/admin/registrations/'.$registration->id, $this->changes($registration))->assertForbidden();
        $this->postJson('/api/admin/registrations/'.$registration->id.'/resend-acknowledgement')->assertForbidden();
        $this->getJson('/api/admin/registrations/999999')->assertForbidden();
        $this->assertSame('new', $registration->fresh()->registration_status);
    }

    public function test_pending_defaults_counts_and_full_details_are_available_to_staff_only(): void
    {
        $registration = $this->registration();
        $this->registration(['studentName' => 'Contacted Student'], ['registration_status' => 'contacted']);
        $this->registration(['studentName' => 'Enrolled Student'], ['registration_status' => 'enrolled']);
        Sanctum::actingAs($this->tutor);
        $response = $this->getJson('/api/admin/registrations')->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('counts.pending', 2)->assertJsonPath('counts.enrolled', 1);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertArrayNotHasKey('payload_hash', $response->json('data.0'));
        $this->assertArrayNotHasKey('details', $response->json('data.0'));
        $this->getJson('/api/admin/registrations/'.$registration->id)->assertOk()
            ->assertJsonPath('details.school', 'Test School')->assertJsonPath('details.message', 'Parent question')
            ->assertJsonPath('details.timetable.0.start', '9 January 2027')->assertJsonPath('details.consent', true)
            ->assertJsonPath('email_status', 'pending')->assertJsonMissingPath('submission_id')->assertJsonMissingPath('payload_hash');
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->getJson('/api/admin/registrations/'.$registration->id)->assertOk();
    }

    public function test_filters_search_and_pagination_use_saved_registration_information(): void
    {
        Sanctum::actingAs($this->tutor);
        $target = $this->registration(['studentName' => 'Unique Learner', 'grade' => 'Grade 9', 'subjects' => ['Science']], ['payment_status' => 'verified', 'acknowledged_at' => now()]);
        for ($i = 0; $i < 16; $i++) $this->registration(['studentName' => 'Other Student '.$i]);
        $this->getJson('/api/admin/registrations')->assertOk()->assertJsonCount(15, 'data')->assertJsonPath('meta.last_page', 2);
        $this->getJson('/api/admin/registrations?page=2')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/admin/registrations?'.http_build_query(['search' => 'Unique', 'grade' => 'Grade 9', 'subject' => 'Science', 'payment' => 'verified']))
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $target->id);
        $this->getJson('/api/admin/registrations?search=not-present')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/admin/registrations?email=sent')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $target->id);
        $this->getJson('/api/admin/registrations?email=pending')->assertOk()->assertJsonPath('meta.total', 16);
        $this->getJson('/api/admin/registrations?email=invalid')->assertUnprocessable();
        $this->getJson('/api/admin/registrations?status=enrolled')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/admin/registrations?status=invalid')->assertUnprocessable();
    }

    public function test_registration_search_ignores_case_and_tolerates_small_name_typos(): void
    {
        Sanctum::actingAs($this->tutor);
        $target = $this->registration([
            'studentName' => 'Amelia Teacher', 'guardian' => 'Sophie Veronique',
            'email' => 'Amelia@Example.test', 'student_phone' => '5678 9012',
            'school' => 'North Academy', 'grade' => 'Grade 9',
        ]);
        $this->registration(['studentName' => 'Oliver Smith', 'guardian' => 'Robert Jones']);

        foreach (['AMELIA', 'techer', 'TAECHER', 'Amelia TEECHER', 'veronIQE', 'TEACHER Amelia',
            'AMELIA@EXAMPLE.TEST', 'NORTH ACADEMY', strtolower($target->reference), '5678 9012'] as $search) {
            $this->getJson('/api/admin/registrations?'.http_build_query(['search' => $search]))
                ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $target->id);
        }

        foreach (['zzzzzz', 'tchr', 'Amelia@Exampel.test', '5678 9013', 'techer Smith', '%'] as $search) {
            $this->getJson('/api/admin/registrations?'.http_build_query(['search' => $search]))
                ->assertOk()->assertJsonPath('meta.total', 0);
        }

        $this->getJson('/api/admin/registrations?'.http_build_query(['search' => 'techer', 'grade' => 'Grade 8']))
            ->assertOk()->assertJsonPath('meta.total', 0);

        $csv = $this->get('/api/admin/registrations/export?search=techer')->assertOk()->streamedContent();
        $this->assertStringContainsString('Amelia Teacher', $csv);
        $this->assertStringNotContainsString('Oliver Smith', $csv);
    }

    public function test_staff_can_save_notes_and_status_without_creating_an_account_or_claiming_payment(): void
    {
        Sanctum::actingAs($this->tutor);
        $registration = $this->registration();
        $beforeUsers = User::count();
        $this->putJson('/api/admin/registrations/'.$registration->id, $this->changes($registration, ['registration_status' => 'enrolled']))
            ->assertOk()->assertJsonPath('registration_status', 'enrolled')->assertJsonPath('payment_status', 'unverified')
            ->assertJsonPath('version', 1)->assertJsonPath('staff_updated_by', $this->tutor->name);
        $this->assertSame($beforeUsers, User::count());
        $this->assertSame('Called parent; waiting for reply.', $registration->fresh()->staff_notes);
        $this->assertSame($registration->details, $registration->fresh()->details);
        $this->assertNull($registration->fresh()->payment_verified_at);
    }

    public function test_payment_verification_requires_explicit_confirmation_and_records_the_operator(): void
    {
        Sanctum::actingAs($this->tutor);
        $registration = $this->registration();
        $this->putJson('/api/admin/registrations/'.$registration->id, $this->changes($registration, ['payment_status' => 'verified']))
            ->assertUnprocessable()->assertJsonValidationErrors('confirm_payment');
        $this->assertSame('unverified', $registration->fresh()->payment_status);
        $this->putJson('/api/admin/registrations/'.$registration->id, $this->changes($registration, ['payment_status' => 'verified', 'confirm_payment' => true]))
            ->assertOk()->assertJsonPath('payment_verified_by', $this->tutor->name);
        $verified = $registration->fresh();
        $this->assertNotNull($verified->payment_verified_at);
        $this->assertSame($this->tutor->id, $verified->payment_verified_by);
        $this->putJson('/api/admin/registrations/'.$registration->id, $this->changes($verified))
            ->assertOk()->assertJsonPath('payment_status', 'unverified')->assertJsonPath('payment_verified_at', null);
    }

    public function test_stale_saves_cannot_overwrite_another_tutors_changes(): void
    {
        Sanctum::actingAs($this->tutor);
        $registration = $this->registration();
        $this->putJson('/api/admin/registrations/'.$registration->id, $this->changes($registration))->assertOk();
        $this->putJson('/api/admin/registrations/'.$registration->id, $this->changes($registration, ['staff_notes' => 'Stale overwrite']))
            ->assertConflict();
        $this->assertSame('Called parent; waiting for reply.', $registration->fresh()->staff_notes);
        $this->assertSame(1, $registration->fresh()->workflow_version);
    }

    public function test_invalid_updates_and_missing_records_leave_saved_details_unchanged(): void
    {
        Sanctum::actingAs($this->tutor);
        $registration = $this->registration();
        foreach ([['registration_status' => 'approved'], ['payment_status' => 'paid'], ['staff_notes' => str_repeat('x', 5001)], ['version' => -1]] as $changes) {
            $this->putJson('/api/admin/registrations/'.$registration->id, $this->changes($registration, $changes))->assertUnprocessable();
        }
        $this->getJson('/api/admin/registrations/999999')->assertNotFound();
        $this->assertSame('new', $registration->fresh()->registration_status);
        $this->assertNull($registration->fresh()->staff_notes);
    }

    public function test_csv_export_obeys_filters_and_neutralizes_spreadsheet_formulas(): void
    {
        Sanctum::actingAs($this->tutor);
        $this->registration(['studentName' => '=HYPERLINK("https://example.test")', 'grade' => 'Grade 9'], ['staff_notes' => ' +SUM(1,2)']);
        $this->registration(['studentName' => 'Excluded student', 'grade' => 'Grade 7']);
        $response = $this->get('/api/admin/registrations/export?'.http_build_query(['grade' => 'Grade 9']), ['Accept' => 'text/csv'])->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("' +SUM", $csv);
        $this->assertStringNotContainsString('Excluded student', $csv);
        $this->assertStringContainsString('9 January 2027', $csv);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_student_phone_is_searchable_and_exported_with_legacy_registrations_supported(): void
    {
        Sanctum::actingAs($this->tutor);
        $registration = $this->registration(['student_phone' => '5111 1111']);
        $legacy = $this->registration();
        $this->getJson('/api/admin/registrations?search=5111%201111')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/admin/registrations/'.$registration->id)->assertOk()->assertJsonPath('details.student_phone', '5111 1111');
        $this->getJson('/api/admin/registrations/'.$legacy->id)->assertOk()->assertJsonMissingPath('details.student_phone');
        $csv = $this->get('/api/admin/registrations/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('Student phone', $csv);
        $this->assertStringContainsString('5111 1111', $csv);
    }

    public function test_large_inbox_has_bounded_page_sizes_stable_sorting_and_complete_sorted_export(): void
    {
        Sanctum::actingAs($this->tutor);
        for ($i = 250; $i >= 1; $i--) {
            $this->registration(['studentName' => 'Scale Student '.str_pad((string) $i, 3, '0', STR_PAD_LEFT)],
                ['created_at' => now()->startOfDay()->addSeconds($i)]);
        }
        $this->getJson('/api/admin/registrations?per_page=25&sort=newest')->assertOk()
            ->assertJsonCount(25, 'data')->assertJsonPath('meta.last_page', 10)
            ->assertJsonPath('meta.from', 1)->assertJsonPath('meta.to', 25)->assertJsonPath('data.0.student', 'Scale Student 250');
        $this->getJson('/api/admin/registrations?per_page=50&sort=oldest')->assertOk()
            ->assertJsonCount(50, 'data')->assertJsonPath('data.0.student', 'Scale Student 001');
        $this->getJson('/api/admin/registrations?per_page=100&sort=student&page=3')->assertOk()
            ->assertJsonCount(50, 'data')->assertJsonPath('meta.from', 201)->assertJsonPath('meta.to', 250)
            ->assertJsonPath('data.0.student', 'Scale Student 201')->assertJsonPath('data.49.student', 'Scale Student 250');
        $this->getJson('/api/admin/registrations?per_page=1000')->assertUnprocessable();
        $this->getJson('/api/admin/registrations?sort=invalid')->assertUnprocessable();
        $this->getJson('/api/admin/registrations?search=Scale%20Student%20250')->assertOk()->assertJsonPath('meta.total', 1);
        $response = $this->get('/api/admin/registrations/export?sort=student')->assertOk();
        $rows = array_map('str_getcsv', explode("\n", trim($response->streamedContent())));
        $this->assertCount(251, $rows);
        $this->assertSame('Scale Student 001', $rows[1][2]);
        $this->assertSame('Scale Student 250', $rows[250][2]);
        $this->assertCount(250, array_unique(array_column(array_slice($rows, 1), 2)));
    }

    public function test_staff_can_retry_pending_acknowledgement_without_duplicate_sends_or_changed_notes(): void
    {
        Sanctum::actingAs($this->tutor);
        Mail::fake();
        $registration = $this->registration([], ['staff_notes' => 'Keep tutor notes']);
        $url = '/api/admin/registrations/'.$registration->id.'/resend-acknowledgement';
        $this->postJson($url)->assertOk()->assertJsonPath('registration.email_status', 'sent')
            ->assertJsonPath('registration.staff_notes', 'Keep tutor notes')->assertJsonPath('registration.version', 0);
        $this->postJson($url)->assertOk()->assertJsonPath('registration.email_status', 'sent');
        Mail::assertSent(RegistrationAcknowledgement::class, 1);
        $this->assertSame('new', $registration->fresh()->registration_status);
    }

    public function test_failed_acknowledgement_retry_is_truthfully_pending_and_keeps_registration(): void
    {
        Sanctum::actingAs($this->tutor);
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Simulated send failure'));
        $registration = $this->registration();
        $this->postJson('/api/admin/registrations/'.$registration->id.'/resend-acknowledgement')
            ->assertStatus(202)->assertJsonPath('registration.email_status', 'pending')
            ->assertJsonPath('registration.version', 0);
        $this->assertNull($registration->fresh()->acknowledged_at);
        $this->assertSame(1, CourseRegistration::count());
    }

    public function test_deletion_endpoints_deny_guests_and_students(): void
    {
        $this->postJson('/api/admin/registrations/deletion-preview', ['mode' => 'older'])->assertUnauthorized();
        $this->postJson('/api/admin/registrations/deletion-review', [])->assertUnauthorized();
        $this->deleteJson('/api/admin/registrations', [])->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create(['role' => 'student']));
        $this->postJson('/api/admin/registrations/deletion-preview', ['mode' => 'older'])->assertForbidden();
        $this->postJson('/api/admin/registrations/deletion-review', [])->assertForbidden();
        $this->deleteJson('/api/admin/registrations', [])->assertForbidden();
    }

    public function test_staff_delete_only_reviewed_registrations_with_exact_confirmation_and_no_user_or_email_effects(): void
    {
        Mail::fake();
        Sanctum::actingAs($this->tutor);
        $first = $this->registration(['studentName' => 'Remove this student']);
        $second = $this->registration();
        $keep = $this->registration();
        $users = User::count();
        $preview = $this->postJson('/api/admin/registrations/deletion-preview', ['mode' => 'selected', 'ids' => [$first->id, $second->id]])
            ->assertOk()->assertJsonPath('count', 2)->assertJsonPath('registrations.0.reference', $first->reference);
        $token = $preview->json('token');
        $this->assertStringContainsString('no-store', $preview->headers->get('Cache-Control'));
        $this->deleteJson('/api/admin/registrations', ['token' => $token, 'confirmation' => 'delete'])->assertUnprocessable();
        $this->assertSame(3, CourseRegistration::count());
        $this->deleteJson('/api/admin/registrations', ['token' => $token, 'confirmation' => 'DELETE', 'ids' => [$keep->id]])
            ->assertOk()->assertJsonPath('deleted', 2);
        $this->assertSame([$keep->id], CourseRegistration::pluck('id')->all());
        $this->assertSame($users, User::count());
        Mail::assertNothingSent();
        $this->deleteJson('/api/admin/registrations', ['token' => $token, 'confirmation' => 'DELETE'])->assertConflict();
        $this->assertSame(1, CourseRegistration::count());
    }

    public function test_single_delete_and_admin_access_use_the_same_review_and_confirmation(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $row = $this->registration();
        $preview = $this->postJson('/api/admin/registrations/deletion-preview', ['mode' => 'selected', 'ids' => [$row->id]])
            ->assertOk()->assertJsonPath('count', 1)->assertJsonPath('registrations.0.student', $row->details['studentName']);
        $this->deleteJson('/api/admin/registrations', ['token' => $preview->json('token'), 'confirmation' => 'DELETE'])
            ->assertOk()->assertJsonPath('deleted', 1);
        $this->assertSame(0, CourseRegistration::count());
    }

    public function test_changed_or_missing_registrations_abort_the_entire_deletion(): void
    {
        Sanctum::actingAs($this->tutor);
        $first = $this->registration();
        $second = $this->registration();
        $preview = $this->postJson('/api/admin/registrations/deletion-preview', ['mode' => 'selected', 'ids' => [$first->id, $second->id]])->assertOk();
        $second->forceFill(['staff_notes' => 'New note from another tutor'])->save();
        $this->postJson('/api/admin/registrations/deletion-review', ['token' => $preview->json('token'), 'page' => 1])->assertConflict();
        $this->deleteJson('/api/admin/registrations', ['token' => $preview->json('token'), 'confirmation' => 'DELETE'])->assertConflict();
        $this->assertSame(2, CourseRegistration::count());
        $preview = $this->postJson('/api/admin/registrations/deletion-preview', ['mode' => 'selected', 'ids' => [$first->id, $second->id]])->assertOk();
        $second->delete();
        $this->deleteJson('/api/admin/registrations', ['token' => $preview->json('token'), 'confirmation' => 'DELETE'])->assertConflict();
        $this->assertNotNull($first->fresh());
    }

    public function test_deletion_ticket_is_staff_bound_expires_and_rejects_tampering(): void
    {
        Sanctum::actingAs($this->tutor);
        $row = $this->registration();
        $token = $this->postJson('/api/admin/registrations/deletion-preview', ['mode' => 'selected', 'ids' => [$row->id]])->assertOk()->json('token');
        $this->deleteJson('/api/admin/registrations', ['token' => $token.'corrupt', 'confirmation' => 'DELETE'])->assertUnprocessable();
        Sanctum::actingAs(User::factory()->create(['role' => 'tutor']));
        $this->postJson('/api/admin/registrations/deletion-review', ['token' => $token, 'page' => 1])->assertForbidden();
        $this->deleteJson('/api/admin/registrations', ['token' => $token, 'confirmation' => 'DELETE'])->assertForbidden();
        Sanctum::actingAs($this->tutor);
        $this->travel(11)->minutes();
        $this->postJson('/api/admin/registrations/deletion-review', ['token' => $token, 'page' => 1])->assertConflict();
        $this->deleteJson('/api/admin/registrations', ['token' => $token, 'confirmation' => 'DELETE'])->assertConflict();
        $this->travelBack();
        $this->assertNotNull($row->fresh());
    }

    public function test_older_cleanup_uses_strict_one_year_cutoff_all_statuses_and_excludes_newly_inserted_rows(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-09 12:00:00', 'UTC'));
        Sanctum::actingAs($this->tutor);
        $old = $this->registration([], ['created_at' => now()->subYear()->subSecond(), 'registration_status' => 'enrolled', 'payment_status' => 'verified']);
        $boundary = $this->registration([], ['created_at' => now()->subYear()]);
        $recent = $this->registration();
        $preview = $this->postJson('/api/admin/registrations/deletion-preview', ['mode' => 'older', 'status' => 'pending'])
            ->assertOk()->assertJsonPath('count', 1)->assertJsonPath('registrations.0.reference', $old->reference);
        $late = $this->registration([], ['created_at' => now()->subYears(2)]);
        $this->deleteJson('/api/admin/registrations', ['token' => $preview->json('token'), 'confirmation' => 'DELETE'])
            ->assertOk()->assertJsonPath('deleted', 1);
        $this->assertSame([$boundary->id, $recent->id, $late->id], CourseRegistration::orderBy('id')->pluck('id')->all());
        $this->travelBack();
    }

    public function test_hundreds_of_registrations_can_be_deleted_without_loading_all_rows_in_the_browser(): void
    {
        Sanctum::actingAs($this->tutor);
        Mail::fake();
        $oldIds = [];
        for ($i = 1; $i <= 650; $i++) {
            $oldIds[] = $this->registration(['studentName' => 'Old registration '.$i],
                ['created_at' => now()->subYears(2)])->id;
        }
        for ($i = 1; $i <= 25; $i++) $this->registration(['studentName' => 'Recent registration '.$i]);
        $this->getJson('/api/admin/registrations?per_page=100&sort=oldest')
            ->assertOk()->assertJsonCount(100, 'data')->assertJsonPath('meta.total', 675)->assertJsonPath('meta.last_page', 7);
        $selected = $this->postJson('/api/admin/registrations/deletion-preview',
            ['mode' => 'selected', 'ids' => array_slice($oldIds, 0, 100)])
            ->assertOk()->assertJsonPath('count', 100)->assertJsonCount(25, 'registrations')->assertJsonPath('last_page', 4);
        $this->postJson('/api/admin/registrations/deletion-review', ['token' => $selected->json('token'), 'page' => 4])
            ->assertOk()->assertJsonCount(25, 'registrations')->assertJsonPath('registrations.24.student', 'Old registration 100');
        $this->postJson('/api/admin/registrations/deletion-review', ['token' => $selected->json('token'), 'page' => 5])->assertUnprocessable();
        $this->deleteJson('/api/admin/registrations', ['token' => $selected->json('token'), 'confirmation' => 'DELETE'])
            ->assertOk()->assertJsonPath('deleted', 100);
        $older = $this->postJson('/api/admin/registrations/deletion-preview', ['mode' => 'older'])
            ->assertOk()->assertJsonPath('count', 550)->assertJsonCount(25, 'registrations')->assertJsonPath('last_page', 22);
        $reviewed = [];
        for ($page = 1; $page <= 22; $page++) {
            $review = $this->postJson('/api/admin/registrations/deletion-review', ['token' => $older->json('token'), 'page' => $page])
                ->assertOk()->assertJsonCount(25, 'registrations')->assertJsonPath('page', $page);
            $reviewed = array_merge($reviewed, array_column($review->json('registrations'), 'reference'));
        }
        $this->assertCount(550, array_unique($reviewed));
        // More than 500 old records exercises multiple DELETE batches in the transaction.
        $this->deleteJson('/api/admin/registrations', ['token' => $older->json('token'), 'confirmation' => 'DELETE'])
            ->assertOk()->assertJsonPath('deleted', 550);
        $this->assertSame(25, CourseRegistration::count());
        $this->assertSame(0, CourseRegistration::whereIn('id', $oldIds)->count());
        $this->assertSame(1, User::count());
        Mail::assertNothingSent();
    }

    public function test_deletion_preview_validates_scope_and_cannot_produce_an_empty_delete_all(): void
    {
        Sanctum::actingAs($this->tutor);
        $row = $this->registration();
        foreach ([['mode' => 'all'], ['mode' => 'selected', 'ids' => []], ['mode' => 'selected', 'ids' => [$row->id, $row->id]],
            ['mode' => 'selected', 'ids' => range(1, 101)], ['mode' => 'older', 'ids' => [$row->id]]] as $payload) {
            $this->postJson('/api/admin/registrations/deletion-preview', $payload)->assertUnprocessable();
        }
        $this->postJson('/api/admin/registrations/deletion-preview', ['mode' => 'selected', 'ids' => [$row->id + 100]])->assertConflict();
        $this->postJson('/api/admin/registrations/deletion-preview', ['mode' => 'older'])->assertOk()->assertJsonPath('count', 0)->assertJsonPath('token', null);
        $this->deleteJson('/api/admin/registrations', ['confirmation' => 'DELETE'])->assertUnprocessable();
        $this->assertSame(1, CourseRegistration::count());
    }

    public function test_disabled_email_cannot_send_from_staff_retry(): void
    {
        config(['registration.mail_enabled' => false]);
        Sanctum::actingAs($this->tutor);
        Mail::fake();
        $registration = $this->registration();
        $this->postJson('/api/admin/registrations/'.$registration->id.'/resend-acknowledgement')
            ->assertStatus(202)->assertJsonPath('registration.email_enabled', false)
            ->assertJsonPath('registration.email_status', 'pending');
        Mail::assertNothingSent();
    }
    public function test_subject_attendance_is_visible_in_staff_list_details_and_csv_with_legacy_fallback(): void
    {
        $new = $this->registration(['subjects' => ['English', 'Mathematics'], 'timetable' => [
            ['subject' => 'English', 'batch' => null, 'note' => null, 'day' => 'Saturday', 'time' => '1 pm', 'start' => '9 January 2027', 'attendance_mode' => 'online'],
            ['subject' => 'Mathematics', 'batch' => 'Batch 2', 'note' => null, 'day' => 'Wednesday', 'time' => '3 pm', 'start' => '6 January 2027', 'attendance_mode' => 'face_to_face'],
        ]]);
        $legacy = $this->registration();
        Sanctum::actingAs($this->tutor);
        $rows = collect($this->getJson('/api/admin/registrations')->assertOk()->json('data'))->keyBy('id');
        $this->assertSame(['English' => 'Online', 'Mathematics' => 'Face-to-face'], $rows[$new->id]['subject_attendance']);
        $this->assertSame(['English' => 'Not specified'], $rows[$legacy->id]['subject_attendance']);
        $this->getJson('/api/admin/registrations/'.$new->id)->assertOk()
            ->assertJsonPath('subject_attendance.Mathematics', 'Face-to-face');
        $csv = $this->get('/api/admin/registrations/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('Online', $csv);
        $this->assertStringContainsString('Face-to-face', $csv);
        $this->assertArrayNotHasKey('attendance_modes', $legacy->fresh()->details);
    }

    public function test_staff_can_correct_attendance_without_changing_original_registration(): void
    {
        $registration = $this->registration(['subjects' => ['English', 'Mathematics']]);
        $original = $registration->details;
        $url = '/api/admin/registrations/'.$registration->id;
        $changes = $this->changes($registration, ['attendance_changes' => [
            ['subject' => 'English', 'mode' => 'face_to_face'],
            ['subject' => 'Mathematics', 'mode' => 'online'],
        ]]);
        Sanctum::actingAs(User::factory()->create(['role' => 'student']));
        $this->putJson($url, $changes)->assertForbidden();
        Sanctum::actingAs($this->tutor);
        $this->putJson($url, array_replace($changes, ['attendance_changes' => [
            ['subject' => 'Physics', 'mode' => 'face_to_face'],
        ]]))->assertUnprocessable();
        $this->putJson($url, array_replace($changes, ['attendance_changes' => [
            ['subject' => 'English', 'mode' => 'hybrid'],
        ]]))->assertUnprocessable();
        $this->putJson($url, $changes)->assertOk()
            ->assertJsonPath('subject_attendance.English', 'Face-to-face')
            ->assertJsonPath('subject_attendance.Mathematics', 'Online')
            ->assertJsonPath('payment_status', 'unverified');
        $saved = $registration->fresh();
        $this->assertSame($original, array_diff_key($saved->details, ['staff_attendance_modes' => true]));
        $this->assertSame($registration->payload_hash, $saved->payload_hash);
        $this->putJson($url, $changes)->assertConflict();
        $this->getJson('/api/admin/registrations?status=all&grade=Grade%208&subject=English&attendance=face_to_face')
            ->assertOk()->assertJsonPath('meta.total', 1);
        $classes = collect($this->getJson('/api/admin/registrations/capacities')->assertOk()->json('classes'))
            ->where('grade', 'Grade 8')->keyBy('subject');
        $this->assertSame(1, $classes['English']['face_to_face']);
        $this->assertSame(1, $classes['Mathematics']['online']);
        $this->assertSame(0, $classes['English']['unknown']);
        $this->assertStringContainsString('Face-to-face', $this->get('/api/admin/registrations/export')->assertOk()->streamedContent());
        $this->putJson($url, $this->changes($saved, ['attendance_changes' => [
            ['subject' => 'English', 'mode' => null],
        ]]))->assertOk()->assertJsonPath('subject_attendance.English', 'Not specified');
    }

}
