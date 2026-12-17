<?php

namespace App\Console\Commands;

use App\Models\QuestionReview;
use App\Models\User;
use App\Services\ExactMathAnswerService;
use App\Services\QuestionAnswerKeyService;
use App\Services\QuestionReviewService;
use App\Services\WorkersAiAnswerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class GenerateAnswerDrafts extends Command
{
    protected $signature = 'assessments:generate-answer-drafts {--limit=5} {--dry-run : Count candidates without saving or calling AI}';
    protected $description = 'Prepare tutor-reviewable drafts for approved questions using the PHP solver and the AI pilot quota';
    private const BACKOFF_KEY = 'answer-draft-automation:provider-backoff';

    public function handle(QuestionReviewService $reviews, QuestionAnswerKeyService $keys, ExactMathAnswerService $maths, WorkersAiAnswerService $ai): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1 || $limit > 10) {
            $this->error('Limit must be between 1 and 10.');
            return self::FAILURE;
        }
        if (!Schema::hasTable('question_answer_keys') || (!config('answer_ai.automatic') && !$this->option('dry-run'))) {
            $this->line('Automatic answer drafting is disabled or setup is pending.');
            return self::SUCCESS;
        }

        $approved = QuestionReview::where('status', 'approved')
            ->where(function ($query) {
                $query->whereNotNull('reviewer_id')->orWhereIn('review_note', [
                    QuestionReviewService::AUTO_NOTE, QuestionReviewService::LEGACY_AUTO_NOTE,
                ]);
            })
            ->orderBy('approved_at')->orderBy('id')->get(['id', 'grade_id', 'subject_id', 'reviewer_id']);
        $actors = User::whereIn('id', $approved->pluck('reviewer_id'))->whereIn('role', ['tutor', 'admin'])->get()->keyBy('id');
        // The answer key requires a staff owner. Its generator records how the draft was created.
        $automationOwner = $approved->contains(fn ($review) => $review->reviewer_id === null)
            ? (User::where('role', 'tutor')->orderBy('id')->first()
                ?? User::where('role', 'admin')->orderBy('id')->first())
            : null;
        $current = $reviews->currentQuestions(questionIds: $approved->pluck('id')->all());
        $local = $remote = [];
        foreach ($approved as $review) {
            $actor = $review->reviewer_id === null ? $automationOwner : $actors->get($review->reviewer_id);
            $question = $current[$review->id] ?? null;
            if (!$actor || !$question || (int) $question['grade_id'] !== (int) $review->grade_id
                || (int) $question['subject_id'] !== (int) $review->subject_id) continue;
            $content = $question['content'];
            $hash = $keys->contentHash($content);
            if (array_filter($keys->reviewVersions($review->id, $hash))) continue;
            $deferred = 'answer-draft-automation:'.$review->id.':'.$hash.':'.WorkersAiAnswerService::VERSION;
            if (Cache::has($deferred)) continue;
            $candidate = [$actor, $review->id, $hash, $deferred];
            if ($maths->suggest($content)['supported']) $local[] = [...$candidate, false];
            elseif ($ai->availableFor($content)) $remote[] = [...$candidate, true];
        }

        $this->line(sprintf('Local candidates: %d. AI candidates: %d.', count($local), count($remote)));
        if ($this->option('dry-run')) return self::SUCCESS;
        $attempted = $saved = 0;
        $reserveForAi = $limit > 1 && $remote && $ai->quotaAvailable() && !Cache::has(self::BACKOFF_KEY);
        $batch = array_merge(array_slice($local, 0, $reserveForAi ? $limit - 1 : $limit), $remote);
        foreach ($batch as [$actor, $id, $hash, $deferred, $tryAi]) {
            if ($attempted >= $limit || ($tryAi && (!$ai->quotaAvailable() || Cache::has(self::BACKOFF_KEY)))) break;
            $attempted++;
            try {
                $result = $keys->generate($actor, $id, $tryAi ? $hash : null, background: true);
                if (($result['key']->status ?? null) === 'draft' && empty($result['reused'])) $saved++;
                if (!empty($result['needs_tutor']) || ($result['key']->status ?? null) === 'revoked') {
                    Cache::put($deferred, true, now()->addDays(30));
                }
            } catch (HttpExceptionInterface $e) {
                if ($e->getStatusCode() === 429) {
                    $this->warn('AI quota reached. Later runs will check for the reset.');
                    break;
                }
                if ($tryAi && $e->getStatusCode() === 503) {
                    Cache::put(self::BACKOFF_KEY, true, now()->addMinutes(30));
                    $this->warn('AI drafting paused for 30 minutes. '.$e->getMessage());
                    break;
                }
                if ($e->getStatusCode() === 502) Cache::put($deferred, true, now()->addDay());
                elseif ($e->getStatusCode() !== 409) throw $e;
            }
        }
        $this->line(sprintf('Saved %d drafts after %d attempts. Tutors still approve the answers.', $saved, $attempted));
        return self::SUCCESS;
    }
}
