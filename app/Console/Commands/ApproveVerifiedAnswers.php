<?php

namespace App\Console\Commands;

use App\Models\{QuestionAnswerKey, QuestionReview, User};
use App\Services\{QuestionAnswerKeyService, QuestionReviewService, TestPaperResponseService, TopicPractice, TopicWorkOrder};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class ApproveVerifiedAnswers extends Command
{
    protected $signature = 'assessments:approve-verified-answers {--apply : Save and approve verified one-mark answers} {--limit=1000 : Maximum changes per run}';
    protected $description = 'Approve independently verified answer keys and prepare remaining drafts for one-mark tutor review';

    public function handle(QuestionReviewService $reviews, QuestionAnswerKeyService $keys,
        TestPaperResponseService $responses, TopicPractice $practice): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        if ($limit === false) {
            $this->error('Limit must be between 1 and 1000.');
            return self::FAILURE;
        }
        if (!Schema::hasTable('question_answer_keys')) return self::SUCCESS;
        $lock = $this->option('apply') ? Cache::lock('assessments:approve-verified-answers', 1800) : null;
        if ($lock && !$lock->get()) {
            $this->info('Answer approval is already running.');
            return self::SUCCESS;
        }
        try {
            return $this->process($reviews, $keys, $responses, $practice, $limit);
        } finally {
            $lock?->release();
        }
    }

    private function process(QuestionReviewService $reviews, QuestionAnswerKeyService $keys,
        TestPaperResponseService $responses, TopicPractice $practice, int $limit): int
    {
        $approved = QuestionReview::where('status', 'approved')->get()->keyBy('id');
        $current = $reviews->currentQuestions(questionIds: $approved->keys()->all());
        $latest = QuestionAnswerKey::whereIn('question_id', array_keys($current))->orderByDesc('version')->get()
            ->groupBy('question_id');
        $actors = User::whereIn('role', ['tutor', 'admin'])->get()->keyBy('id');
        $owner = $actors->where('role', 'tutor')->sortBy('id')->first() ?? $actors->sortBy('id')->first();
        $counts = ['eligible' => 0, 'needs_one_mark' => 0, 'awaiting_tutor' => 0, 'approved' => 0,
            'normalized' => 0, 'changed_or_failed' => 0, 'practice_published' => 0];
        $pools = [];
        uasort($current, fn ($a, $b) => TopicWorkOrder::questionNumber($a) <=> TopicWorkOrder::questionNumber($b));
        foreach ($current as $id => $question) {
            $versions = $latest->get($id);
            $draft = $versions?->first();
            if (!$draft || $draft->status !== 'draft' || $versions->contains(fn ($key) => $key->approved_at !== null)) continue;
            $hash = $keys->contentHash($question['content']);
            if (!hash_equals($draft->question_content_hash, $hash)) continue;
            $action = $draft->generator === QuestionAnswerKeyService::RECOVERY_GENERATOR
                ? 'review' : $keys->oneMarkPlan($question['content'], $draft->answer)['action'];
            $counts[match ($action) {'approve' => 'eligible', 'normalize' => 'needs_one_mark', default => 'awaiting_tutor'}]++;
            if (!$this->option('apply') || $action === 'review' || $counts['approved'] + $counts['normalized'] + $counts['changed_or_failed'] >= $limit) continue;
            $actor = $actors->get($draft->created_by) ?? $owner;
            if (!$actor) {
                $counts['changed_or_failed']++;
                continue;
            }
            try {
                $result = $keys->applyOneMarkPlan($actor, $id, $hash, $draft->id);
                if (!$result) {
                    $counts['changed_or_failed']++;
                    continue;
                }
                if ($result['action'] === 'normalize') {
                    $counts['normalized']++;
                    continue;
                }
                $counts['approved']++;
                foreach ($question['origins'] as $origin) {
                    if ($origin['topic']) $pools[TopicPractice::pool($question['grade_id'], $question['subject_id'], $origin['topic'])] = true;
                }
                $responses->recheckQuestion($id, $actor);
            } catch (\Throwable $error) {
                $counts['changed_or_failed']++;
                report($error);
            }
        }
        if ($this->option('apply') && Schema::hasTable('practice_variations')) {
            foreach (array_keys($pools) as $pool) {
                try {
                    $counts['practice_published'] += $practice->publishPool($pool);
                } catch (\Throwable $error) {
                    $counts['changed_or_failed']++;
                    report($error);
                }
            }
        }
        $this->line(json_encode($counts, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        return $counts['changed_or_failed'] ? self::FAILURE : self::SUCCESS;
    }
}
