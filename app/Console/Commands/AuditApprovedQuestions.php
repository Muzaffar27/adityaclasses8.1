<?php

namespace App\Console\Commands;

use App\Models\{QuestionAnswerKey, QuestionReview};
use App\Services\{ExactMathAnswerService, PracticeQuestionValidation, QuestionAnswerKeyService, QuestionReviewService};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB, Storage};

class AuditApprovedQuestions extends Command
{
    protected $signature = 'assessments:audit-approved {--save : Save the detailed report to private local storage}';
    protected $description = 'Audit approved practice questions, current source answer keys and historical reviews without modifying them';

    public function handle(PracticeQuestionValidation $validation, QuestionReviewService $reviews,
        QuestionAnswerKeyService $keys, ExactMathAnswerService $maths): int
    {
        $summary = ['practice' => [], 'source' => []];
        $issues = [];
        foreach (DB::table('practice_variations')->where('status', 'approved')->orderBy('id')->cursor() as $row) {
            $check = $validation->inspect(json_decode($row->snapshot, true, 512, JSON_THROW_ON_ERROR));
            $status = $check['status'];
            $summary['practice'][$status] = ($summary['practice'][$status] ?? 0) + 1;
            if (in_array($status, ['invalid', 'review_required'], true)) $issues[] = ['type' => 'practice', 'id' => $row->id] + $check;
        }
        $approved = QuestionReview::where('status', 'approved')->get()->keyBy('id');
        $current = $reviews->currentQuestions();
        $keysByQuestion = $keys->approvedFor(array_intersect_key($current, $approved->all()));
        $drafts = QuestionAnswerKey::where('status', 'draft')->whereIn('question_id', $approved->keys()->all())
            ->get(['question_id', 'question_content_hash'])->groupBy('question_id');
        $replacements = array_column(array_filter($current, fn ($q) => isset($q['correction_of'])), 'id', 'correction_of');
        foreach ($approved as $id => $row) {
            $question = $current[$id] ?? null;
            if (!$question) {
                $status = 'historical';
                $issues[] = ['type' => 'source', 'id' => $id, 'status' => $status, 'replacement_id' => $replacements[$id] ?? null,
                    'reason' => 'Review no longer corresponds to a current source question. Preserve history and verify source before reapproval.'];
            } else {
                $suggestion = $maths->suggest($question['content']);
                $key = $keysByQuestion[$id] ?? null;
                if (!$key) {
                    $hash = $keys->contentHash($question['content']);
                    $hasDraft = ($drafts[$id] ?? collect())->contains(fn ($draft) => hash_equals($draft->question_content_hash, $hash));
                    $status = $hasDraft ? 'draft_pending_tutor_approval'
                        : ($suggestion['supported'] ? 'missing_key_local_draft_available' : 'missing_key_tutor_review');
                    $issues[] = ['type' => 'source', 'id' => $id, 'status' => $status,
                        'suggested_answer' => $suggestion['answer'] ?? null, 'reason' => $hasDraft ? 'Current draft awaits approval.' : ($suggestion['reason'] ?? 'Local calculation available.')];
                } elseif ($suggestion['supported'] && $key->answer['marking_method'] === $suggestion['answer']['marking_method']) {
                    $expected = $suggestion['answer'];
                    $unitMatches = ($key->answer['unit'] ?? null) === ($expected['unit'] ?? null);
                    $expected['unit'] = null; // Check the separately stored unit and answer value/form.
                    $status = $unitMatches && $maths->matchesFinalAnswer($key->answer['final_answer'], $expected) ? 'key_verified' : 'key_mismatch';
                    if ($status === 'key_mismatch') $issues[] = ['type' => 'source', 'id' => $id, 'status' => $status, 'suggested_answer' => $suggestion['answer']];
                } else {
                    $status = 'key_tutor_review';
                }
            }
            $summary['source'][$status] = ($summary['source'][$status] ?? 0) + 1;
        }
        $report = ['audited_at' => now()->toIso8601String(), 'summary' => $summary, 'issues' => $issues];
        if ($this->option('save')) {
            Storage::disk('local')->put('assessment-audits/latest.json', json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        }
        $this->line(json_encode($summary, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }
}
