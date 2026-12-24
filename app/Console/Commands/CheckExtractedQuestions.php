<?php

namespace App\Console\Commands;

use App\Models\LessonQuestionSource;
use App\Services\QuestionReviewService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class CheckExtractedQuestions extends Command
{
    protected $signature = 'question-bank:check {--apply : Apply the previewed change} {--reopen= : Return one automatically approved ID to manual review} {--verified-manifest= : Private question-bank-worker JSON containing independently checked source snapshots}';
    protected $description = 'Preview automatic question approval against current PDF files';

    public function handle(QuestionReviewService $reviews): int
    {
        if ($this->option('reopen') !== null) {
            $id = $this->option('reopen');
            if (!preg_match('/^[a-f0-9]{64}$/D', $id)) return self::INVALID;
            $row = \App\Models\QuestionReview::whereKey($id)->whereNull('reviewer_id')
                ->where('status', 'approved')->where('revision', 2)->whereIn('review_note', [QuestionReviewService::LEGACY_AUTO_NOTE, QuestionReviewService::AUTO_NOTE, QuestionReviewService::VERIFIED_PDF_NOTE]);
            if (!$this->option('apply')) {
                $this->info('Preview only. Eligible to reopen: '.$row->count());
                return self::SUCCESS;
            }
            $changed = $row->update(['status' => 'review_again', 'revision' => 3, 'approved_at' => null,
                'review_note' => 'Automatic approval withdrawn. Manual review required.']);
            $this->info('Reopened: '.$changed);
            return $changed ? self::SUCCESS : self::FAILURE;
        }
        if ($this->option('verified-manifest') !== null) return $this->checkManifest($reviews);
        $ids = LessonQuestionSource::whereIn('status', ['processed', 'processed_with_issues'])->pluck('id')->all();
        $count = $reviews->autoApproveSources($ids, $this->option('apply'));
        $this->info(($this->option('apply') ? 'Approved: ' : 'Preview only. Eligible: ').$count);
        return self::SUCCESS;
    }

    private function checkManifest(QuestionReviewService $reviews): int
    {
        $name = $this->option('verified-manifest');
        $root = realpath(Storage::disk('local')->path('question-bank-worker'));
        $file = $root && preg_match('/^[a-zA-Z0-9_-]+\.json$/D', $name) ? realpath($root.DIRECTORY_SEPARATOR.$name) : false;
        if (!$file || dirname($file) !== $root || !is_file($file) || filesize($file) > 4 * 1024 * 1024) {
            $this->error('Supply a verified JSON manifest in the private question-bank-worker directory.');
            return self::INVALID;
        }
        try {
            $rows = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            Validator::validate(['snapshots' => $rows], [
                'snapshots' => 'required|array|max:1000',
                'snapshots.*.question' => 'required|array:id,grade_id,subject_id,content,origins',
                'snapshots.*.question.id' => 'required|string|distinct|regex:/^[a-f0-9]{64}$/D',
                'snapshots.*.question.grade_id' => 'required|integer',
                'snapshots.*.question.subject_id' => 'required|integer',
                'snapshots.*.question.content' => 'required|array',
                'snapshots.*.question.origins' => 'required|array',
                'snapshots.*.question.origins.*.source_id' => 'required|integer|min:1',
                'snapshots.*.sources' => 'required|array',
                'snapshots.*.sources.*.revision' => 'required|integer|min:1',
                'snapshots.*.sources.*.sha256' => 'required|string|regex:/^[a-f0-9]{64}$/D',
                'snapshots.*.sources.*.pdf_path' => 'required|string|max:255',
            ]);
        } catch (\JsonException|\Illuminate\Validation\ValidationException $exception) {
            $this->error('The verified manifest contains invalid snapshots.');
            return self::INVALID;
        }
        $indexed = [];
        $sourceIds = [];
        // Use the original decoded snapshots to preserve the complete origin and content evidence.
        foreach ($rows as $row) {
            $id = $row['question']['id'];
            $indexed[$id] = $row;
            $sourceIds = array_merge($sourceIds, array_column($row['question']['origins'], 'source_id'));
        }
        $count = $reviews->autoApproveSources(array_values(array_unique($sourceIds)), $this->option('apply'), $indexed);
        $this->info(($this->option('apply') ? 'Approved: ' : 'Preview only. Eligible: ').$count.' of '.count($indexed).' verified snapshots.');
        return self::SUCCESS;
    }
}
