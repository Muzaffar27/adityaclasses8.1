<?php

namespace Tests\Feature;

use App\Models\AssessmentBatch;
use App\Models\Grade;
use App\Models\LessonAccess;
use App\Models\Subject;
use App\Models\TestPaper;
use App\Models\TestPaperAttempt;
use App\Models\TestPaperQuestion;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedLearningDatabase;
use Tests\TestCase;

class WeeklyWhatsAppReportTest extends TestCase
{
    use UsesIsolatedLearningDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareLearningDatabase(true);
        (require database_path('migrations/2026_12_04_000001_add_name_parts_to_users.php'))->up();
        (require database_path('migrations/2026_11_12_000001_create_saved_test_papers.php'))->up();
        (require database_path('migrations/2026_12_12_000001_add_marking_results_to_test_paper_attempts.php'))->up();
        (require database_path('migrations/2026_12_13_000001_create_weekly_whatsapp_reports.php'))->up();
        $this->travelTo(now()->setDate(2026, 12, 13)->setTime(10, 0));
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        $this->closeLearningDatabase();
        parent::tearDown();
    }

    public function test_staff_can_preview_the_last_full_week_by_subject_without_sending(): void
    {
        $student = User::factory()->create();
        $other = User::factory()->create();
        $staff = User::factory()->create(['role' => 'tutor']);
        $grade = Grade::create(['name' => 'Grade 8']);
        $maths = Subject::create(['name' => 'Mathematics']);
        $science = Subject::create(['name' => 'Science']);
        LessonAccess::create(['user_id' => $student->id, 'grade_id' => $grade->id,
            'subject_id' => $science->id, 'status' => 'accepted']);
        $student->studentProfile()->create(['guardian_phone' => '23055550000', 'guardian_report_consent_at' => now()]);

        $this->attempt($student, $grade, $maths, '2026-12-05 20:00:00', '2026-12-05 20:00:01', $staff);
        $this->attempt($student, $grade, $maths, '2026-12-05 19:59:59', '2026-12-09 12:00:00', $staff);
        $this->attempt($student, $grade, $maths, '2026-12-12 19:59:59', '2026-12-12 20:00:00', $staff);
        $this->attempt($student, $grade, $maths, '2026-12-12 20:00:00', '2026-12-12 20:00:01', $staff);
        $this->attempt($other, $grade, $maths, '2026-12-09 16:00:00', '2026-12-09 16:00:01', $staff);

        $url = "/api/whatsapp/weekly-preview/{$student->id}";
        $this->getJson($url)->assertUnauthorized();
        Sanctum::actingAs($other);
        $this->getJson($url)->assertForbidden();
        Sanctum::actingAs($staff);
        $preview = $this->getJson($url)->assertOk()
            ->assertJsonPath('period.start_at', '2026-12-05T20:00:00+04:00')
            ->assertJsonPath('period.end_at', '2026-12-12T20:00:00+04:00')
            ->assertJsonPath('guardian.report_consent', true)
            ->assertJsonMissing(['guardian_phone' => '23055550000'])
            ->assertJsonPath('subjects.0.name', 'Mathematics')
            ->assertJsonCount(3, 'subjects.0.tests')
            ->assertJsonPath('subjects.0.tests.0.grade', 'Grade 8')
            ->assertJsonPath('subjects.0.tests.0.score', 12)
            ->assertJsonPath('subjects.0.tests.1.score', 12)
            ->assertJsonPath('subjects.0.tests.2.status', 'awaiting_review')
            ->assertJsonPath('subjects.0.tests.2.score', null)
            ->assertJsonPath('subjects.1.name', 'Science')
            ->assertJsonCount(0, 'subjects.1.tests');
        $this->assertStringContainsString('no-store', $preview->headers->get('Cache-Control'));
        $this->assertSame(0, Artisan::call('whatsapp:weekly-reports', ['--student' => (string) $student->id]));
        $this->assertStringContainsString("*Grade 8* · Mathematics · *A*\n\u{2060}\u{2002}\u{2002}*A* / *A* / Awaiting marking · Fractions", Artisan::output());
        Http::assertNothingSent();
    }

    public function test_weekly_dispatch_sends_real_results_once_for_consented_students_and_admins_only(): void
    {
        config(['services.whatsapp' => [
            'access_token' => 'fake-token', 'phone_number_id' => '123', 'graph_version' => 'v25.0',
            'weekly_enabled' => true, 'weekly_template' => 'weekly_test_results', 'weekly_language' => 'en_US',
        ]]);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'accepted-id']]])]);
        $grade = Grade::create(['name' => 'Grade 8']);
        $subject = Subject::create(['name' => 'Mathematics']);
        $admin = User::factory()->create(['name' => 'Short name', 'first_name' => 'Admin', 'last_name' => 'Learner', 'role' => 'admin']);
        $student = User::factory()->create(['name' => 'Student learner', 'first_name' => 'Student']);
        $tutor = User::factory()->create(['role' => 'tutor']);
        $noConsent = User::factory()->create();
        $noTests = User::factory()->create();
        foreach ([[$admin, '55550001'], [$student, '55550002'], [$tutor, '55550003'], [$noTests, '55550004']] as [$user, $number]) {
            $user->studentProfile()->create(['guardian_phone' => $number, 'guardian_report_consent_at' => now()]);
        }
        foreach ([$admin, $student, $tutor, $noConsent] as $learner) {
            $this->attempt($learner, $grade, $subject, '2026-12-09 14:00:00', '2026-12-09 14:01:00', $admin);
        }
        $lowerGrade = Grade::create(['name' => 'Grade 7']);
        $this->attempt($admin, $lowerGrade, $subject, '2026-12-10 14:00:00', '2026-12-10 14:01:00', $admin);
        $this->attempt($admin, $grade, $subject, '2026-12-11 14:00:00', '2026-12-11 14:01:00', $admin, 'HCF & LCM', score: 7, total: 10);
        Sanctum::actingAs($tutor);
        $this->getJson("/api/whatsapp/weekly-preview/{$admin->id}")->assertNotFound();
        $this->getJson("/api/whatsapp/weekly-preview/{$tutor->id}")->assertNotFound();
        Sanctum::actingAs($admin);
        $this->getJson("/api/whatsapp/weekly-preview/{$admin->id}")->assertOk()->assertJsonPath('subjects.0.tests.0.score', 12);
        $this->assertSame(0, Artisan::call('whatsapp:weekly-reports', ['--student' => (string) $admin->id]));
        $preview = Artisan::output();
        $this->assertStringStartsWith("*Admin Learner*\nAditya Classes\n\n*Weekly Assessment Report*\n_5–12 December 2026_\n\n", $preview);
        $indent = "\u{2060}\u{2002}\u{2002}";
        $this->assertStringContainsString("*Grade 7* · Mathematics · *A*\n{$indent}*A* · Fractions\n\n*Grade 8* · Mathematics · *B*\n{$indent}*A* · Fractions\n{$indent}*A* · HCF & LCM", $preview);
        $this->assertSame(1, substr_count($preview, 'Grade 8'));
        Http::assertNothingSent();
        $this->artisan('whatsapp:weekly-reports', ['--send' => true])->assertSuccessful();
        $this->artisan('whatsapp:weekly-reports', ['--send' => true])->assertSuccessful();
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request['to'] === '23055550001'
            && $request['template']['components'][0]['parameters'][0]['text'] === 'Admin Learner'
            && $request['template']['components'][0]['parameters'][2]['text'] === 'Grade 7 · Mathematics · A; A · Fractions | Grade 8 · Mathematics · B; A · Fractions; A · HCF & LCM');
        Http::assertSent(fn ($request) => $request['to'] === '23055550002'
            && $request['template']['components'][0]['parameters'][0]['text'] === 'Student learner');
        $this->assertDatabaseCount('weekly_whatsapp_reports', 2);
    }

    public function test_existing_whatsapp_test_route_targets_the_configured_test_recipient(): void
    {
        config(['services.whatsapp' => [
            'access_token' => 'fake-token',
            'phone_number_id' => '123',
            'graph_version' => 'v25.0',
            'test_recipient' => '+230 5555 0000',
        ]]);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'test-message']]])]);

        Sanctum::actingAs(User::factory()->create(['role' => 'tutor']));
        $this->postJson('/api/whatsapp/test', ['message' => 'Weekly report connection test'])
            ->assertOk()->assertJsonPath('message_id', 'test-message');

        Http::assertSent(fn ($request) => $request->url() === 'https://graph.facebook.com/v25.0/123/messages'
            && $request['to'] === '23055550000' && $request['text']['body'] === 'Weekly report connection test');
        Http::assertSentCount(1);
    }

    private function attempt(User $student, Grade $grade, Subject $subject, string $submitted, string $marked, User $staff,
        string $topic = 'Fractions', float $score = 12, float $total = 15): void
    {
        $batch = AssessmentBatch::create(['id' => (string) Str::uuid(), 'student_id' => $student->id,
            'grade_id' => $grade->id, 'subject_id' => $subject->id, 'purpose' => 'main',
            'batch_key' => (string) Str::uuid(), 'topics' => [$topic]]);
        $paper = TestPaper::create(['id' => (string) Str::uuid(), 'batch_id' => $batch->id, 'version' => 1,
            'creation_key' => (string) Str::uuid(), 'created_by' => $staff->id, 'blueprint' => 'three-topics-15-v1',
            'status' => 'marked', 'grade_name' => $grade->name, 'subject_name' => $subject->name]);
        $results = [];
        for ($position = 1; $position <= 5; $position++) {
            TestPaperQuestion::create(['paper_id' => $paper->id, 'position' => $position,
                'source_question_id' => hash('sha256', (string) $position), 'topic' => $topic,
                'content' => ['text' => "Question $position"], 'provenance' => []]);
            $results[$position] = ['correct' => $position < 5];
        }
        TestPaperAttempt::create(['id' => (string) Str::uuid(), 'paper_id' => $paper->id,
            'submitted_at' => $submitted, 'marked_at' => $marked, 'score' => $score, 'total_marks' => $total,
            'marking_results' => $results]);
    }
}
