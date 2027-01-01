<?php

namespace Tests\Feature;

use App\Models\AssessmentBatch;
use App\Models\Grade;
use App\Models\Lesson;
use App\Models\LessonAccess;
use App\Models\LessonQuestionSource;
use App\Models\QuestionAnswerKey;
use App\Models\QuestionReview;
use App\Models\Subject;
use App\Models\TestPaper;
use App\Models\User;
use App\Services\ExactMathAnswerService;
use App\Services\QuestionAnswerKeyService;
use App\Services\QuestionReviewService;
use App\Services\TestPaperReadinessService;
use App\Services\WorkersAiAnswerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedLearningDatabase;
use Tests\TestCase;

class QuestionAnswerKeyTest extends TestCase
{
    use UsesIsolatedLearningDatabase;
    private User $tutor;
    private User $student;
    private string $question;
    private array $input;

    protected function setUp(): void
    {
        parent::setUp(); $this->prepareLearningDatabase();
        config(['answer_ai.enabled' => false, 'answer_ai.automatic' => false]);
        foreach (['2026_10_19_000001_create_lesson_question_sources_table.php', '2026_10_19_000002_create_question_reviews_table.php',
            '2026_11_01_000001_create_question_corrections_table.php', '2026_11_12_000001_create_saved_test_papers.php',
            '2026_11_12_000002_create_question_answer_keys.php'] as $file) (require database_path('migrations/'.$file))->up();
        Storage::fake('local');
        $this->tutor = User::factory()->create(['role' => 'tutor']); $this->student = User::factory()->create(['role' => 'student']);
        $grade = Grade::create(['name' => 'Grade 8'])->id; $subject = Subject::create(['name' => 'Mathematics'])->id;
        $this->student->studentProfile()->create(['grade_id' => $grade]);
        LessonAccess::create(['user_id' => $this->student->id, 'grade_id' => $grade, 'subject_id' => $subject, 'status' => 'accepted']);
        $this->input = ['student_id' => $this->student->id, 'grade_id' => $grade, 'subject_id' => $subject, 'purpose' => 'main',
            'topics' => ['A', 'B', 'C'], 'batch_key' => (string) Str::uuid()];
        $bank = [];
        foreach (['A', 'B', 'C'] as $index => $topic) {
            $lesson = Lesson::create(['grade_id' => $grade, 'subject_id' => $subject, 'topic' => $topic, 'title' => "Lesson $topic",
                'vimeo_url' => 'https://player.vimeo.com/video/1', 'is_active' => true]);
            $path = "lesson-pdfs/$topic.pdf"; Storage::disk('local')->put($path, "%PDF-1.4 $topic"); $lesson->update(['question_pdf_path' => $path]);
            $source = LessonQuestionSource::where('lesson_id', $lesson->id)->sole(); $ids = [];
            for ($i = 0; $i < 5; $i++) {
                $id = hash('sha256', "$topic:$i"); $ids[] = $id;
                $content = ['instructions' => 'Calculate:', 'math' => ['type' => 'number', 'value' => (string) ($index * 5 + $i + 1)]];
                if ($topic === 'A' && $i === 0) {
                    $this->question = $id;
                    $content['math'] = ['type' => 'expression', 'children' => [
                        ['type' => 'fraction', 'numerator' => ['type' => 'number', 'value' => '3'], 'denominator' => ['type' => 'number', 'value' => '4']],
                        ['type' => 'operator', 'value' => '+'],
                        ['type' => 'fraction', 'numerator' => ['type' => 'number', 'value' => '1'], 'denominator' => ['type' => 'number', 'value' => '2']]]];
                }
                $bank[$id] = $content + ['id' => $id, 'active' => true, 'grade_id' => $grade, 'subject_id' => $subject,
                    'origins' => [['source_key' => "$grade:$subject:{$lesson->id}:question", 'source_sha256' => hash('sha256', "%PDF-1.4 $topic"), 'page' => 1, 'label' => (string) $i]]];
                QuestionReview::create(['id' => $id, 'grade_id' => $grade, 'subject_id' => $subject, 'status' => 'approved', 'content' => $content, 'origins' => []]);
            }
            $source->update(['status' => 'processed', 'source_sha256' => hash('sha256', "%PDF-1.4 $topic"), 'question_ids' => $ids]);
        }
        Storage::disk('local')->put('structured/bank.json', json_encode(['questions' => $bank]));
        Sanctum::actingAs($this->tutor);
    }

    protected function tearDown(): void { $this->closeLearningDatabase(); parent::tearDown(); }

    public function test_recovery_import_checks_ownership_hash_history_and_preserves_tutor_review(): void
    {
        $service = app(QuestionAnswerKeyService::class);
        $hash = $service->contentHash($service->currentQuestion($this->question)['content']);
        $row = ['id' => $this->question, 'status' => 'pending_review', 'hash' => $hash, 'answer' => '5/4', 'work' => '3/4 + 2/4 = 5/4'];
        $path = 'question-bank-worker/review.json';
        $cmd = 'assessments:import-recovery-answers';
        $args = ['manifest' => 'review.json', '--reviewer' => $this->tutor->id];
        Storage::disk('local')->put($path, json_encode([$row, $row]));
        $this->artisan($cmd, $args + ['--apply' => true])->assertFailed();
        Storage::disk('local')->put($path, json_encode([$row, ['id' => hash('sha256', 'A:1')] + $row,
            ['id' => hash('sha256', 'A:2'), 'status' => 'hold'] + $row]));
        $this->artisan($cmd, array_replace($args, ['--reviewer' => $this->student->id, '--apply' => true]))->assertFailed();
        $this->artisan($cmd, $args)->assertSuccessful();
        self::assertSame(0, QuestionAnswerKey::count());
        $this->artisan($cmd, $args + ['--apply' => true])->assertSuccessful();
        $this->artisan($cmd, $args + ['--apply' => true])->assertSuccessful();
        $draft = QuestionAnswerKey::sole();
        self::assertSame($this->question, $draft->question_id);
        self::assertSame('1.00', $draft->answer['marks']);
        self::assertNull($service->applyOneMarkPlan($this->tutor, $this->question, $hash, $draft->id));
        self::assertSame('draft', $draft->fresh()->status);
    }

    public function test_geometry_drafts_need_tutor_review_and_conflicting_equations_skip_ai(): void
    {
        $maths = app(ExactMathAnswerService::class);
        $keys = app(QuestionAnswerKeyService::class);
        $ai = app(WorkersAiAnswerService::class);
        $content = ['instructions' => 'Direct Area Calculations', 'diagrams' => [['path' => 'example.png']]];
        foreach ([
            'Find the area of a square with a side length of 9 cm' => '81 cm²',
            'Find the area of a triangle with a base of 7.5 cm and a height of 4.2 cm..' => '15.75 cm²',
            'Calculate the area of a rectangle with a length of 14 m and a width of 6 m.' => '84 m²',
        ] as $text => $expected) {
            $question = $content + compact('text');
            $answer = $maths->suggest($question)['answer'];
            self::assertSame($expected, $answer['final_answer']);
            self::assertSame('review', $keys->oneMarkPlan($question, $answer)['action']);
            self::assertFalse($ai->eligibleFor($question));
        }
        foreach (['Diagram:', 'Find the area of a triangle with a base of 10 cm and a height of 6 m.'] as $text) {
            self::assertFalse($maths->suggest($content + compact('text'))['supported']);
        }
        self::assertFalse($ai->eligibleFor(['text' => "3x + 2y = 11\n3x+2y = 1"]));
        self::assertTrue($ai->eligibleFor(['text' => "3x + 2y = 11\n3x-2y = 1"]));
    }

    private function answer(): array
    {
        return ['final_answer' => '5/4', 'accepted_answers' => ['1.25', '1 1/4'], 'working' => ['3/4 + 2/4 = 5/4'],
            'marks' => '2.00', 'marking_method' => 'exact_numeric', 'answer_form' => 'equivalent_numeric', 'unit' => null, 'rubric' => []];
    }

    private function draft(?array $answer = null, ?string $request = null): array
    {
        $service = app(QuestionAnswerKeyService::class);
        $hash = $service->contentHash($service->currentQuestion($this->question)['content']);
        return $this->postJson('/api/admin/question-answer-keys/questions/'.$this->question,
            ['answer' => $answer ?? $this->answer(), 'request_key' => $request ?? (string) Str::uuid(), 'question_content_hash' => $hash])->assertOk()->json();
    }

    private function approve(array $key): void
    {
        $this->postJson('/api/admin/question-answer-keys/'.$key['id'].'/approve', ['question_content_hash' => $key['question_content_hash']])->assertOk()->assertJsonPath('status', 'approved');
    }

    public function test_verified_answer_automation_approves_a_new_one_mark_version_once(): void
    {
        $draft = $this->draft();
        $this->artisan('assessments:approve-verified-answers')->assertSuccessful();
        $this->assertDatabaseCount('question_answer_keys', 1);
        $this->artisan('assessments:approve-verified-answers', ['--apply' => true])->assertSuccessful();
        $this->artisan('assessments:approve-verified-answers', ['--apply' => true])->assertSuccessful();
        $this->assertDatabaseCount('question_answer_keys', 2);
        $original = QuestionAnswerKey::findOrFail($draft['id']);
        $this->assertSame('draft', $original->status);
        $this->assertSame('2.00', $original->answer['marks']);
        $approved = QuestionAnswerKey::where('status', 'approved')->sole();
        $this->assertSame('1.00', $approved->answer['marks']);
        $this->assertSame('5/4', $approved->answer['final_answer']);
        $this->assertSame('auto-verified-exact-v1', $approved->generator);
        $this->assertFalse($approved->validation['human_approval_required']);
    }

