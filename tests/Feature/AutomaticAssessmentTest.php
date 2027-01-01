<?php

namespace Tests\Feature;

use App\Models\{AutomaticAssessmentBatch, Grade, Lesson, LessonAccess, LessonProgress, LessonQuestionSource, QuestionReview, StudentAssessmentEnrolment, StudentTopicCompletion, Subject, TestPaper, User};
use App\Services\{AutomaticAssessmentService, LessonProgressService, QuestionAnswerKeyService};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesIsolatedLearningDatabase;
use Tests\TestCase;

class AutomaticAssessmentTest extends TestCase
{
    use UsesIsolatedLearningDatabase;
    private User $student;
    private User $tutor;
    private array $lessons = [];
    private int $grade;
    private int $subject;

    protected function setUp(): void
    {
        parent::setUp(); $this->prepareLearningDatabase(true);
        foreach (['2026_10_19_000001_create_lesson_question_sources_table.php', '2026_10_19_000002_create_question_reviews_table.php',
            '2026_11_01_000001_create_question_corrections_table.php', '2026_11_12_000001_create_saved_test_papers.php',
            '2026_11_12_000002_create_question_answer_keys.php', '2026_11_12_000003_create_automatic_assessment_tracking.php',
            '2026_11_12_000004_create_test_paper_responses.php',
            '2026_12_12_000001_add_marking_results_to_test_paper_attempts.php'] as $file) (require database_path('migrations/'.$file))->up();
        Storage::fake('local');
        $this->student = User::factory()->create(['role' => 'student']); $this->tutor = User::factory()->create(['role' => 'tutor']);
        $this->grade = Grade::create(['name' => 'Grade 8'])->id; $this->subject = Subject::create(['name' => 'Mathematics'])->id;
        $this->student->studentProfile()->create(['grade_id' => $this->grade]);
        LessonAccess::create(['user_id' => $this->student->id, 'grade_id' => $this->grade, 'subject_id' => $this->subject, 'status' => 'accepted']);
        $bank = [];
        foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $index => $topic) {
            $lesson = Lesson::create(['grade_id' => $this->grade, 'subject_id' => $this->subject, 'topic' => $topic,
                'title' => "Lesson $topic", 'vimeo_url' => 'https://player.vimeo.com/video/'.(100 + $index), 'is_active' => true]);
            $this->lessons[$topic] = $lesson;
            $path = "lesson-pdfs/$topic.pdf"; Storage::disk('local')->put($path, "%PDF-1.4 $topic"); $lesson->update(['question_pdf_path' => $path]);
            $source = LessonQuestionSource::where('lesson_id', $lesson->id)->sole(); $ids = [];
            for ($i = 0; $i < 5; $i++) {
                $id = hash('sha256', "$topic:$i"); $ids[] = $id;
                $bank[$id] = ['id' => $id, 'active' => true, 'grade_id' => $this->grade, 'subject_id' => $this->subject, 'text' => "Question $topic $i",
                    'origins' => [['source_key' => "{$this->grade}:{$this->subject}:{$lesson->id}:question", 'source_sha256' => hash('sha256', "%PDF-1.4 $topic"), 'page' => 1, 'label' => (string) $i]]];
                QuestionReview::create(['id' => $id, 'grade_id' => $this->grade, 'subject_id' => $this->subject, 'status' => 'approved', 'content' => ['text' => "Question $topic $i"], 'origins' => []]);
            }
            $source->update(['status' => 'processed', 'source_sha256' => hash('sha256', "%PDF-1.4 $topic"), 'question_ids' => $ids]);
        }
        Storage::disk('local')->put('structured/bank.json', json_encode(['questions' => $bank]));
    }

    protected function tearDown(): void { $this->closeLearningDatabase(); parent::tearDown(); }

    private function activate(?User $student = null): int
    {
        Sanctum::actingAs($this->tutor);
        return $this->postJson('/api/admin/students/'.($student ?? $this->student)->id.'/automatic-test-papers',
            ['grade_id' => $this->grade, 'subject_id' => $this->subject])->assertOk()->json('id');
    }

    private function complete(string $topic): void
    {
        $this->travel(2)->seconds(); Sanctum::actingAs($this->student);
        $lesson = $this->lessons[$topic];
        $this->putJson('/api/lesson-progress/'.$lesson->id.'/completion', ['video_url' => $lesson->vimeo_url])->assertOk();
    }

    private function reconcile(int $id): array { return app(AutomaticAssessmentService::class)->reconcile($id); }

    public static function scoringCases(): array
    {
        return [
            'equivalent fractions and decimals' => [['\(\frac12\)', '\(0.5\)', '\(\dfrac{2}{4}\)', '.5', '1/3'], '12.00'],
            'advanced expression needs review' => [['\(\sin\left(30\degree\right)\)'], null],
            'all numeric answers incorrect' => [['1/3'], '0.00'],
            'confirmed blank answers receive zero marks' => [['1/2', '', ''], '5.00'],
            'unevaluated arithmetic in the final answer' => [['1/2', '\(\frac14+\frac14\)'], '8.00'],
        ];
    }

    public function test_late_answer_approval_marks_the_existing_submission(): void
    {
        foreach (['A', 'B', 'C'] as $topic) $this->complete($topic);
        $this->assertSame('issued', $this->reconcile(StudentAssessmentEnrolment::sole()->id)['status']);
        $paper = TestPaper::with('questions')->sole();
        $url = '/api/test-papers/'.$paper->id;
        $this->postJson("$url/start")->assertOk()->assertJsonPath('marking_ready', false);

        $answers = $paper->questions->map(fn ($question) => [
            'number' => $question->position,
            'answer' => match ($question->position) { 1 => '1/3', 15 => '\(4ba\)', default => '\(0.5\)' },
            'working' => $question->position === 1 ? 'The answer is one half.' : 'This working does not affect the score.',
        ])->all();
        $this->putJson("$url/answers", ['revision' => 0, 'answers' => $answers])->assertOk();
        $submitted = $this->postJson("$url/submit", ['revision' => 1])->assertOk()
            ->assertJsonPath('status', 'awaiting_review')->assertJsonMissingPath('attempt.score')
            ->assertJsonMissingPath('topic_feedback')->assertJsonMissingPath('questions.0.result')->json();

        Sanctum::actingAs($this->tutor);
        $keys = app(QuestionAnswerKeyService::class);
        foreach ($paper->questions as $question) {
            $id = $question->source_question_id;
            $hash = $keys->contentHash($question->content);
            $key = $this->postJson("/api/admin/question-answer-keys/questions/$id", [
                'request_key' => (string) Str::uuid(), 'question_content_hash' => $hash,
                'answer' => $question->position === 15
                    ? ['final_answer' => '4ab', 'accepted_answers' => [], 'working' => ['Use every factor.'], 'marks' => '1.00',
                        'marking_method' => 'tutor_review', 'answer_form' => 'tutor_review', 'unit' => null,
                        'rubric' => [['description' => 'Correct LCM', 'marks' => '1.00']]]
                    : ['final_answer' => '1/2', 'accepted_answers' => ['0.5'], 'working' => ['2 divided by 4'],
                        'marks' => '1.00', 'marking_method' => 'exact_numeric', 'answer_form' => 'equivalent_numeric', 'unit' => null, 'rubric' => []],
            ])->assertOk()->json('id');
            $this->postJson("/api/admin/question-answer-keys/$key/approve", ['question_content_hash' => $hash])->assertOk();
            $this->assertSame($question->position === 15 ? 'marked' : 'awaiting_review', $paper->fresh()->status);
        }

        Sanctum::actingAs($this->student);
        $result = $this->getJson($url)->assertOk()->assertJsonPath('status', 'marked')
            ->assertJsonPath('marking_ready', true)->assertJsonPath('attempt.score', '14.00')
            ->assertJsonPath('attempt.total_marks', '15.00')->assertJsonPath('attempt.submitted_at', $submitted['attempt']['submitted_at'])
            ->assertJsonPath('attempt.duration_seconds', $submitted['attempt']['duration_seconds'])
            ->assertJsonPath('topic_feedback.0', ['topic' => 'A', 'correct' => 4, 'total' => 5])
            ->assertJsonMissingPath('events')->assertJsonMissingPath('questions.0.marking_snapshot')->json();
        $questionResults = array_column($result['questions'], 'result', 'number');
        $this->assertSame(['correct' => false, 'final_answer' => '1/2', 'unit' => null, 'working' => ['2 divided by 4']], $questionResults[1]);
        $this->assertSame(['correct' => true], $questionResults[15]);
        $this->postJson("$url/submit", ['revision' => 1])->assertOk()->assertJsonPath('attempt.marked_at', $result['attempt']['marked_at']);
        $this->assertEquals(0, DB::table('test_paper_questions')->whereNotNull('marking_snapshot')->count());
        $this->assertSame(1, $paper->events()->where('to_status', 'marked')->count());

        $this->travel(1)->minute();
        Sanctum::actingAs($this->tutor);
        $revision = $this->postJson('/api/admin/test-papers', [
            'student_id' => $this->student->id, 'grade_id' => $this->grade, 'subject_id' => $this->subject,
            'batch_key' => (string) Str::uuid(), 'purpose' => 'revision', 'topics' => ['A', 'B', 'C'],
        ])->assertOk()->json();
        $algebraId = $paper->questions->firstWhere('position', 15)->source_question_id;
        $revisionAnswers = array_map(fn ($question) => [
            'number' => $question['number'],
            'answer' => $question['source_question_id'] === $algebraId ? '4ab' : '1/2',
            'working' => '',
        ], $revision['questions']);
        Sanctum::actingAs($this->student);
        $revisionUrl = '/api/test-papers/'.$revision['id'];
        $this->postJson("$revisionUrl/start")->assertOk();
        $this->putJson("$revisionUrl/answers", ['revision' => 0, 'answers' => $revisionAnswers])->assertOk();
        $revisionResult = $this->postJson("$revisionUrl/submit", ['revision' => 1])->assertOk()
            ->assertJsonPath('attempt.score', '15.00')->json();
        $this->getJson('/api/test-papers?view=past&per_page=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('summary.submitted', 2)->assertJsonPath('summary.average_score', 97)
            ->assertJsonPath('summary.timed', 2);
        $this->getJson('/api/student/dashboard')->assertOk()
            ->assertJsonPath('stats.tests_attempted', 2)->assertJsonPath('stats.average_score', 97)
            ->assertJsonPath('topic_performance.0.topics.0.topic', 'A')
            ->assertJsonPath('topic_performance.0.topics.0.correct', 9)->assertJsonPath('topic_performance.0.topics.0.total', 10)
            ->assertJsonPath('topic_performance.0.topics.0.recent', [
                ['correct' => 4, 'total' => 5, 'submitted_at' => $submitted['attempt']['submitted_at']],
                ['correct' => 5, 'total' => 5, 'submitted_at' => $revisionResult['attempt']['submitted_at']],
            ])
            ->assertJsonPath('topic_performance.0.topics.1.topic', 'B')
            ->assertJsonMissingPath('topic_performance.0.topics.0.working');

        $performanceUrl = '/api/admin/test-paper-students/'.$this->student->id.'/performance';
        $this->getJson($performanceUrl)->assertForbidden();
        $this->getJson('/api/admin/test-paper-students')->assertForbidden();
        Sanctum::actingAs($this->tutor);
        $this->getJson('/api/admin/test-paper-students')->assertOk()->assertJsonCount(2)
            ->assertJsonFragment(['id' => $this->student->id, 'role' => 'student'])
            ->assertJsonFragment(['id' => $this->tutor->id, 'role' => 'tutor'])->assertJsonMissingPath('0.student_profile')
            ->assertJsonFragment(['grade' => 'Grade 8', 'subject' => 'Mathematics', 'topic' => 'A']);
        $this->getJson($performanceUrl)->assertOk()->assertJsonPath('submitted', 2)
            ->assertJsonPath('average_score', 97)->assertJsonPath('courses.0.topics.0.correct', 9);
        $this->getJson($performanceUrl.'?grade=Grade%208&subject=Mathematics&topic=A')->assertOk()
            ->assertJsonPath('submitted', 2)->assertJsonPath('average_score', 97)
            ->assertJsonCount(1, 'courses.0.topics')->assertJsonPath('courses.0.topics.0.topic', 'A');
        $this->getJson($performanceUrl.'?grade=Grade%209')->assertOk()->assertJsonPath('submitted', 0)
            ->assertJsonPath('courses', []);
        $this->getJson($performanceUrl.'?subject=Physics')->assertOk()->assertJsonPath('submitted', 0);
        $this->getJson($performanceUrl.'?topic=Unknown')->assertOk()->assertJsonPath('submitted', 0);
        $this->getJson('/api/admin/test-paper-students/'.$this->tutor->id.'/performance')->assertOk()->assertJsonPath('submitted', 0);
        $this->student->update(['role' => 'admin']);
        $this->getJson($performanceUrl)->assertOk()->assertJsonPath('submitted', 2)
            ->assertJsonPath('average_score', 97)->assertJsonPath('courses.0.topics.0.correct', 9);
        $this->getJson('/api/admin/test-paper-students')->assertOk()->assertJsonFragment(['id' => $this->student->id, 'role' => 'admin']);

        Sanctum::actingAs(User::factory()->create(['role' => 'student']));
        $this->getJson('/api/student/dashboard')->assertOk()->assertJsonPath('stats.average_score', null)
            ->assertJsonPath('topic_performance', []);
    }

    #[DataProvider('scoringCases')]
    public function test_automatic_paper_compares_final_answers(array $responses, ?string $score): void
    {
        Sanctum::actingAs($this->tutor);
        $keys = app(QuestionAnswerKeyService::class);
        foreach (['A', 'B', 'C'] as $topic) {
            for ($i = 0; $i < 5; $i++) {
                $question = hash('sha256', "$topic:$i");
                $hash = $keys->contentHash($keys->currentQuestion($question)['content']);
                $key = $this->postJson("/api/admin/question-answer-keys/questions/$question", [
                    'request_key' => (string) Str::uuid(), 'question_content_hash' => $hash,
                    'answer' => ['final_answer' => '1/2', 'accepted_answers' => ['0.5'], 'working' => ['2 ÷ 4 = 1/2'],
                        'marks' => '1.00', 'marking_method' => 'exact_numeric', 'answer_form' => 'equivalent_numeric', 'unit' => null, 'rubric' => []],
                ])->assertOk()->json('id');
                $this->postJson("/api/admin/question-answer-keys/$key/approve", ['question_content_hash' => $hash])
                    ->assertOk()->assertJsonPath('status', 'approved');
            }
        }

        $this->complete('A');
        $this->complete('B');
        $enrolment = StudentAssessmentEnrolment::sole()->id;
        $this->assertSame('waiting_topics', $this->reconcile($enrolment)['status']);
        $this->complete('C');
        $this->assertSame('issued', $this->reconcile($enrolment)['status']);
        $url = '/api/test-papers/'.TestPaper::sole()->id;
        $paper = $this->postJson("$url/start")->assertOk()->assertJsonPath('marking_ready', true)
            ->assertJsonCount(15, 'questions')->json();
        $answers = array_map(fn (array $q, int $i) => [
            'number' => $q['number'], 'answer' => $responses[$i % count($responses)], 'working' => '',
        ], $paper['questions'], array_keys($paper['questions']));
        $this->putJson("$url/answers", ['revision' => 0, 'answers' => $answers])->assertOk()->assertJsonPath('revision', 1);
        $submitted = $this->postJson("$url/submit", ['revision' => 1, 'confirm_incomplete' => true])->assertOk();
        if ($score === null) {
            $submitted->assertJsonPath('status', 'awaiting_review')->assertJsonMissingPath('attempt.score');
            $this->assertNull(TestPaper::sole()->attempt->marked_at);
            return;
        }
        $submitted->assertJsonPath('status', 'marked')
            ->assertJsonMissingPath('questions.0.marking_snapshot');
        $attempt = TestPaper::sole()->attempt;
        $this->assertSame($score, $attempt->score);
        $submitted->assertJsonPath('attempt.score', $score)->assertJsonPath('attempt.total_marks', '15.00');
        $this->assertNotNull($attempt->marked_at);
        $this->getJson($url)->assertOk()->assertJsonPath('attempt.score', $score);
        $this->postJson("$url/submit", ['revision' => 1])->assertOk()->assertJsonPath('attempt.marked_at', $submitted->json('attempt.marked_at'));
        $this->putJson("$url/answers", ['revision' => 1, 'answers' => $answers])->assertConflict();
    }

    public function test_drawn_graph_is_marked_through_normal_paper_submission(): void
    {
        $disk=Storage::disk('local');
        $bank=json_decode($disk->get('structured/bank.json'),true);
        $graphId=hash('sha256','A:0');
        $bank['questions'][$graphId]['instructions']='';
        $bank['questions'][$graphId]['text']='Draw the graph of y = 2(x + 1)² − 2 showing intersections with the axes.';
        $disk->put('structured/bank.json',json_encode($bank));
        $keys=app(QuestionAnswerKeyService::class);
        foreach(['A','B','C'] as $topic){
            for($i=0;$i<5;$i++){
                $id=hash('sha256',"$topic:$i");$content=$keys->currentQuestion($id)['content'];$hash=$keys->contentHash($content);
                $answer=$id===$graphId?array_replace(app(\App\Services\ExactMathAnswerService::class)->suggest($content)['answer'],['marks'=>'1.00']):['final_answer'=>'1/2','accepted_answers'=>[],'working'=>['2 ÷ 4 = 1/2'],'marks'=>'1.00','marking_method'=>'exact_numeric','answer_form'=>'equivalent_numeric','unit'=>null,'rubric'=>[]];
                $key=$keys->draft($this->tutor,$id,(string)Str::uuid(),$hash,$answer);
                $keys->approve($this->tutor,$key->id,$hash);
            }
        }
        $this->complete('A');$this->complete('B');$this->complete('C');
        $enrolment=StudentAssessmentEnrolment::sole()->id;
        $this->assertSame('issued',$this->reconcile($enrolment)['status']);
        $url='/api/test-papers/'.TestPaper::sole()->id;
        $paper=$this->postJson("$url/start")->assertOk()->json();
        $this->assertCount(1,array_filter($paper['questions'],fn($q)=>isset($q['graph_input'])));
        // Actual plotted curve captured through the browser graph input and autosave.
        $draw='G1|c41n646mk4elg4mke4vje53if5bhi5jgm5rfr5zez68e86gdi6ocu6wc774bm7db37lal7ta5819q899c8h918q8r968b9m81a37yaj80az89bg8obw9ac49ncda1clahctazd1bid9c3dhcpdqdcdye2e6eteeflemgfevhaf3i7fbj6fjk6frl8fzmb|';
        $answers=array_map(fn($q)=>['number'=>$q['number'],'answer'=>isset($q['graph_input'])?$draw:'1/2','working'=>''],$paper['questions']);
        $this->putJson("$url/answers",['revision'=>0,'answers'=>$answers])->assertOk()->assertJsonPath('revision',1);
        $this->postJson("$url/submit",['revision'=>1])->assertOk()->assertJsonPath('status','marked');
        $this->assertSame('15.00',TestPaper::sole()->attempt->score);
    }

    public function test_six_topics_create_two_disjoint_fifteen_question_papers_in_completion_order(): void
    {
        $id = $this->activate();
        foreach (['C', 'A'] as $topic) $this->complete($topic);
        $this->assertSame('waiting_topics', $this->reconcile($id)['status']);
        $this->getJson('/api/test-papers/attention')->assertOk()->assertJsonPath('total', 0);
        $this->complete('B'); $this->assertSame('issued', $this->reconcile($id)['status']);
        $this->getJson('/api/test-papers/attention')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('next.id', TestPaper::sole()->id);
        $this->assertSame(['C', 'A', 'B'], AutomaticAssessmentBatch::first()->topics);
        $this->assertSame(1, TestPaper::count());
        foreach (['F', 'D'] as $topic) $this->complete($topic);
        $this->reconcile($id); $this->assertSame(1, TestPaper::count());
        $this->complete('E'); $this->assertSame('issued', $this->reconcile($id)['status']);
        $papers = TestPaper::with('questions')->get();
        $this->assertCount(2, $papers);
        $this->getJson('/api/test-papers/attention')->assertOk()->assertJsonPath('total', 2);
        $this->assertCount(15, $papers[0]->questions); $this->assertCount(15, $papers[1]->questions);
        $this->assertSame([], array_intersect($papers[0]->questions->pluck('source_question_id')->all(), $papers[1]->questions->pluck('source_question_id')->all()));
        foreach (range(1, 3) as $ignored) $this->reconcile($id);
        $this->complete('A'); $this->reconcile($id);
        $this->assertSame(2, TestPaper::count()); $this->assertSame(6, StudentTopicCompletion::count());
    }

    public function test_existing_complete_topics_are_included_without_manual_activation(): void
    {
        foreach (['A', 'B', 'C'] as $topic) $this->complete($topic);
        $id = StudentAssessmentEnrolment::sole()->id;
        $this->assertSame($id, $this->activate());
        $this->artisan('assessments:reconcile')->assertSuccessful();
        $this->assertSame(['A', 'B', 'C'], AutomaticAssessmentBatch::sole()->topics);
        $this->assertSame(3, StudentTopicCompletion::count());
        foreach (['D', 'E', 'F'] as $topic) $this->complete($topic);
        $this->reconcile($id); $this->assertSame(['D', 'E', 'F'], AutomaticAssessmentBatch::orderByDesc('sequence')->first()->topics);
        $this->assertSame(2, TestPaper::count());
    }

    public function test_short_topic_is_skipped_and_counts_later_after_approval(): void
    {
        $id = $this->activate(); QuestionReview::where('id', hash('sha256', 'A:0'))->update(['status' => 'pending']);
        $url = '/api/test-papers/topic-status?grade_id='.$this->grade.'&subject_id='.$this->subject;
        foreach (['A', 'B', 'C'] as $topic) $this->complete($topic);
        $this->getJson($url)->assertOk()->assertJsonPath('counted', 2)->assertJsonMissingPath('topics.A')
            ->assertJsonPath('topics.B.status', 'counted')->assertJsonPath('topics.D.status', 'testable');
        $this->assertSame('waiting_questions', $this->reconcile($id)['status']);
        $this->assertSame(0, AutomaticAssessmentBatch::count());
        $legacy = AutomaticAssessmentBatch::create(['id' => fake()->uuid(), 'enrolment_id' => $id,
            'sequence' => 1, 'topics' => ['A', 'B', 'C'], 'status' => 'waiting_questions']);
        StudentTopicCompletion::where('enrolment_id', $id)->update(['automatic_batch_id' => $legacy->id]);
        $this->complete('D');
        $this->assertSame('issued', $this->reconcile($id)['status']);
        $first = TestPaper::sole();
        $this->assertSame(['B', 'C', 'D'], $first->batch->topics);
        $this->assertSame($first->id, $legacy->fresh()->paper_id);
        $this->assertNull(StudentTopicCompletion::where('topic', 'A')->sole()->automatic_batch_id);
        $this->getJson($url)->assertOk()->assertJsonPath('counted', 0)->assertJsonPath('topics.B.status', 'issued')
            ->assertJsonPath('topics.B.sequence', 1)->assertJsonPath('topics.B.paper_id', $first->id);
        $this->postJson('/api/test-papers/'.$first->id.'/start')->assertOk();
        $first->refresh()->update(['status' => 'submitted']);
        $this->getJson($url)->assertOk()->assertJsonPath('topics.B.status', 'done');
        $this->getJson('/api/lessons?grade_id='.$this->grade.'&subject_id='.$this->subject)
            ->assertOk()->assertJsonPath('paper_links.B.status', 'done')
            ->assertJsonPath('paper_links.B.paper_id', $first->id)->assertJsonPath('paper_links.B.sequence', 1);

        foreach (['E', 'F'] as $topic) $this->complete($topic);
        QuestionReview::where('id', hash('sha256', 'A:0'))->update(['status' => 'approved']);
        $this->getJson($url)->assertOk()->assertJsonPath('counted', 3)->assertJsonPath('topics.A.status', 'counted');
        $this->assertSame('issued', $this->reconcile($id)['status']);
        $this->assertSame(['A', 'E', 'F'], AutomaticAssessmentBatch::where('sequence', 2)->sole()->topics);
        $this->assertSame(2, TestPaper::count());

        $other = User::factory()->create(['role' => 'student']);
        Sanctum::actingAs($other);
        $this->getJson($url)->assertForbidden();
        LessonAccess::create(['user_id' => $other->id, 'grade_id' => $this->grade, 'subject_id' => $this->subject, 'status' => 'accepted']);
        $this->getJson($url)->assertOk()->assertJsonPath('counted', 0)->assertJsonPath('topics.B.status', 'testable')
            ->assertJsonMissingPath('topics.B.paper_id');
    }

    public function test_all_active_primary_lessons_are_required_and_wrong_video_sources_do_not_count(): void
    {
        $extra = Lesson::create(['grade_id' => $this->grade, 'subject_id' => $this->subject, 'topic' => 'A', 'title' => 'Second A',
            'vimeo_url' => 'https://player.vimeo.com/video/999', 'is_active' => true]);
        $bank = json_decode(Storage::disk('local')->get('structured/bank.json'), true);
        $source = LessonQuestionSource::where('lesson_id', $this->lessons['A']->id)->sole();
        $moved = array_slice($source->question_ids, 3);
        $path = 'lesson-pdfs/second-a.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 second A');
        $extra->update(['question_pdf_path' => $path]);
        $hash = hash('sha256', '%PDF-1.4 second A');
        LessonQuestionSource::where('lesson_id', $extra->id)->sole()
            ->update(['status' => 'processed', 'source_sha256' => $hash, 'question_ids' => $moved]);
        foreach ($moved as $questionId) {
            $bank['questions'][$questionId]['origins'][0]['source_key'] = "{$this->grade}:{$this->subject}:{$extra->id}:question";
            $bank['questions'][$questionId]['origins'][0]['source_sha256'] = $hash;
        }
        $source->update(['question_ids' => array_slice($source->question_ids, 0, 3)]);
        Storage::disk('local')->put('structured/bank.json', json_encode($bank));
        $id = $this->activate(); $this->complete('A'); $this->reconcile($id); $this->assertSame(0, StudentTopicCompletion::count());
        $url = '/api/test-papers/topic-status?grade_id='.$this->grade.'&subject_id='.$this->subject;
        $this->getJson($url)->assertOk()->assertJsonPath('topics.A.status', 'testable');
        LessonProgress::create(['user_id' => $this->student->id, 'lesson_id' => $extra->id, 'video_type' => 'answer', 'video_source' => 'wrong', 'completed_at' => now()]);
        $this->reconcile($id); $this->assertSame(0, StudentTopicCompletion::count());
        $record = LessonProgress::create(['user_id' => $this->student->id, 'lesson_id' => $extra->id, 'video_type' => 'lesson', 'video_source' => 'stale', 'completed_at' => now()]);
        $this->reconcile($id); $this->assertSame(0, StudentTopicCompletion::count());
        $record->update(['video_source' => app(LessonProgressService::class)->videoSource($extra->vimeo_url)]);
        $this->reconcile($id); $this->assertSame(1, StudentTopicCompletion::count());
        $this->getJson($url)->assertOk()->assertJsonPath('topics.A.status', 'counted');
    }

    public function test_event_and_paper_history_survives_curriculum_changes_and_renames_do_not_retest_old_lessons(): void
    {
        $id = $this->activate(); $this->complete('A'); $this->reconcile($id);
        $this->lessons['A']->update(['topic' => 'Renamed A']);
        $result = $this->reconcile($id); $this->assertSame(['Renamed A'], $result['renamed_topics_need_review']);
        $this->assertSame(1, StudentTopicCompletion::count());
        foreach (['B', 'C'] as $topic) $this->complete($topic);
        $this->assertSame('waiting_curriculum', $this->reconcile($id)['status']);
        $this->assertSame(0, TestPaper::count());
    }

    public function test_automatic_registration_keeps_staff_management_permissions(): void
    {
        $this->complete('A'); $this->assertSame(1, StudentAssessmentEnrolment::count());
        $this->postJson('/api/admin/students/'.$this->student->id.'/automatic-test-papers', ['grade_id' => $this->grade, 'subject_id' => $this->subject])->assertForbidden();
        $this->getJson('/api/admin/automatic-test-papers')->assertForbidden();
        $other = User::factory()->create(['role' => 'student']); $id = $this->activate();
        Sanctum::actingAs($this->tutor);
        $this->postJson('/api/admin/students/'.$other->id.'/automatic-test-papers', ['grade_id' => $this->grade, 'subject_id' => $this->subject])->assertForbidden();
        $this->assertSame(1, StudentAssessmentEnrolment::count());
        $this->assertSame($this->student->id, StudentAssessmentEnrolment::findOrFail($id)->student_id);
    }

    public function test_progress_writes_durable_outbox_and_dry_run_makes_no_changes(): void
    {
        $id = $this->activate(); $this->complete('A');
        $this->assertTrue(StudentAssessmentEnrolment::findOrFail($id)->needs_reconcile);
        $this->artisan('assessments:reconcile', ['--dry-run' => true])
            ->expectsOutputToContain('"needs_reconcile":true,"last_reconciled_at":null')->assertSuccessful();
        $this->assertSame(0, StudentTopicCompletion::count());
        $this->artisan('assessments:reconcile', ['--limit' => 1])->assertSuccessful();
        $this->assertSame(1, StudentTopicCompletion::count());
        $this->assertFalse(StudentAssessmentEnrolment::findOrFail($id)->needs_reconcile);
        $this->artisan('assessments:reconcile', ['--dry-run' => true])
            ->expectsOutputToContain('"needs_reconcile":false,"last_reconciled_at":"')->assertSuccessful();
        $this->artisan('assessments:reconcile', ['--limit' => 0])->assertFailed();
    }

    public function test_pause_and_student_course_access_are_respected_without_staff_dependency(): void
    {
        $id = $this->activate(); foreach (['A', 'B', 'C'] as $topic) $this->complete($topic);
        Sanctum::actingAs($this->tutor);
        $this->putJson('/api/admin/automatic-test-papers/'.$id, ['enabled' => false])->assertOk();
        $this->assertSame('disabled', $this->reconcile($id)['status']);
        $this->putJson('/api/admin/automatic-test-papers/'.$id, ['enabled' => true])->assertOk();
        LessonAccess::query()->update(['expires_at' => now()->subDay()]);
        $this->assertSame('waiting_access', $this->reconcile($id)['status']);
        LessonAccess::query()->update(['expires_at' => null]); $this->tutor->update(['role' => 'student']);
        $this->assertSame('issued', $this->reconcile($id)['status']);
        $this->assertSame($this->student->id, TestPaper::sole()->created_by);
    }

    public function test_worker_discovers_preexisting_completions_and_dry_run_writes_nothing(): void
    {
        LessonProgress::withoutEvents(function () {
            foreach (['A', 'B', 'C'] as $topic) LessonProgress::create(['user_id' => $this->student->id,
                'lesson_id' => $this->lessons[$topic]->id, 'video_type' => 'lesson',
                'video_source' => app(LessonProgressService::class)->videoSource($this->lessons[$topic]->vimeo_url), 'completed_at' => now()->subDays(3)]);
        });
        $this->artisan('assessments:reconcile', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, StudentAssessmentEnrolment::count());
        $this->artisan('assessments:reconcile')->assertSuccessful();
        $this->assertSame(1, TestPaper::count());
        $this->artisan('assessments:reconcile')->assertSuccessful();
        $this->assertSame(1, TestPaper::count());
    }

    public function test_admin_and_tutor_own_progress_generates_own_papers_without_course_enrolment(): void
    {
        foreach (['admin', 'tutor'] as $role) {
            $this->student = User::factory()->create(['role' => $role]);
            foreach (['A', 'B', 'C'] as $topic) LessonProgress::create(['user_id' => $this->student->id,
                'lesson_id' => $this->lessons[$topic]->id, 'video_type' => 'lesson',
                'video_source' => app(LessonProgressService::class)->videoSource($this->lessons[$topic]->vimeo_url), 'completed_at' => now()]);
            $this->artisan('assessments:reconcile')->assertSuccessful();
            $paper = TestPaper::whereHas('batch', fn ($q) => $q->where('student_id', $this->student->id))->sole();
            Sanctum::actingAs($this->student);
            $this->getJson('/api/test-papers/attention')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('next.id', $paper->id);
            $this->postJson('/api/test-papers/'.$paper->id.'/start')->assertOk();
        }
    }

    public function test_shared_question_from_an_earlier_main_paper_is_not_reused_in_new_topics(): void
    {
        $id = $this->activate();
        $bank = json_decode(Storage::disk('local')->get('structured/bank.json'), true);
        $shared = hash('sha256', 'A:0'); $removed = hash('sha256', 'D:0');
        $bank['questions'][$shared]['origins'][] = $bank['questions'][$removed]['origins'][0];
        $bank['questions'][$removed]['active'] = false;
        Storage::disk('local')->put('structured/bank.json', json_encode($bank));
        $source = LessonQuestionSource::where('lesson_id', $this->lessons['D']->id)->sole();
        $source->update(['question_ids' => array_values(array_map(fn ($qid) => $qid === $removed ? $shared : $qid, $source->question_ids))]);
        foreach (['A', 'B', 'C'] as $topic) $this->complete($topic);
        $this->assertSame('issued', $this->reconcile($id)['status']);
        foreach (['D', 'E', 'F'] as $topic) $this->complete($topic);
        $this->assertSame('waiting_questions', $this->reconcile($id)['status']);
        $this->assertSame(1, TestPaper::count());
    }
}
