<?php

namespace App\Console\Commands;

use App\Models\LessonQuestionSource;
use App\Services\QuestionReviewService;
use Illuminate\Console\Command;

class CheckExtractedQuestions extends Command
{
    protected $signature = 'question-bank:check {--apply : Apply the previewed change} {--reopen= : Return one automatically approved ID to manual review}';
    protected $description = 'Preview automatic question approval against current PDF files';

    public function handle(QuestionReviewService $reviews): int
    {
        if ($this->option('reopen') !== null) {
            $id = $this->option('reopen');
            if (!preg_match('/^[a-f0-9]{64}$/D', $id)) return self::INVALID;
            $row = \App\Models\QuestionReview::whereKey($id)->whereNull('reviewer_id')
                ->where('status', 'approved')->where('revision', 2)->whereIn('review_note', [QuestionReviewService::LEGACY_AUTO_NOTE, QuestionReviewService::AUTO_NOTE]);
            if (!$this->option('apply')) {
                $this->info('Preview only. Eligible to reopen: '.$row->count());
                return self::SUCCESS;
            }
            $changed = $row->update(['status' => 'review_again', 'revision' => 3, 'approved_at' => null,
                'review_note' => 'Automatic approval withdrawn. Manual review required.']);
            $this->info('Reopened: '.$changed);
            return $changed ? self::SUCCESS : self::FAILURE;
        }
        $ids = LessonQuestionSource::whereIn('status', ['processed', 'processed_with_issues'])->pluck('id')->all();
        $count = $reviews->autoApproveSources($ids, $this->option('apply'));
        $this->info(($this->option('apply') ? 'Approved: ' : 'Preview only. Eligible: ').$count);
        return self::SUCCESS;
    }
}