    public function test_answer_automation_normalizes_but_does_not_approve_a_mismatched_draft(): void
    {
        $answer = array_replace($this->answer(), ['final_answer' => '7', 'accepted_answers' => ['7'], 'marks' => null,
            'marking_method' => 'tutor_review', 'answer_form' => 'tutor_review']);
        $draft = $this->draft($answer);
        $this->artisan('assessments:approve-verified-answers', ['--apply' => true])->assertSuccessful();
        $this->artisan('assessments:approve-verified-answers', ['--apply' => true])->assertSuccessful();
        $this->assertDatabaseCount('question_answer_keys', 2);
        $this->assertDatabaseMissing('question_answer_keys', ['status' => 'approved']);
        $this->assertNull(QuestionAnswerKey::findOrFail($draft['id'])->answer['marks']);
        $new = QuestionAnswerKey::where('question_id', $this->question)->orderByDesc('version')->firstOrFail();
        $this->assertSame('1.00', $new->answer['marks']);
        $this->assertSame('7', $new->answer['final_answer']);
        $this->assertSame('draft', $new->status);
    }

    public function test_extended_solver_replaces_an_incorrect_draft_with_a_verified_answer(): void
    {
        $disk = Storage::disk('local');
        $bank = json_decode($disk->get('structured/bank.json'), true);
        $question = &$bank['questions'][$this->question];
        unset($question['math']);
        $question['instructions'] = 'Calculating sales and usual price In a sale the price of all items decreases by 20%.';
        $question['text'] = 'If the price of a laptop is Rs 50,000 during the sale, calculate its normal price.';
        $disk->put('structured/bank.json', json_encode($bank));
        $incorrect = $this->draft(array_replace($this->answer(), ['final_answer' => '40000', 'accepted_answers' => ['40000'],
            'marking_method' => 'tutor_review', 'answer_form' => 'tutor_review', 'marks' => '1.00']));
        $this->artisan('assessments:approve-verified-answers', ['--apply' => true])->assertSuccessful();
        $approved = QuestionAnswerKey::where('status', 'approved')->sole();
        $this->assertSame('62500', $approved->answer['final_answer']);
        $this->assertSame('Rs', $approved->answer['unit']);
        $this->assertSame('1.00', $approved->answer['marks']);
        $this->assertSame('40000', QuestionAnswerKey::findOrFail($incorrect['id'])->answer['final_answer']);
        $this->assertSame('draft', QuestionAnswerKey::findOrFail($incorrect['id'])->status);
    }

    public function test_verified_numeric_upgrade_preserves_reviewed_history_and_requires_agreement(): void
    {
        $disk = Storage::disk('local');
        $bank = json_decode($disk->get('structured/bank.json'), true);
        $question = &$bank['questions'][$this->question];
        unset($question['math']);
        $question['instructions'] = 'Convert each of the following';
        $question['text'] = '7.5 m to cm';
        $disk->put('structured/bank.json', json_encode($bank));
        $answer = array_replace($this->answer(), ['final_answer' => '750 cm', 'accepted_answers' => [], 'working' => ['7.5 times 100 = 750 cm.'],
            'marking_method' => 'tutor_review', 'answer_form' => 'tutor_review', 'marks' => '1.00',
            'rubric' => [['description' => 'Correct conversion.', 'marks' => '1.00']]]);
        $original = $this->draft($answer);
        $this->approve($original);
        $service = app(QuestionAnswerKeyService::class);
        $content = $service->currentQuestion($this->question)['content'];
        $this->assertNull($service->verifiedAutomaticUpgrade($content, array_replace($answer, ['final_answer' => '500 cm'])));
        $this->assertNull($service->verifiedAutomaticUpgrade($content, array_replace($answer, ['accepted_answers' => ['500 cm']])));
        $this->artisan('assessments:upgrade-verified-automatic-keys')->assertSuccessful();
        $this->assertDatabaseCount('question_answer_keys', 1);
        $this->artisan('assessments:upgrade-verified-automatic-keys', ['--apply' => true, '--reviewer' => $this->tutor->id])->assertSuccessful();
        $this->assertDatabaseCount('question_answer_keys', 2);
        $latest = $service->approvedFor([$this->question => ['content' => $content]])[$this->question];
        $this->assertSame('exact_numeric', $latest->answer['marking_method']);
        $this->assertSame('750', $latest->answer['final_answer']);
        $this->assertTrue($latest->answer['unit_optional']);
        $this->assertSame('tutor_review', QuestionAnswerKey::findOrFail($original['id'])->answer['marking_method']);
        $this->assertNull($service->upgradeApprovedAutomatic($this->tutor, $this->question, $original['question_content_hash'], $original['id']));
        $this->artisan('assessments:upgrade-verified-automatic-keys', ['--apply' => true, '--reviewer' => $this->tutor->id])->assertSuccessful();
        $this->assertDatabaseCount('question_answer_keys', 2);
    }

    public function test_verified_symbolic_upgrade_is_source_bound_and_automatically_markable(): void
    {
        $disk = Storage::disk('local');
        $bank = json_decode($disk->get('structured/bank.json'), true);
        $question = &$bank['questions'][$this->question];
        unset($question['math']);
        $question['instructions'] = 'Solve the simultaneous equations:';
        $question['text'] = "3x-4y=5\n2x+5y=11";
        $disk->put('structured/bank.json', json_encode($bank));
        $answer = array_replace($this->answer(), ['final_answer' => 'x=3, y=1', 'accepted_answers' => ['y=1,x=3'],
            'working' => ['Eliminate y and substitute back.'], 'marking_method' => 'tutor_review', 'answer_form' => 'tutor_review',
            'marks' => '1.00', 'rubric' => [['description' => 'Correct values.', 'marks' => '1.00']]]);
        $old = $this->draft($answer);
        $this->approve($old);
        $service = app(QuestionAnswerKeyService::class);
        $content = $service->currentQuestion($this->question)['content'];
        $this->assertNull($service->verifiedAutomaticUpgrade($content, array_replace($answer, ['final_answer'=>'x=1,y=3'])));
        $new = $service->upgradeApprovedAutomatic($this->tutor, $this->question, $old['question_content_hash'], $old['id']);
        $this->assertSame('exact_symbolic', $new->answer['marking_method']);
        $this->assertSame('variable_values', $new->answer['answer_form']);
        $this->assertTrue(app(ExactMathAnswerService::class)->compareFinalAnswer('y=1,x=3', $new->answer));
        $this->assertSame('tutor_review', QuestionAnswerKey::findOrFail($old['id'])->answer['marking_method']);
        $this->assertSame($new->id, $service->approvedFor([$this->question=>['content'=>$content]])[$this->question]->id);
    }

    public function test_graph_upgrade_preserves_tutor_reference_and_exposes_only_blank_plot(): void
    {
        $disk=Storage::disk('local');
        $bank=json_decode($disk->get('structured/bank.json'),true);
        $question=&$bank['questions'][$this->question];
        unset($question['math']);
        $question['instructions']='';
        $question['text']='Draw the graph of y = 2(x + 1)² − 2 showing intersections with the axes.';
        $disk->put('structured/bank.json',json_encode($bank));
        $service=app(QuestionAnswerKeyService::class);
        $content=$service->currentQuestion($this->question)['content'];
        $reference=app(ExactMathAnswerService::class)->suggest($content)['answer']['final_answer'];
        $answer=array_replace($this->answer(),['final_answer'=>$reference,'accepted_answers'=>[], 'working'=>['Sketch the parabola through the verified points.'], 'marking_method'=>'tutor_review','answer_form'=>'tutor_review','marks'=>'1.00','rubric'=>[['description'=>'Correct curve and intersections.','marks'=>'1.00']]]);
        $old=$this->draft($answer);$this->approve($old);
        $new=$service->upgradeApprovedAutomatic($this->tutor,$this->question,$old['question_content_hash'],$old['id']);
        $this->assertSame('graph_sketch',$new->answer['answer_form']);
        $this->assertSame('tutor_review',QuestionAnswerKey::findOrFail($old['id'])->answer['marking_method']);
        $this->assertNull(app(ExactMathAnswerService::class)->compareFinalAnswer($reference,$new->answer));
        $paper=$this->postJson('/api/admin/test-papers',$this->input)->assertOk()->json();
        $graph=collect($paper['questions'])->firstWhere('source_question_id',$this->question);
        $this->assertNotNull($graph['graph_input']??null);
        $this->assertArrayNotHasKey('reference',$graph['graph_input']);
        $this->assertArrayNotHasKey('vertex',$graph['graph_input']);
        $this->assertArrayNotHasKey('marking_snapshot',$graph);
    }

