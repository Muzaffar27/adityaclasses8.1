<?php

namespace App\Services;

use App\Models\{TestPaper, User};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class TestPaperResponseService
{
    public function __construct(
        private SavedTestPaperService $papers,
        private ExactMathAnswerService $maths,
        private QuestionAnswerKeyService $answerKeys,
    ) {}

    private function authorize(User $actor, string $id): void
    {
        $paper = $this->papers->findFor($actor, $id);
        abort_unless((int) $paper->batch->student_id === $actor->id, 403);
        foreach (['test_paper_answers', 'test_paper_response_versions'] as $table) abort_unless(Schema::hasTable($table), 503, 'Answer entry setup is pending.');
    }

    public function save(User $actor, string $id, int $revision, array $answers): TestPaper
    {
        $this->authorize($actor, $id);
        $handwritingReady = Schema::hasColumn('test_paper_answers', 'answer_ink') && Schema::hasColumn('test_paper_answers', 'working_ink');
        foreach ($answers as $answer) {
            abort_unless(empty($answer['answer_ink']), 422, 'Enter final answers using the maths keypad. Handwriting is available for working.');
            if (array_key_exists('answer_ink', $answer) || array_key_exists('working_ink', $answer)) {
                abort_unless($handwritingReady, 503, 'Handwriting setup is pending.');
            }
        }
        return DB::transaction(function () use ($actor, $id, $revision, $answers, $handwritingReady) {
            $paper = TestPaper::with(['batch', 'attempt', 'questions:id,paper_id,position'])->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($paper->status === 'started', 409, 'This paper is not open for editing.');
            $current = (int) (DB::table('test_paper_response_versions')->where('attempt_id', $paper->attempt->id)->value('revision') ?? 0);
            abort_unless($current === $revision, 409, 'Another tab saved newer answers. Keep your draft and reload the saved version before retrying.');
            $questions = $paper->questions->keyBy('position');
            $existing = $handwritingReady ? DB::table('test_paper_answers')->where('attempt_id', $paper->attempt->id)
                ->get(['question_id', 'answer_ink', 'working_ink'])->keyBy('question_id') : collect();
            $rows = [];
            foreach ($answers as $answer) {
                $question = $questions->get($answer['number']);
                abort_unless($question, 422, 'Question does not belong to this paper.');
                $row = ['attempt_id' => $paper->attempt->id, 'question_id' => $question->id,
                    'answer' => $answer['answer'] ?? '', 'working' => $answer['working'] ?? '', 'created_at' => now(), 'updated_at' => now()];
                if ($handwritingReady) {
                    foreach (['answer_ink', 'working_ink'] as $field) {
                        $row[$field] = array_key_exists($field, $answer)
                            ? (empty($answer[$field]['strokes']) && empty($answer[$field]['pages']) ? null : json_encode($answer[$field], JSON_THROW_ON_ERROR))
                            : ($existing->get($question->id)?->$field);
                    }
                }
                $rows[] = $row;
            }
            $updates = ['answer', 'working', 'updated_at'];
            if ($handwritingReady) $updates = array_merge($updates, ['answer_ink', 'working_ink']);
            DB::table('test_paper_answers')->upsert($rows, ['attempt_id', 'question_id'], $updates);
            DB::table('test_paper_response_versions')->upsert([['attempt_id' => $paper->attempt->id,
                'revision' => $current + 1, 'created_at' => now(), 'updated_at' => now()]], ['attempt_id'], ['revision', 'updated_at']);
            return $paper;
        }, 3);
    }

    public function submit(User $actor, string $id, int $revision, bool $confirmIncomplete = false): TestPaper
    {
        $this->authorize($actor, $id);
        return DB::transaction(function () use ($actor, $id, $revision, $confirmIncomplete) {
            $paper = TestPaper::with(['batch', 'attempt'])->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($paper->status === 'awaiting_review') return $this->markPending($paper, $actor);
            if (in_array($paper->status, ['submitted', 'marked'], true)) return $paper;
            abort_unless($paper->status === 'started', 409, 'Start the paper before submitting.');
            $current = (int) (DB::table('test_paper_response_versions')->where('attempt_id', $paper->attempt->id)->value('revision') ?? 0);
            abort_unless($current === $revision, 409, 'Newer answers were saved in another tab. Reload before submitting.');
            $savedAnswers = DB::table('test_paper_answers')->where('attempt_id', $paper->attempt->id)
                ->pluck('answer', 'question_id');
            $missing = [];
            foreach ($this->papers->questionsInDisplayOrder($paper) as $index => $question) {
                if (!$this->maths->completeFinalAnswer($savedAnswers->get($question->id) ?? '')) {
                    $missing[] = $index + 1;
                }
            }
            if ($missing && !$confirmIncomplete) {
                throw ValidationException::withMessages([
                    'answers' => 'Final answers missing for questions '.implode(', ', $missing).'.',
                ]);
            }
            return $this->papers->recordSubmission($paper, $actor, $this->automaticResult($paper, $savedAnswers));
        }, 3);
    }

    public function recheck(TestPaper $paper, User $actor): TestPaper
    {
        if ($paper->status !== 'awaiting_review' || !Schema::hasTable('test_paper_answers')) return $paper;

        return DB::transaction(function () use ($paper, $actor) {
            $locked = TestPaper::with(['batch', 'attempt'])->whereKey($paper->id)->lockForUpdate()->firstOrFail();
            return $this->markPending($locked, $actor);
        }, 3);
    }

    public function recheckQuestion(string $questionId, User $actor): void
    {
        if (!Schema::hasTable('test_paper_questions') || !Schema::hasTable('test_paper_answers')) return;

        TestPaper::where('status', 'awaiting_review')
            ->whereIn('id', DB::table('test_paper_questions')->where('source_question_id', $questionId)->select('paper_id'))
            ->eachById(fn (TestPaper $paper) => $this->recheck($paper, $actor));
    }

    private function markPending(TestPaper $paper, User $actor): TestPaper
    {
        if ($paper->status !== 'awaiting_review' || !$paper->attempt?->submitted_at) return $paper;

        $answers = DB::table('test_paper_answers')->where('attempt_id', $paper->attempt->id)
            ->pluck('answer', 'question_id');
        $result = $this->automaticResult($paper, $answers);
        if ($result !== null) $this->papers->recordMarking($paper, $actor, $result);

        return $paper;
    }

    private function automaticResult(TestPaper $paper, Collection $answers): ?array
    {
        if (!Schema::hasColumn('test_paper_attempts', 'marking_results') || $paper->questions->isEmpty()) return null;

        $needsKey = $paper->questions->reject(fn ($q) => $this->canMark($q->marking_snapshot['answer'] ?? []))
            ->keyBy('source_question_id')->map(fn ($q) => ['content' => $q->content])->all();
        $current = $this->answerKeys->approvedFor($needsKey);
        $score = $total = 0;
        $lateKeys = [];
        $results = [];
        foreach ($paper->questions as $question) {
            $key = $question->marking_snapshot['answer'] ?? [];
            if (isset($needsKey[$question->source_question_id])) {
                $approved = $current[$question->source_question_id] ?? null;
                if (!$approved || !$this->canMark($approved->answer)) return null;
                $key = $approved->answer;
                $lateKeys[$question->position] = $approved->id;
            }

            $response = (string) $answers->get($question->id);
            $practiceRule = $question->marking_snapshot['practice_rule'] ?? null;
            if ($practiceRule !== null) {
                $correct = str_starts_with($practiceRule, 'factor_')
                    ? ($this->maths->practiceTermMatches($response, $key['final_answer']) ?? false)
                    : ($this->maths->numericResponse($response) && $this->maths->matchesFinalAnswer($response, $key));
            } else {
                $correct = $this->maths->completeFinalAnswer($response)
                    ? $this->maths->compareFinalAnswer($response, $key)
                    : false;
            }
            if ($correct === null) return null;
            $marks = (int) round((float) $key['marks'] * 100);
            $total += $marks;
            if ($correct) $score += $marks;
            $results[$question->position] = $correct ? ['correct' => true] : [
                'correct' => false,
                'final_answer' => $key['final_answer'],
                'unit' => $key['unit'] ?? null,
                'working' => $key['working'] ?? [],
            ];
        }

        return [
            'score' => number_format($score / 100, 2, '.', ''),
            'total_marks' => number_format($total / 100, 2, '.', ''),
            'late_keys' => $lateKeys,
            'questions' => $results,
        ];
    }

    private function canMark(array $key): bool
    {
        return isset($key['marks']) && trim($key['final_answer'] ?? '') !== '';
    }

}
