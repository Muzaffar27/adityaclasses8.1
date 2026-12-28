<?php

namespace App\Console\Commands;

use App\Models\{QuestionAnswerKey, QuestionReview, User};
use App\Services\{QuestionAnswerKeyService, QuestionReviewService};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class ImportRecoveryAnswers extends Command
{
    protected $signature = 'assessments:import-recovery-answers {manifest} {--reviewer=} {--apply}';
    protected $description = 'Check a private local recovery manifest or stage new one-mark answers for tutor review';

    public function handle(QuestionReviewService $reviews, QuestionAnswerKeyService $keys): int
    {
        if (!app()->environment(['local', 'testing'])) return self::FAILURE;
        $name = $this->argument('manifest');
        $root = realpath(Storage::disk('local')->path('question-bank-worker'));
        $file = $root && preg_match('/^[a-zA-Z0-9_-]+\.json$/D', $name) ? realpath($root.'/'.$name) : false;
        $actor = User::whereKey((int) $this->option('reviewer'))->whereIn('role', ['admin', 'tutor'])->first();
        if (!$actor || !$file || dirname($file) !== $root || !is_file($file) || filesize($file) > 4194304) {
            $this->error('Supply a private JSON manifest and a local staff reviewer.');
            return self::FAILURE;
        }
        $keys->authorize($actor);
        try {
            $rows = json_decode(file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($rows) || !array_is_list($rows)) throw new \JsonException();
            Validator::make(compact('rows'), [
                'rows' => 'required|array|max:1000',
                'rows.*.id' => ['required','distinct:strict','regex:/^[a-f0-9]{64}$/D'],
                'rows.*.hash' => ['required','regex:/^[a-f0-9]{64}$/D'],
                'rows.*.status' => 'required|in:pending_review,hold',
                'rows.*.answer' => 'nullable|string|max:2000',
                'rows.*.working' => 'nullable|string|max:2000',
                'rows.*.work' => 'nullable|string|max:2000',
            ])->validate();
            $answers = [];
            foreach ($rows as $row) {
                if ($row['status'] === 'hold') continue;
                $answers[$row['id']] = $keys->validateAnswer([
                    'final_answer' => $row['answer'] ?? null, 'accepted_answers' => [],
                    'working' => [$row['working'] ?? $row['work'] ?? null], 'marks' => '1.00',
                    'marking_method' => 'tutor_review', 'answer_form' => 'tutor_review', 'unit' => null,
                    'rubric' => [['description' => 'Give one mark for a complete correct answer in the requested form.', 'marks' => '1.00']],
                ]);
            }
        } catch (\JsonException|\Illuminate\Validation\ValidationException $e) {
            $this->error('Invalid recovery manifest. No drafts saved.');
            return self::FAILURE;
        }

        $ids = array_keys($answers);
        $questions = $reviews->currentQuestions(questionIds: $ids);
        $approved = QuestionReview::whereIn('id', $ids)->where('status', 'approved')->get()->keyBy('id');
        $history = QuestionAnswerKey::whereIn('question_id', $ids)->pluck('question_id')->flip();
        $counts = ['held' => count($rows) - count($ids), 'unmatched' => 0, 'unapproved' => 0, 'history' => 0, 'eligible' => 0, 'saved' => 0, 'changed' => 0];
        foreach ($rows as $row) {
            $id = $row['id'];
            if (!isset($answers[$id])) continue;
            $q = $questions[$id] ?? null;
            $review = $approved->get($id);
            if (!$q || !hash_equals($keys->contentHash($q['content']), $row['hash'])) {
                $counts['unmatched']++;
            } elseif (!$review || (int) $review->grade_id !== (int) $q['grade_id'] || (int) $review->subject_id !== (int) $q['subject_id']) {
                $counts['unapproved']++;
            } elseif ($history->has($id)) {
                $counts['history']++;
            } else {
                $counts['eligible']++;
                if (!$this->option('apply')) continue;
                try {
                    // draft() locks the review, rechecks the source hash and refuses any existing key history.
                    $keys->draft($actor, $id, hash('sha256', 'recovery:'.$id.':'.$row['hash']), $row['hash'], $answers[$id], QuestionAnswerKeyService::RECOVERY_GENERATOR);
                    $counts['saved']++;
                } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                    if ($e->getStatusCode() !== 409) throw $e;
                    $counts['changed']++;
                }
            }
        }
        $this->info(json_encode($counts, JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }
}