    public function test_answer_approval_publishes_verified_practice_once(): void
    {
        (require database_path('migrations/2026_12_16_000001_create_topic_practice.php'))->up();
        $key = $this->draft();
        $this->approve($key);
        $this->approve($key);
        $rows = \Illuminate\Support\Facades\DB::table('practice_variations')->get();
        $this->assertCount(30, $rows);
        $this->assertCount(30, $rows->map(fn ($r) => json_decode($r->snapshot, true)['content'])->unique());
        foreach ($rows as $row) {
            $this->assertSame('approved', $row->status);
            $this->assertTrue(json_decode($row->snapshot, true)['auto_approved']);
        }
        Sanctum::actingAs($this->student);
        $this->getJson('/api/test-papers/practice/topics')->assertOk()->assertJsonPath('topics.0.size', 10);
    }

    public function test_practice_backfill_is_explicit_and_repeatable(): void
    {
        $this->approve($this->draft());
        (require database_path('migrations/2026_12_16_000001_create_topic_practice.php'))->up();
        $this->artisan('assessments:publish-practice')->assertSuccessful();
        $this->assertDatabaseCount('practice_variations', 0);
        for ($i = 0; $i < 2; $i++) {
            $this->artisan('assessments:publish-practice --apply')->assertSuccessful();
            $this->assertDatabaseCount('practice_variations', 30);
        }
    }

    public function test_independent_practice_publishes_without_pdf_and_can_be_marked_by_a_student(): void
    {
        (require database_path('migrations/2026_12_16_000001_create_topic_practice.php'))->up();
        $example = Lesson::firstOrFail();
        $lesson = Lesson::create(['grade_id' => $example->grade_id, 'subject_id' => $example->subject_id,
            'topic' => '18. Coordinates Geometry', 'title' => 'Coordinates Geometry (Introduction)',
            'vimeo_url' => 'https://player.vimeo.com/video/1', 'is_active' => true]);
        $pool = \App\Services\TopicPractice::pool($lesson->grade_id, $lesson->subject_id, $lesson->topic);
        $sourceCount = LessonQuestionSource::count();
        $reviewCount = QuestionReview::count();
        $this->artisan('assessments:publish-practice')->assertSuccessful();
        $this->assertDatabaseCount('practice_variations', 0);
        $this->artisan('assessments:publish-practice --apply')->assertSuccessful();
        $this->artisan('assessments:publish-practice --apply')->assertSuccessful();
        $this->assertDatabaseCount('practice_variations', 30);
        $this->assertSame($sourceCount, LessonQuestionSource::count());
        $this->assertSame($reviewCount, QuestionReview::count());
        $this->assertNull($lesson->fresh()->question_pdf_path);
        $this->getJson('/api/admin/generation-report/'.$pool)->assertOk()->assertJsonCount(30, 'rows');
        (require database_path('migrations/2026_12_23_000001_create_tutor_groups.php'))->up();
        (require database_path('migrations/2026_12_23_000002_create_classroom_help.php'))->up();
        $group = $this->postJson('/api/admin/tutor-groups', ['name' => 'Practice', 'student_ids' => [$this->student->id]])->assertOk()->json('id');
        Sanctum::actingAs($this->student);
        $url = '/api/test-papers/practice';
        $this->getJson($url.'/topics')->assertOk()->assertJsonFragment(['id' => $pool, 'size' => 10]);
        $test = $this->postJson($url.'/'.$pool.'/start')->assertOk()->assertJsonCount(10, 'questions')->json();
        $this->postJson('/api/test-papers/presence', ['type' => 'practice', 'id' => $test['id'], 'question' => 3])->assertNoContent();
        $help = '/api/test-papers/classroom/practice/'.$test['id'].'/3';
        $this->postJson($help, ['action'=>'raise'])->assertOk();
        Sanctum::actingAs($this->tutor);
        $hash = $this->getJson("$help?group=$group")->assertOk()->assertJsonPath('requested',true)
            ->assertJsonPath('content.text',$test['questions'][2]['text'])->assertJsonMissingPath('content.answer')->json('draft_hash');
        $this->postJson("$help?group=$group", ['action'=>'send', 'ink'=>[], 'note'=>'Check the signs', 'draft_hash'=>$hash])->assertOk();
        $this->getJson("/api/admin/tutor-groups/$group/progress")->assertOk()
            ->assertJsonPath('students.0.test.topic', $lesson->topic)->assertJsonPath('students.0.test.question', 3)
            ->assertJsonPath('students.0.test.completed.0', false);
        Sanctum::actingAs($this->student);
        $answers = [];
        foreach ($test['questions'] as $question) {
            preg_match('/A\((-?\d+), (-?\d+)\) and B\((-?\d+), (-?\d+)\)/', $question['text'], $matches);
            [, $x1, $y1, $x2, $y2] = $matches;
            $answer = str_contains($question['text'], 'gradient') ? ($y2 - $y1) / ($x2 - $x1)
                : (str_contains($question['text'], 'x-coordinate') ? ($x1 + $x2) / 2 : ($y1 + $y2) / 2);
            $answers[] = ['answer' => (string) $answer, 'working' => ''];
        }
        $submitted = $this->putJson($url.'/'.$test['id'], ['answers' => $answers, 'revision' => 0, 'submit' => true])->assertOk()->json();
        $this->assertSame(10, collect($submitted['results'])->where('correct', true)->count());
        $this->getJson($help)->assertOk()->assertJsonPath('board.note','Check the signs')->assertJsonPath('active',false);
        Sanctum::actingAs($this->tutor);
        $this->getJson("/api/admin/tutor-groups/$group/progress")->assertOk()
            ->assertJsonPath('students.0.test.status', 'submitted')->assertJsonPath('students.0.test.completed.0', true);
        Sanctum::actingAs(User::factory()->create(['role' => 'student']));
        $this->postJson($url.'/'.$pool.'/start')->assertForbidden();
    }

    public function test_official_paper_uses_verified_practice_to_fill_starter_shortages_and_marks_from_saved_keys(): void
    {
        foreach (['2026_12_16_000001_create_topic_practice.php', '2026_11_12_000004_create_test_paper_responses.php',
            '2026_12_12_000001_add_marking_results_to_test_paper_attempts.php'] as $file) (require database_path('migrations/'.$file))->up();
        $topics = ['18. Coordinates Geometry', 'Percentage', 'Rates'];
        foreach ($topics as $topic) {
            Lesson::create(['grade_id' => $this->input['grade_id'], 'subject_id' => $this->input['subject_id'],
                'topic' => $topic, 'title' => $topic, 'is_active' => true]);
        }
        $this->artisan('assessments:publish-practice --apply')->assertSuccessful();
        $readiness = app(TestPaperReadinessService::class);
        $counts = $readiness->approvedCountsByTopic($this->input['grade_id'], $this->input['subject_id'], []);
        foreach ($topics as $topic) $this->assertSame(30, $counts[$topic]);
        $preview = $readiness->preview($this->input['grade_id'], $this->input['subject_id'], ['A', $topics[0], $topics[1]]);
        $this->assertTrue($preview['ready']);
        $this->assertSame(10, $preview['practice_count']);
        $this->assertArrayNotHasKey('practice_snapshots', $preview);
        $lesson = Lesson::where('topic', $topics[2])->sole();
        $path = 'lesson-pdfs/unanswered-rates.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 unanswered rates');
        $lesson->update(['question_pdf_path' => $path]);
        $source = LessonQuestionSource::where('lesson_id', $lesson->id)->sole();
        $sourceId = hash('sha256', 'unanswered-rates');
        $content = ['text' => 'An approved question awaiting its answer key.'];
        $bank = json_decode(Storage::disk('local')->get('structured/bank.json'), true);
        $sha = hash('sha256', '%PDF-1.4 unanswered rates');
        $bank['questions'][$sourceId] = $content + ['id' => $sourceId, 'active' => true, 'grade_id' => $lesson->grade_id,
            'subject_id' => $lesson->subject_id, 'origins' => [['source_key' => $lesson->grade_id.':'.$lesson->subject_id.':'.$lesson->id.':question',
                'source_sha256' => $sha, 'page' => 1, 'label' => '1']]];
        Storage::disk('local')->put('structured/bank.json', json_encode($bank));
        $source->update(['status' => 'processed', 'source_sha256' => $sha, 'question_ids' => [$sourceId]]);
        QuestionReview::create(['id' => $sourceId, 'grade_id' => $lesson->grade_id, 'subject_id' => $lesson->subject_id,
            'status' => 'approved', 'content' => $content, 'origins' => []]);
        $keys = app(QuestionAnswerKeyService::class);
        $hash = $keys->contentHash($content);
        $reviewed = $keys->draft($this->tutor, $sourceId, (string) Str::uuid(), $hash, [
            'final_answer' => 'A written explanation', 'accepted_answers' => [], 'working' => ['Explain the result.'],
            'marks' => '1.00', 'marking_method' => 'tutor_review', 'answer_form' => 'tutor_review',
            'unit' => null, 'rubric' => [['description' => 'Correct explanation.', 'marks' => '1.00']],
        ]);
        $keys->approve($this->tutor, $reviewed->id, $hash);
        $id = $this->postJson('/api/admin/test-papers', array_replace($this->input, ['topics' => $topics]))
            ->assertOk()->assertJsonPath('marking_ready', true)->json('id');
        $paper = TestPaper::findOrFail($id);
        $this->assertCount(15, $paper->questions);
        $this->assertSame(15, $paper->questions->pluck('source_question_id')->unique()->count());
        $this->assertTrue($paper->questions->every(fn ($q) => $q->provenance['kind'] === 'published_practice'));
        $this->assertSame('15.00', $paper->attempt->total_marks);
        $next = $readiness->preview($this->input['grade_id'], $this->input['subject_id'], $topics, $paper->questions->pluck('source_question_id')->all());
        $this->assertTrue($next['ready']);
        $this->assertEmpty(array_intersect(array_column($next['questions'], 'id'), $paper->questions->pluck('source_question_id')->all()));
        Sanctum::actingAs($this->student);
        $url = '/api/test-papers/'.$id;
        $this->postJson($url.'/start')->assertOk()->assertJsonCount(15, 'questions')->assertJsonMissingPath('questions.0.marking_snapshot');
        $answers = $paper->questions->map(fn ($q) => ['number' => $q->position, 'answer' => $q->marking_snapshot['answer']['final_answer'], 'working' => ''])->all();
        $this->putJson($url.'/answers', ['revision' => 0, 'answers' => $answers])->assertOk();
        $this->postJson($url.'/submit', ['revision' => 1])->assertOk()->assertJsonPath('status', 'marked');
        $this->assertSame('15.00', $paper->fresh()->attempt->score);
    }

    public function test_completed_topics_trigger_one_automatic_paper_using_published_practice(): void
    {
        foreach (['2026_12_16_000001_create_topic_practice.php', '2026_11_12_000003_create_automatic_assessment_tracking.php',
            '2026_10_02_000001_add_student_learning_days.php'] as $file) (require database_path('migrations/'.$file))->up();
        $topics = ['18. Coordinates Geometry', 'Percentage', 'Rates'];
        $lessons = [];
        foreach ($topics as $topic) {
            $lessons[] = Lesson::create(['grade_id' => $this->input['grade_id'], 'subject_id' => $this->input['subject_id'],
                'topic' => $topic, 'title' => $topic, 'vimeo_url' => 'https://player.vimeo.com/video/123', 'is_active' => true]);
        }
        $this->artisan('assessments:publish-practice --apply')->assertSuccessful();
        $service = app(\App\Services\AutomaticAssessmentService::class);
        $enrolment = $service->enrol($this->tutor, $this->student, $this->input['grade_id'], $this->input['subject_id']);
        Sanctum::actingAs($this->student);
        foreach ($lessons as $index => $lesson) {
            $this->travel(2)->seconds();
            $this->putJson('/api/lesson-progress/'.$lesson->id.'/completion', ['video_url' => $lesson->vimeo_url])->assertOk();
            $result = $service->reconcile($enrolment->id);
            $this->assertSame($index === 2 ? 'issued' : 'waiting_topics', $result['status']);
        }
        $paper = TestPaper::sole();
        $this->assertSame($topics, $paper->batch->topics);
        $this->assertCount(15, $paper->questions);
        $this->assertTrue($paper->marking_ready);
        $this->assertTrue($paper->questions->every(fn ($q) => $q->provenance['kind'] === 'published_practice'));
        $service->reconcile($enrolment->id);
        $this->assertDatabaseCount('test_papers', 1);
    }

    public function test_topic_one_publication_and_student_biology_practice(): void
    {
        (require database_path('migrations/2026_12_16_000001_create_topic_practice.php'))->up();
        $grade = Grade::firstOrFail();
        $biology = Subject::create(['name' => 'Biology']);
        LessonAccess::create(['user_id' => $this->student->id, 'grade_id' => $grade->id, 'subject_id' => $biology->id, 'status' => 'accepted']);
        $lesson = Lesson::create(['grade_id' => $grade->id, 'subject_id' => $biology->id,
            'topic' => '1. Blood Circulatory System', 'title' => 'Heart & Blood', 'vimeo_url' => 'https://player.vimeo.com/video/1', 'is_active' => true]);
        $this->artisan('assessments:publish-practice --topic=1 --apply')->assertSuccessful();
        $this->assertDatabaseCount('practice_variations', 30);
        $pool = \App\Services\TopicPractice::pool($grade->id, $biology->id, $lesson->topic);
        $rows = $this->getJson('/api/admin/generation-report/'.$pool)->assertOk()->json('rows');
        $this->assertCount(30, array_unique(array_column(array_column(array_column($rows, 'snapshot'), 'content'), 'text')));
        Sanctum::actingAs($this->student);
        $url = '/api/test-papers/practice';
        $test = $this->postJson($url.'/'.$pool.'/start')->assertOk()->assertJsonCount(10, 'questions')->json();
        $byText = collect($rows)->keyBy('snapshot.content.text');
        $answers = array_map(fn ($question) => ['answer' => $byText[$question['text']]['snapshot']['answer'], 'working' => ''], $test['questions']);
        $submitted = $this->putJson($url.'/'.$test['id'], ['answers' => $answers, 'revision' => 0, 'submit' => true])->assertOk()->json();
        $this->assertSame(10, collect($submitted['results'])->where('correct', true)->count());
    }

    public function test_practice_backfill_publishes_pending_pools_in_topic_number_order(): void
    {
        $lessons = Lesson::orderBy('id')->get();
        $lessons[0]->update(['topic' => '10. Later']);
        $lessons[1]->update(['topic' => '2. Next']);
        $lessons[2]->update(['topic' => 'Topic 1']);
        $practice = \Mockery::mock(\App\Services\TopicPractice::class);
        $practice->shouldReceive('lessonCounts')->once()->andReturn([
            $lessons[0]->id => ['pool' => 'later', 'pending' => 1],
            $lessons[1]->id => ['pool' => 'next', 'pending' => 1],
            $lessons[2]->id => ['pool' => 'first', 'pending' => 1],
        ]);
        foreach (['first', 'next', 'later'] as $pool) {
            $practice->shouldReceive('publishPool')->once()->with($pool)->ordered()->andReturn(1);
        }
        $this->app->instance(\App\Services\TopicPractice::class, $practice);
        $this->artisan('assessments:publish-practice --apply')->expectsOutput('Published 3')->assertSuccessful();
    }

    public function test_private_variations_and_student_topic_practice_are_separate_from_assigned_tests(): void
    {
        // Existing keys approved before practice was installed still support manual review.
        $this->approve($this->draft());
        (require database_path('migrations/2026_12_16_000001_create_topic_practice.php'))->up();
        $pool = collect($this->getJson('/api/admin/generation-report')->json('rows'))->firstWhere('rule', 'fractions')['pools'][0];
        $review = '/api/admin/generation-report/'.$pool;
        $practice = '/api/test-papers/practice';
        $start = "$practice/$pool/start";
        $courseQuery = http_build_query(['grade_id' => $this->input['grade_id'], 'subject_id' => $this->input['subject_id']]);
        $lessonUrl = '/api/lessons?'.$courseQuery;
        $tiles = $this->getJson('/api/admin/generation-report/lessons')->assertOk()->json('lessons');
        $this->assertSame([['pool'=>$pool,'pending'=>30,'approved'=>0]], array_values($tiles));
        $drafts = $this->getJson($review)->assertOk()->assertJsonCount(30, 'rows')->json('rows');
        $this->postJson($start)->assertForbidden();
        Sanctum::actingAs($this->student);
        $this->getJson($review)->assertForbidden();
        $this->getJson('/api/admin/generation-report/lessons')->assertForbidden();
        $this->getJson("$practice/topics")->assertJsonCount(0, 'topics');
        $this->getJson($lessonUrl)->assertOk()->assertJsonPath('practice_links', []);
        $this->postJson($start)->assertForbidden();
        Sanctum::actingAs($this->tutor);
        $this->postJson($review, ['ids'=>[$drafts[0]['id']], 'decision'=>'rejected'])->assertOk();
        $this->postJson($review, ['ids'=>[$drafts[0]['id']], 'decision'=>'approved'])->assertConflict();
        $ids = collect($this->getJson($review)->json('rows'))->where('status','pending')->pluck('id')->all();
        $this->assertCount(30, array_unique($ids));
        $this->assertNotContains($drafts[0]['id'], $ids);
        $this->postJson($review, ['ids'=>array_slice($ids, 0, 5), 'decision'=>'approved'])->assertOk();
        Sanctum::actingAs($this->student);
        $this->getJson("$practice/topics")->assertOk()->assertJsonCount(1, 'topics')
            ->assertJsonPath('topics.0.size', 5)->assertJsonPath('topics.0.resume', false)
            ->assertJsonMissingPath('topics.0.items');
        $this->getJson($lessonUrl)->assertOk()->assertJsonPath('practice_links.0.id', $pool)
            ->assertJsonPath('practice_links.0.resume', false)->assertJsonPath('practice_links.0.completed', false)
            ->assertJsonMissingPath('practice_links.0.items');
        $this->getJson("$practice/topics?$courseQuery")->assertOk()->assertJsonPath('topics.0.id', $pool);
        $this->getJson("$practice/topics?pool=$pool")->assertOk()->assertJsonCount(1, 'topics')
            ->assertJsonPath('topics.0.id', $pool)->assertJsonMissingPath('topics.0.items');
        $this->getJson("$practice/topics?pool=".str_repeat('0', 64))->assertOk()->assertJsonCount(0, 'topics');
        $test = $this->postJson($start)->assertOk()->assertJsonCount(5, 'questions')->assertJsonMissingPath('questions.0.answer')->json();
        $this->assertSame($this->input['grade_id'], $test['grade_id']);
        $this->assertSame($this->input['subject_id'], $test['subject_id']);
        $url = "$practice/".$test['id'];
        Sanctum::actingAs($this->tutor);
        $this->postJson($review, ['ids'=>array_slice($ids, 5), 'decision'=>'approved'])->assertOk();
        Sanctum::actingAs($this->student);
        $this->getJson("$practice/topics")->assertJsonPath('topics.0.size', 5)->assertJsonPath('topics.0.resume', true);
        $this->getJson($lessonUrl)->assertOk()->assertJsonPath('practice_links.0.resume', true);
        $this->postJson($start)->assertJsonPath('id',$test['id']);
        $body = ['answers'=>$test['answers'], 'revision'=>0, 'submit'=>true];
        $this->putJson($url,$body)->assertUnprocessable();
        $body['submit'] = false;
        $body['answers'][0]['answer'] = '0';
        $ink = ['v' => 3, 'pages' => [['strokes' => [[[0.1, 0.2], [0.3, 0.4]]],
            'blocks' => [['x' => 0.1, 'y' => 0.3, 'value' => '']]]]];
        $body['answers'][0]['working_ink'] = ['v' => 1, 'strokes' => [[[1.1, 0.2]]]];
        $this->putJson($url,$body)->assertUnprocessable();
        $body['answers'][0]['working_ink'] = $ink;
        $this->putJson($url,$body)->assertOk()->assertJsonPath('revision',1)->assertJsonPath('answers.0.working_ink', $ink);
        $this->putJson($url,$body)->assertConflict();
        $this->postJson($start)->assertJsonPath('answers.0.answer','0')->assertJsonPath('answers.0.working_ink', $ink);
        Sanctum::actingAs(User::factory()->create(['role'=>'student']));
        $this->putJson($url,$body)->assertNotFound();
        $this->getJson("$practice/topics?pool=$pool")->assertOk()->assertJsonCount(0, 'topics');
        $this->getJson($lessonUrl)->assertOk()->assertJsonPath('practice_links', []);
        $this->postJson($start)->assertForbidden();
        Sanctum::actingAs($this->student);
        $body['revision'] = 1;
        $body['submit'] = true;
        unset($body['answers'][0]['working_ink']);
        foreach ($test['questions'] as $i => $q) {
            if ($i) $body['answers'][$i]['answer'] = app(ExactMathAnswerService::class)->suggest($q)['answer']['final_answer'];
        }
        $this->putJson($url,$body)->assertOk()->assertJsonPath('results.0.correct',false)
            ->assertJsonPath('results.1.correct',true)->assertJsonMissingPath('results.1.working')
            ->assertJsonPath('answers.0.working_ink', $ink);
        $this->getJson('/api/test-papers?include_practice=1&view=all')->assertOk()
            ->assertJsonPath('summary.submitted',1)->assertJsonPath('summary.practice_submitted',1)
            ->assertJsonPath('summary.current',0)->assertJsonPath('summary.past',1)
            ->assertJsonPath('data.0.id',$test['id'])->assertJsonPath('data.0.kind','practice')
            ->assertJsonPath('data.0.purpose','topic_practice')->assertJsonPath('data.0.attempt.score',4)
            ->assertJsonPath('data.0.attempt.total_marks',5)->assertJsonPath('data.0.subject','Mathematics');
        $this->getJson('/api/test-papers?include_practice=1&view=current')->assertOk()->assertJsonCount(0,'data')->assertJsonPath('summary.past',1);
        $this->getJson('/api/test-papers?include_practice=1&view=past&subject=Physics')->assertOk()->assertJsonCount(0,'data');
        $this->getJson('/api/test-papers')->assertOk()->assertJsonCount(0,'data');
        $this->getJson($url)->assertOk()->assertJsonPath('id',$test['id'])->assertJsonPath('results.0.correct',false)
            ->assertJsonPath('answers.0.working_ink',$ink)->assertJsonPath('pool',$pool)->assertJsonMissingPath('questions.0.answer');
        Sanctum::actingAs(User::factory()->create(['role'=>'student']));
        $this->getJson($url)->assertNotFound();
        $this->getJson('/api/test-papers?include_practice=1&view=all')->assertOk()->assertJsonCount(0,'data');
        Sanctum::actingAs($this->student);
        $seen = $test['questions'];
        $this->getJson("$practice/topics")->assertJsonPath('topics.0.size', 10)->assertJsonPath('topics.0.resume', false)
            ->assertJsonPath('topics.0.completed', true);
        $this->getJson($lessonUrl)->assertOk()->assertJsonPath('practice_links.0.resume', false)
            ->assertJsonPath('practice_links.0.completed', true);
        foreach ([10, 10, 5] as $unseen) {
            $next = $this->postJson($start)->assertOk()->assertJsonCount(10, 'questions')->assertJsonCount(10, 'answers')->json();
            $this->assertNotSame($test['id'], $next['id']);
            $this->getJson($lessonUrl)->assertOk()->assertJsonPath('practice_links.0.resume', true)
                ->assertJsonPath('practice_links.0.completed', true);
            $this->postJson($start)->assertJsonPath('id', $next['id']);
            foreach (array_slice($next['questions'], 0, $unseen) as $question) {
                $this->assertNotContains($question, $seen);
                $seen[] = $question;
            }
            $this->putJson("$practice/".$next['id'], ['revision'=>0, 'submit'=>true,
                'answers'=>array_fill(0, 5, ['answer'=>'0','working'=>''])])->assertUnprocessable();
            $this->putJson("$practice/".$next['id'], ['revision'=>0, 'submit'=>true,
                'answers'=>array_fill(0, 10, ['answer'=>'0','working'=>''])])->assertOk()->assertJsonCount(10, 'results');
        }
        $secondRound = array_slice($next['questions'], 5);
        foreach ([10, 10, 5] as $unseen) {
            $next = $this->postJson($start)->assertOk()->assertJsonCount(10, 'questions')->assertJsonPath('results', null)->json();
            foreach (array_slice($next['questions'], 0, $unseen) as $question) {
                $this->assertNotContains($question, $secondRound);
                $secondRound[] = $question;
            }
            $this->putJson("$practice/".$next['id'], ['revision'=>0, 'submit'=>true,
                'answers'=>array_fill(0, 10, ['answer'=>'0','working'=>''])])->assertOk();
        }
        $this->assertCount(30, $secondRound);
        $this->getJson($url)->assertOk()->assertJsonPath('results.0.correct', false);
        $partial = $this->postJson($start)->assertOk()->json();
        $partialAnswers = $partial['answers'];
        $partialAnswers[0]['answer'] = app(ExactMathAnswerService::class)->suggest($partial['questions'][0])['answer']['final_answer'];
        $submission = ['revision'=>0, 'submit'=>true, 'answers'=>$partialAnswers];
        $this->putJson("$practice/".$partial['id'], $submission)->assertUnprocessable();
        $this->putJson("$practice/".$partial['id'], $submission + ['confirm_incomplete'=>true])
            ->assertOk()->assertJsonPath('results.0.correct', true)->assertJsonPath('results.1.correct', false)
            ->assertJsonPath('results.9.correct', false)->assertJsonCount(10, 'results');
        $this->assertSame(15, QuestionReview::count());
        $this->assertSame(0, TestPaper::count());
        Sanctum::actingAs($this->tutor);
        $tiles = $this->getJson('/api/admin/generation-report/lessons')->assertOk()->json('lessons');
        $this->assertSame([['pool'=>$pool,'pending'=>0,'approved'=>30]], array_values($tiles));
        foreach ([$this->tutor, User::factory()->create(['role'=>'admin'])] as $staff) {
            Sanctum::actingAs($staff);
            $this->getJson("$practice/topics")->assertOk()->assertJsonPath('topics.0.size', 10);
            $staffTest = $this->postJson($start)->assertOk()->assertJsonCount(10, 'questions')->json();
            $this->putJson($url, $body)->assertNotFound();
            $this->putJson("$practice/".$staffTest['id'], ['revision'=>0, 'submit'=>true,
                'answers'=>array_fill(0, 10, ['answer'=>'0','working'=>''])])->assertOk()->assertJsonCount(10, 'results');
        }
        Sanctum::actingAs($this->student);
        QuestionAnswerKey::query()->update(['status'=>'revoked']);
        $this->getJson("$practice/topics")->assertJsonCount(0,'topics');
        $this->getJson($lessonUrl)->assertOk()->assertJsonPath('practice_links', []);
    }

    public function test_completed_topic_tests_share_student_history_pagination_without_creating_issued_papers(): void
    {
        (require database_path('migrations/2026_12_16_000001_create_topic_practice.php'))->up();
        $lesson=Lesson::where('topic','A')->sole();
        $pool=\App\Services\TopicPractice::pool($lesson->grade_id,$lesson->subject_id,$lesson->topic);
        $questions=[hash('sha256','practice-question')=>['content'=>['text'=>'Calculate 1 + 1.'],'answer'=>'2','working'=>['1 + 1 = 2'],'form'=>'equivalent_numeric','lesson'=>$lesson->id,'topic'=>'Original topic','rule'=>'arithmetic']];
        $id=(string)Str::uuid();
        $row=['id'=>$id,'student_id'=>$this->student->id,'pool'=>$pool,'questions'=>json_encode($questions),'answers'=>json_encode([['answer'=>'2','working'=>'']]),'results'=>json_encode([['correct'=>true]]),'created_at'=>now()->subHour(),'updated_at'=>now()->subMinute()];
        DB::table('topic_practice_tests')->insert($row);
        DB::table('topic_practice_tests')->insert(array_replace($row,['id'=>(string)Str::uuid(),'results'=>null]));
        DB::table('topic_practice_tests')->insert(array_replace($row,['id'=>(string)Str::uuid(),'student_id'=>User::factory()->create(['role'=>'student'])->id]));
        Sanctum::actingAs($this->tutor);
        $paperId=$this->postJson('/api/admin/test-papers',$this->input)->assertOk()->json('id');
        Sanctum::actingAs($this->student);
        $path='/api/test-papers?include_practice=1&view=all&per_page=1';
        $this->getJson($path)->assertOk()->assertJsonPath('total',2)->assertJsonPath('last_page',2)
            ->assertJsonPath('data.0.id',$paperId)->assertJsonPath('summary.submitted',1)->assertJsonPath('summary.current',1)->assertJsonPath('summary.past',1);
        $this->getJson($path.'&page=2')->assertOk()->assertJsonPath('data.0.id',$id)->assertJsonPath('data.0.topics.0','Original topic')->assertJsonPath('data.0.attempt.score',1);
        $this->getJson('/api/test-papers?include_practice=1&pending_only=1')->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',$paperId);
        $this->assertSame(1,TestPaper::count());
    }

    public function test_generation_report_rechecks_approved_keys_without_saving_samples(): void
    {
        $url = '/api/admin/generation-report';
        $this->getJson($url)->assertOk()->assertJsonCount(15, 'rows')->assertJsonPath('rows.0.status', 'waiting');
        $this->approve($this->draft());
        $rows = $this->getJson($url)->assertOk()->json('rows');
        $fraction = collect($rows)->firstWhere('rule', 'fractions');
        $this->assertSame('ready', $fraction['status']);
        $this->assertCount(3, $fraction['samples']);
        $this->assertSame('5/8', $fraction['samples'][0]['answer']);
        $this->assertSame(15, QuestionReview::count());
        $this->assertSame(1, QuestionAnswerKey::count());
        $this->assertSame(0, TestPaper::count());
        Sanctum::actingAs($this->student);
        $this->getJson($url)->assertForbidden();
    }

    public function test_generation_report_distinguishes_missing_rules_and_conflicting_keys(): void
    {
        $report = app(\App\Services\GenerationReport::class);
        $hcf = ['instructions' => 'Find the HCF of the following', 'text' => '8 and 12'];
        $this->assertSame('review', $report->inspect($hcf, ['final_answer' => '6'])['status']);
        $this->assertSame('8', $report->inspect($hcf, ['final_answer' => '4'])['samples'][0]['answer']);
        $lcm = ['instructions' => 'Find the LCM of the following', 'text' => '8 and 12'];
        $this->assertSame('48', $report->inspect($lcm, ['final_answer' => '24'])['samples'][0]['answer']);
        $this->assertSame('missing', $report->inspect(['text' => 'Solve x + 2 = 5'], ['final_answer' => '3'])['status']);
        $this->assertSame('waiting', $report->inspect($hcf, null)['status']);
    }

    public function test_generation_is_a_reusable_unapproved_one_mark_draft(): void
    {
        $url = '/api/admin/question-answer-keys/questions/'.$this->question.'/generate';
        $key = $this->postJson($url)->assertOk()->assertJsonPath('key.status', 'draft')->assertJsonPath('key.answer.final_answer', '5/4')
            ->assertJsonPath('key.answer.marks', '1.00')->json('key');
        $this->postJson($url)->assertOk()->assertJsonPath('reused', true)->assertJsonPath('key.id', $key['id']);
        $this->assertSame(1, QuestionAnswerKey::count());
        $legacy = $this->answer();
        $legacy['marks'] = null;
        $withoutMarks = $this->draft($legacy);
        $this->postJson('/api/admin/question-answer-keys/'.$withoutMarks['id'].'/approve', ['question_content_hash' => $key['question_content_hash']])->assertUnprocessable();
        $this->approve($key);
        $this->postJson($url)->assertOk()->assertJsonPath('reused', true)->assertJsonPath('key.id', $key['id']);
    }

    public function test_manual_draft_idempotency_and_revisions_preserve_previous_versions(): void
    {
        $request = (string) Str::uuid(); $key = $this->draft(null, $request);
        $this->assertSame($key['id'], $this->draft(null, $request)['id']);
        $changed = $this->answer(); $changed['marks'] = '3.00';
        $service = app(QuestionAnswerKeyService::class); $hash = $key['question_content_hash'];
        $this->postJson('/api/admin/question-answer-keys/questions/'.$this->question,
            ['answer' => $changed, 'request_key' => $request, 'question_content_hash' => $hash])->assertConflict();
        $new = $this->draft($changed); $this->assertSame(2, $new['version']);
        $this->assertSame('2.00', QuestionAnswerKey::findOrFail($key['id'])->answer['marks']);
        $this->assertSame([], $service->approvedFor([$this->question => $service->currentQuestion($this->question)]));
    }

    public function test_algebraic_lcm_generation_supplies_one_mark_and_a_tutor_rubric(): void
    {
        $disk = Storage::disk('local');
        $bank = json_decode($disk->get('structured/bank.json'), true);
        $content = &$bank['questions'][$this->question];
        unset($content['math']);
        $content['instructions'] = 'Find the LCM of the following';
        $content['text'] = '4pq and 6p';
        $disk->put('structured/bank.json', json_encode($bank));

        $url = '/api/admin/question-answer-keys/questions/'.$this->question.'/generate';
        $key = $this->postJson($url)->assertOk()->assertJsonPath('key.status', 'draft')
            ->assertJsonPath('key.answer.final_answer', '12pq')->assertJsonPath('key.answer.marks', '1.00')
            ->assertJsonPath('key.answer.marking_method', 'tutor_review')->assertJsonPath('key.answer.rubric.0.marks', '1.00')->json('key');
        $this->postJson($url)->assertOk()->assertJsonPath('key.id', $key['id']);
        $this->assertNull(QuestionAnswerKey::sole()->approved_at);
        $this->approve($key);
    }

    private function setUpAiQuestion(): array
    {
        $disk = Storage::disk('local');
        $bank = json_decode($disk->get('structured/bank.json'), true);
        $question = &$bank['questions'][$this->question];
        unset($question['math']);
        $question['instructions'] = 'Explain one likely effect on buyers.';
        $question['text'] = 'The price of bus fares increases.';
        $disk->put('structured/bank.json', json_encode($bank));

        $service = app(QuestionAnswerKeyService::class);
        $hash = $service->contentHash($service->currentQuestion($this->question)['content']);
        return ['/api/admin/question-answer-keys/questions/'.$this->question.'/generate', [
            'try_ai' => true, 'question_content_hash' => $hash,
        ]];
    }

    public function test_ai_is_explicit_question_only_and_reuses_a_draft_requiring_tutor_approval(): void
    {
        [$url, $payload] = $this->setUpAiQuestion();
        Http::preventStrayRequests();
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('ai_eligible', true)->assertJsonPath('ai_available', false);
        Http::assertNothingSent();

        config(['answer_ai.enabled' => true, 'answer_ai.account_id' => str_repeat('a', 32), 'answer_ai.token' => 'test-token']);
        Http::fake(['https://api.cloudflare.com/*' => Http::response(['success' => true, 'result' => ['choices' => [['message' => [
            'content' => json_encode(['can_answer' => true, 'final_answer' => 'Some passengers may make fewer trips by bus.',
                'working' => ['A higher fare increases the cost of each trip.'], 'marking_guidance' => 'Links the higher price to a fall in trips.']),
        ]]]]])]);
        $this->postJson($url)->assertOk()->assertJsonPath('ai_available', true);
        $this->postJson($url, ['try_ai' => true])->assertUnprocessable();
        $this->postJson($url, ['try_ai' => true, 'question_content_hash' => str_repeat('c', 64)])->assertConflict();
        QuestionReview::whereKey($this->question)->update(['status' => 'pending']);
        $this->postJson($url, $payload)->assertConflict();
        QuestionReview::whereKey($this->question)->update(['status' => 'approved']);
        Http::assertNothingSent();

        $key = $this->postJson($url, $payload)->assertOk()->assertJsonPath('key.status', 'draft')
            ->assertJsonPath('key.generator', WorkersAiAnswerService::VERSION)
            ->assertJsonPath('key.answer.marks', '1.00')->assertJsonPath('key.answer.marking_method', 'tutor_review')->json('key');
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('reused', true)->assertJsonPath('key.id', $key['id']);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => data_get($request->data(), 'messages.1.content')
            === json_encode(['instructions' => 'Explain one likely effect on buyers.', 'text' => 'The price of bus fares increases.'])
            && data_get($request->data(), 'chat_template_kwargs.enable_thinking') === false);
        $this->assertNull(QuestionAnswerKey::sole()->approved_at);
        $this->approve($key);
    }

    public function test_ai_declines_incomplete_questions_and_handles_bad_responses_and_quota(): void
    {
        [$url, $payload] = $this->setUpAiQuestion();
        $account = str_repeat('b', 32);
        config(['answer_ai.enabled' => true, 'answer_ai.account_id' => $account, 'answer_ai.token' => 'test-token']);
        Http::fake(['https://api.cloudflare.com/*' => Http::sequence()
            ->push(['success' => true, 'result' => ['response' => ['can_answer' => false]]])
            ->push(['success' => true, 'result' => ['response' => ['can_answer' => true, 'final_answer' => 'Incomplete']]])
            ->push(['errors' => [['code' => 3040]]], 429)
            ->push(['errors' => [['code' => 3036]]], 429)]);
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('needs_tutor', true);
        $this->postJson($url, $payload)->assertStatus(502);
        $this->postJson($url, $payload)->assertStatus(503);
        $this->postJson($url, $payload)->assertStatus(429);
        $budget = 'answer-ai-pilot:'.$account;
        \Illuminate\Support\Facades\Cache::forget($budget.':provider-paused');
        for ($i = 0; $i < 45; $i++) RateLimiter::hit($budget, 86400);
        $this->assertTrue(app(WorkersAiAnswerService::class)->quotaAvailable());
        RateLimiter::hit($budget, 86400);
        $this->assertFalse(app(WorkersAiAnswerService::class)->quotaAvailable());
        $this->postJson($url, $payload)->assertStatus(429);
        Http::assertSentCount(4);
        $this->assertSame(0, QuestionAnswerKey::count());
    }

    public function test_automatic_drafts_continue_after_the_provider_resets_its_daily_quota(): void
    {
        $this->setUpAiQuestion();
        $disk = Storage::disk('local');
        $bank = json_decode($disk->get('structured/bank.json'), true);
        $otherIds = array_values(array_diff(array_keys($bank['questions']), [$this->question]));
        [$numeric, $remote, $pending] = $otherIds;
        foreach ([$remote, $pending] as $id) {
            unset($bank['questions'][$id]['math']);
            $bank['questions'][$id]['instructions'] = 'Explain one effect of a higher fare.';
            $bank['questions'][$id]['text'] = 'Bus fares have increased.';
        }
        $disk->put('structured/bank.json', json_encode($bank));
        QuestionReview::query()->update(['status' => 'pending', 'reviewer_id' => $this->tutor->id]);
        QuestionReview::whereIn('id', [$this->question, $numeric, $remote])->update(['status' => 'approved']);

        $this->travelTo(Carbon::parse('2026-03-01 23:55:00', 'UTC'));
        config(['answer_ai.automatic' => true, 'answer_ai.enabled' => true,
            'answer_ai.account_id' => str_repeat('c', 32), 'answer_ai.token' => 'test-token']);
        $modelResult = ['success' => true, 'result' => ['response' => [
            'can_answer' => true, 'final_answer' => 'Some passengers may take fewer trips.',
            'working' => ['A higher fare makes each trip more expensive.'], 'marking_guidance' => 'Relates higher fares to fewer trips.',
        ]]];
        Http::fake(['https://api.cloudflare.com/*' => Http::sequence()
            ->push(['errors' => [['code' => 3036]]], 429)->push($modelResult)->push($modelResult)]);

        $command = 'assessments:generate-answer-drafts';
        $this->artisan($command, ['--dry-run' => true])->expectsOutput('Local candidates: 1. AI candidates: 2.')->assertSuccessful();
        Http::assertNothingSent();
        $this->assertSame(0, QuestionAnswerKey::count());

        $this->artisan($command)->assertSuccessful();
        $this->assertSame($numeric, QuestionAnswerKey::sole()->question_id);
        Http::assertSentCount(1);
        $this->artisan($command)->assertSuccessful();
        Http::assertSentCount(1);

        $this->travelTo(Carbon::parse('2026-03-02 00:05:00', 'UTC'));
        $this->artisan($command)->assertSuccessful();
        $this->assertEqualsCanonicalizing([$this->question, $numeric, $remote], QuestionAnswerKey::pluck('question_id')->all());
        $this->assertSame(3, QuestionAnswerKey::where('status', 'draft')->whereNull('approved_at')->count());
        $this->artisan($command)->assertSuccessful();
        Http::assertSentCount(3);
        $this->travelBack();
    }

    public function test_automatic_drafting_accepts_system_approved_questions(): void
    {
        config(['answer_ai.automatic' => true]);
        QuestionReview::query()->update(['status' => 'pending', 'reviewer_id' => null]);
        QuestionReview::whereKey($this->question)->update([
            'status' => 'approved',
            'review_note' => QuestionReviewService::AUTO_NOTE,
        ]);

        $this->artisan('assessments:generate-answer-drafts', ['--dry-run' => true])
            ->expectsOutput('Local candidates: 1. AI candidates: 0.')->assertSuccessful();
        $this->assertSame(0, QuestionAnswerKey::count());

        $this->artisan('assessments:generate-answer-drafts')->assertSuccessful();
        $this->artisan('assessments:generate-answer-drafts')->assertSuccessful();
        $key = QuestionAnswerKey::sole();
        $this->assertSame($this->question, $key->question_id);
        $this->assertSame('draft', $key->status);
        $this->assertSame($this->tutor->id, $key->created_by);
        $this->assertNull($key->approved_by);
    }

    public function test_automatic_drafting_prioritizes_the_lowest_current_topic_number(): void
    {
        config(['answer_ai.automatic' => true]);
        foreach (['A' => '10. Later', 'B' => '2. Next', 'C' => 'Topic 1'] as $old => $topic) {
            // Keep the source binding intact while simulating existing correctly processed topics.
            Lesson::where('topic', $old)->update(['topic' => $topic]);
            LessonQuestionSource::where('topic', $old)->update(['topic' => $topic]);
        }
        QuestionReview::query()->update(['status' => 'pending', 'reviewer_id' => $this->tutor->id]);
        $first = hash('sha256', 'C:0');
        $next = hash('sha256', 'B:0');
        QuestionReview::whereIn('id', [$this->question, $first, $next])->update(['status' => 'approved']);
        $this->artisan('assessments:generate-answer-drafts', ['--limit' => 1])->assertSuccessful();
        $this->assertSame($first, QuestionAnswerKey::sole()->question_id);
        $this->artisan('assessments:generate-answer-drafts', ['--limit' => 1])->assertSuccessful();
        $this->assertEqualsCanonicalizing([$first, $next], QuestionAnswerKey::pluck('question_id')->all());
    }

    public function test_answer_review_only_lists_questions_without_a_current_approved_key(): void
    {
        $url = '/api/admin/question-reviews?status=approved&review_scope=all';
        $queue = $url.'&answer_review=1';
        $draft = $this->draft();
        $this->getJson($queue)->assertOk()->assertJsonPath('total', 15)->assertJsonFragment(['id' => $this->question]);

        $this->approve($draft);
        $this->draft();
        $this->getJson($queue)->assertOk()->assertJsonPath('total', 14)->assertJsonMissing(['id' => $this->question]);
        $this->getJson($url)->assertOk()->assertJsonPath('total', 15)->assertJsonFragment(['id' => $this->question]);

        $this->postJson('/api/admin/question-answer-keys/'.$draft['id'].'/revoke', ['reason' => 'Needs review'])->assertOk();
        $this->getJson($queue)->assertOk()->assertJsonPath('total', 15)->assertJsonFragment(['id' => $this->question]);
    }

    public function test_answer_review_filters_omit_empty_and_fully_answered_lessons(): void
    {
        $emptyGrade = Grade::create(['name' => 'Grade without questions']);
        $emptySubject = Subject::create(['name' => 'Subject without questions']);
        Lesson::create(['grade_id' => $emptyGrade->id, 'subject_id' => $emptySubject->id, 'topic' => 'Empty topic',
            'title' => 'Empty lesson', 'vimeo_url' => 'https://player.vimeo.com/video/1', 'is_active' => true]);
        $completed = Lesson::where('title', 'Lesson A')->sole();
        $ids = LessonQuestionSource::where('lesson_id', $completed->id)->sole()->question_ids;
        foreach ($ids as $id) {
            $draft = $this->postJson('/api/admin/question-answer-keys/questions/'.$id.'/generate')->assertOk()->json('key');
            $this->approve($draft);
        }

        $url = '/api/admin/question-reviews?status=approved&review_scope=all';
        $queue = $this->getJson($url.'&answer_review=1')->assertOk()->assertJsonPath('total', 10);
        $this->assertSame(['Grade 8'], array_column($queue->json('grades'), 'name'));
        $this->assertSame(['Mathematics'], array_column($queue->json('subjects'), 'name'));
        $this->assertSame(['Lesson B', 'Lesson C'], array_column($queue->json('lessons'), 'title'));
        $this->assertSame(['B', 'C'], array_column($queue->json('selection.topics'), 'topic'));
        $this->assertSame([5, 5], array_column($queue->json('selection.topics'), 'approved'));
        $this->getJson($url)->assertOk()->assertJsonFragment(['title' => 'Lesson A']);
    }

    public function test_approval_is_separate_idempotent_and_requires_the_same_current_question(): void
    {
        $key = $this->draft(); $this->approve($key); $this->approve($key);
        $this->assertSame($this->tutor->id, QuestionAnswerKey::findOrFail($key['id'])->approved_by);
        Storage::disk('local')->put('lesson-pdfs/A.pdf', 'changed');
        $this->postJson('/api/admin/question-answer-keys/'.$key['id'].'/approve', ['question_content_hash' => $key['question_content_hash']])->assertConflict();
    }

    public function test_editor_loads_the_current_draft_and_approved_key_independently_of_history_page(): void
    {
        $olderDraft = $this->draft();
        $published = $this->draft();
        $this->approve($published);
        $draft = $this->draft();
        $url = '/api/admin/question-answer-keys/questions/'.$this->question;

        $this->getJson($url.'?page=2')->assertOk()->assertJsonPath('versions', [])
            ->assertJsonPath('approved_key.id', $published['id'])->assertJsonPath('editable_draft.id', $draft['id']);

        foreach ([$draft, $published] as $key) {
            $this->postJson('/api/admin/question-answer-keys/'.$key['id'].'/revoke', ['reason' => 'Needs review'])->assertOk();
        }
        $this->getJson($url)->assertOk()->assertJsonPath('approved_key', null)->assertJsonPath('editable_draft', null)
            ->assertJsonPath('versions.2.id', $olderDraft['id']);
    }

    public function test_wrong_numerical_answers_alternatives_and_rubric_totals_are_rejected(): void
    {
        $hash = app(QuestionAnswerKeyService::class)->contentHash(app(QuestionAnswerKeyService::class)->currentQuestion($this->question)['content']);
        $wrong = $this->answer(); $wrong['final_answer'] = '6/4';
        $variants = $this->answer(); $variants['accepted_answers'] = ['1.5'];
        $rubric = $this->answer(); $rubric['rubric'] = [['description' => 'Final answer', 'marks' => 3]];
        $form = $this->answer(); $form['answer_form'] = 'lowest_terms_fraction';
        foreach ([$wrong, $variants, $rubric, $form] as $answer) $this->postJson('/api/admin/question-answer-keys/questions/'.$this->question,
            ['answer' => $answer, 'request_key' => (string) Str::uuid(), 'question_content_hash' => $hash])->assertUnprocessable();
        $this->assertSame(0, QuestionAnswerKey::count());
    }

    public function test_revoking_latest_published_key_does_not_silently_fall_back_to_an_older_key(): void
    {
        $old = $this->draft(); $this->approve($old);
        $new = $this->draft(); $this->approve($new);
        $this->postJson('/api/admin/question-answer-keys/'.$new['id'].'/revoke', ['reason' => 'Needs review'])->assertOk()->assertJsonPath('status', 'revoked');
        $service = app(QuestionAnswerKeyService::class);
        $this->assertSame([], $service->approvedFor([$this->question => $service->currentQuestion($this->question)]));
        $this->postJson('/api/admin/question-answer-keys/'.$new['id'].'/approve', ['question_content_hash' => $new['question_content_hash']])->assertConflict();
    }

    public function test_discarding_an_unapproved_draft_keeps_the_published_key(): void
    {
        $old = $this->draft(); $this->approve($old); $draft = $this->draft();
        $this->postJson('/api/admin/question-answer-keys/'.$draft['id'].'/revoke', ['reason' => 'Discard this draft'])->assertOk();
        $service = app(QuestionAnswerKeyService::class);
        $keys = $service->approvedFor([$this->question => $service->currentQuestion($this->question)]);
        $this->assertSame($old['id'], $keys[$this->question]->id);
    }

    public function test_students_cannot_read_create_approve_or_revoke_any_answer_key(): void
    {
        $key = $this->draft(); Sanctum::actingAs($this->student);
        foreach (['/api/admin/question-answer-keys', '/api/admin/question-answer-keys/questions/'.$this->question] as $url) $this->getJson($url)->assertForbidden();
        $this->postJson('/api/admin/question-answer-keys/questions/'.$this->question.'/generate')->assertForbidden();
        $this->postJson('/api/admin/question-answer-keys/questions/'.$this->question, [])->assertForbidden();
        foreach (['approve', 'revoke'] as $action) $this->postJson('/api/admin/question-answer-keys/'.$key['id'].'/'.$action, [])->assertForbidden();
    }

    public function test_pending_questions_stale_hashes_and_unsupported_content_are_not_generated_as_answers(): void
    {
        $this->postJson('/api/admin/question-answer-keys/questions/'.$this->question,
            ['answer' => $this->answer(), 'request_key' => (string) Str::uuid(), 'question_content_hash' => str_repeat('f', 64)])->assertConflict();
        QuestionReview::whereKey($this->question)->update(['status' => 'pending']);
        $this->postJson('/api/admin/question-answer-keys/questions/'.$this->question.'/generate')->assertConflict();
        QuestionReview::whereKey($this->question)->update(['status' => 'approved']);
        $bank = json_decode(Storage::disk('local')->get('structured/bank.json'), true);
        $bank['questions'][$this->question]['instructions'] = 'Leave your answer in index form';
        Storage::disk('local')->put('structured/bank.json', json_encode($bank));
        $this->postJson('/api/admin/question-answer-keys/questions/'.$this->question.'/generate')->assertOk()->assertJsonPath('needs_tutor', true);
        $this->assertSame(0, QuestionAnswerKey::count());
    }

    public function test_readiness_counts_only_approved_keys_and_changed_content_invalidates_them(): void
    {
        $key = $this->draft();
        $this->assertSame(0, app(TestPaperReadinessService::class)->snapshot()['report']['approved_answer_keys']);
        $this->approve($key);
        $this->assertSame(1, app(TestPaperReadinessService::class)->snapshot()['report']['approved_answer_keys']);
        $bank = json_decode(Storage::disk('local')->get('structured/bank.json'), true);
        $bank['questions'][$this->question]['instructions'] = 'Simplify:';
        Storage::disk('local')->put('structured/bank.json', json_encode($bank));
        $this->assertSame(0, app(TestPaperReadinessService::class)->snapshot()['report']['approved_answer_keys']);
    }

    public function test_approved_keys_are_reused_across_students_and_frozen_into_new_papers_only(): void
    {
        $old = $this->postJson('/api/admin/test-papers', $this->input)->assertOk()->assertJsonPath('marking_ready', false)->json('id');
        $service = app(QuestionAnswerKeyService::class);
        foreach (app(TestPaperReadinessService::class)->snapshot()['approved'] as $q) {
            $answer = app(ExactMathAnswerService::class)->suggest($q['content'])['answer']; $answer['marks'] = '2.00';
            $key = $service->draft($this->tutor, $q['id'], (string) Str::uuid(), $service->contentHash($q['content']), $answer);
            $service->approve($this->tutor, $key->id, $key->question_content_hash);
        }
        $input = $this->input; $input['batch_key'] = (string) Str::uuid();
        $paper = $this->postJson('/api/admin/test-papers', $input)->assertOk()->assertJsonPath('marking_ready', true)->json('id');
        $this->assertSame('30.00', TestPaper::findOrFail($paper)->attempt->total_marks);
        $this->assertFalse(TestPaper::findOrFail($old)->marking_ready);
        $this->assertNull(TestPaper::findOrFail($old)->questions->first()->marking_snapshot);
        $other = User::factory()->create(['role' => 'student']);
        LessonAccess::create(['user_id' => $other->id, 'grade_id' => $input['grade_id'], 'subject_id' => $input['subject_id'], 'status' => 'accepted']);
        $input['student_id'] = $other->id;
        $this->postJson('/api/admin/test-papers', $input)->assertOk()->assertJsonPath('marking_ready', true);
        $this->assertSame(15, QuestionAnswerKey::count());
        $snapshot = TestPaper::findOrFail($paper)->questions->where('source_question_id', $this->question)->first()->marking_snapshot;
        $newAnswer = $this->answer(); $newAnswer['marks'] = '3.00'; $new = $this->draft($newAnswer); $this->approve($new);
        $this->assertSame($snapshot, TestPaper::findOrFail($paper)->questions->where('source_question_id', $this->question)->first()->marking_snapshot);
        Sanctum::actingAs($this->student);
        $response = $this->getJson('/api/test-papers/'.$paper)->assertOk();
        $this->assertStringNotContainsString('final_answer', $response->getContent());
        $this->assertStringNotContainsString('marking_snapshot', $response->getContent());
    }

    public function test_answer_content_is_immutable_and_private_headers_are_present(): void
    {
        $key = $this->draft();
        $response = $this->getJson('/api/admin/question-answer-keys')->assertOk()->assertJsonPath('total', 15);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->expectException(\LogicException::class);
        QuestionAnswerKey::findOrFail($key['id'])->update(['answer' => $this->answer() + ['changed' => true]]);
    }
}
