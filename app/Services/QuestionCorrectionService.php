<?php

namespace App\Services;

use App\Models\Lesson;
use App\Models\LessonQuestionSource;
use App\Models\QuestionAnswerKey;
use App\Models\QuestionCorrection;
use App\Models\QuestionReview;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class QuestionCorrectionService
{
    public function available(): bool { return Schema::hasTable('question_corrections'); }

    public function createFromLessonSource(
        int $sourceId, int $revision, int $page, string $label, array $content, int $reviewer,
        array $localCropHashes = [], bool $checkOpenDrafts = false,
    ): QuestionReview
    {
        $diagrams = $localCropHashes ? ['diagrams' => $this->localSourceCrops($localCropHashes)] : [];
        return $this->createSourceDraft($sourceId, $revision, $page, $label, $content, $reviewer, $diagrams, $checkOpenDrafts);
    }

    /** Import a source-reviewed exercise and its answer atomically, with verified local crop files. */
    public function recoverVerifiedExtraction(User $actor, int $sourceId, string $issueId, int $revision, string $sourceHash, string $label,
        array $content, array $answer, array $cropHashes = []): QuestionReview
    {
        $keys = app(QuestionAnswerKeyService::class);
        $keys->authorize($actor);
        $reviews = app(QuestionReviewService::class);
        return DB::transaction(function () use ($actor, $sourceId, $issueId, $revision, $sourceHash, $label, $content, $answer, $cropHashes, $keys, $reviews) {
            $source = LessonQuestionSource::whereKey($sourceId)->lockForUpdate()->firstOrFail();
            abort_unless($source->revision === $revision && hash_equals($sourceHash, $source->source_sha256 ?? ''), 409, 'The PDF changed.');
            $issue = collect($reviews->currentExtractionIssues(sourceIds: [$sourceId], includeResolved: true))->firstWhere('id', $issueId);
            abort_unless($issue, 409, 'The extraction report changed.');
            $origin = $issue['origins'][0];
            if ($issue['status'] === 'rejected') {
                abort_unless(rtrim(trim($label), '.') === rtrim(trim($origin['label']), '.'), 409, 'The question label changed.');
            }
            $diagrams = $cropHashes ? ['diagrams' => $this->verifiedSourceCrops($cropHashes)] : [];
            $draft = $this->createSourceDraft($source->id, $revision, $origin['page'], $label, $content, $actor->id, $diagrams, true);
            $question = $draft->status === 'approved' ? $draft : $reviews->decide($draft->id, true, $draft->revision, $actor->id, 'Verified against the original question PDF.');
            $current = $keys->currentQuestion($question->id);
            $hash = $keys->contentHash($current['content']);
            $existing = $keys->approvedFor([$question->id => $current])[$question->id] ?? null;
            if ($existing) {
                abort_unless($existing->answer === $keys->validateAnswer($answer), 409, 'A different reviewed answer already exists.');
                return $question;
            }
            $key = $keys->draft($actor, $question->id, hash('sha256', 'verified-extraction-recovery:'.$question->id.':'.$hash), $hash, $answer, 'independent-content-review-v1');
            $keys->approve($actor, $key->id, $hash);
            return $question;
        }, 3);
    }

    private function createSourceDraft(int $sourceId, int $revision, int $page, string $label, array $content, int $reviewer,
        array $diagrams, bool $checkOpenDrafts): QuestionReview
    {
        $content = $this->validateContent($content);
        $label = trim($label);
        $normalise = fn (string $value) => mb_strtolower(rtrim(preg_replace('/\s+/u', '', $value), '.'));
        abort_if($normalise($label) === '', 422, 'Enter the question number or label from the PDF.');

        return DB::transaction(function () use ($sourceId, $revision, $page, $label, $content, $reviewer, $normalise, $diagrams, $checkOpenDrafts) {
            $source = LessonQuestionSource::whereKey($sourceId)->lockForUpdate()->firstOrFail();
            abort_unless($source->revision === $revision && in_array($source->status, ['processed', 'processed_with_issues'], true),
                409, 'This PDF changed or is still processing. Reopen the lesson before saving.');
            $lesson = Lesson::findOrFail($source->lesson_id);
            $field = LessonQuestionBankService::FIELDS[$source->slot] ?? null;
            $path = Storage::disk('local')->path($source->pdf_path);
            abort_unless($field && $lesson->is_active && $lesson->{$field} === $source->pdf_path
                && $lesson->topic === $source->topic && (int) $lesson->grade_id === (int) $source->grade_id
                && (int) $lesson->subject_id === (int) $source->subject_id && is_file($path)
                && hash_equals($source->source_sha256 ?? '', hash_file('sha256', $path)), 409, 'This PDF is no longer current.');

            $id = hash('sha256', json_encode(['lesson-source-draft', $source->id, $source->pdf_path, $source->source_sha256,
                $page, $normalise($label)], JSON_THROW_ON_ERROR));
            $existing = QuestionCorrection::find($id);
            if ($existing) {
                abort_unless($existing->corrected_content === ($content + $diagrams), 409, 'A question already uses this page and label. Reopen it to edit.');
                return QuestionReview::findOrFail($existing->replacement_id);
            }
            foreach (app(QuestionReviewService::class)->currentQuestions([$source->id]) as $question) {
                foreach ($question['origins'] as $origin) {
                    abort_if($origin['source_id'] === $source->id && $origin['page'] === $page && $normalise($origin['label']) === $normalise($label),
                        409, 'This question is already in the bank. Open it to review or correct it.');
                }
            }
            if ($checkOpenDrafts) {
                $openDrafts = QuestionCorrection::whereIn('status', ['needs_manual', 'queued'])->get(['original', 'sources']);
                foreach ($openDrafts as $draft) {
                    $origin = collect($draft->original['origins'] ?? [])->firstWhere('source_id', $source->id);
                    if (!$origin || $origin['page'] !== $page || $normalise($origin['label']) !== $normalise($label)) {
                        continue;
                    }
                    $snapshot = collect($draft->sources)->firstWhere('id', $source->id);
                    abort_if($snapshot && $snapshot['source_sha256'] === $source->source_sha256 && $snapshot['pdf_path'] === $source->pdf_path,
                        409, 'This PDF question already has a correction draft. Reopen it to edit.');
                }
            }

            $origin = ['source_id' => $source->id, 'lesson_id' => $lesson->id, 'lesson_title' => $lesson->title,
                'topic' => $lesson->topic, 'slot' => $source->slot, 'page' => $page, 'label' => $label];
            $original = ['id' => $id, 'grade_id' => $source->grade_id, 'subject_id' => $source->subject_id,
                'content' => $diagrams, 'origins' => [$origin]];
            $review = QuestionReview::create($original + ['status' => 'needs_correction', 'reviewer_id' => $reviewer, 'rejected_at' => now()]);
            QuestionCorrection::create(['question_id' => $id, 'status' => 'needs_manual', 'flagged_by' => $reviewer,
                'flagged_at' => now(), 'original' => $original,
                'sources' => [$source->only(['id', 'source_sha256', 'revision', 'lesson_id', 'slot', 'pdf_path', 'grade_id', 'subject_id', 'topic'])]]);
            return $this->correct($id, $review->refresh()->revision, $content, $reviewer);
        }, 3);
    }

    private function localSourceCrops(array $hashes): array
    {
        abort_unless(app()->environment(['local', 'testing']), 422, 'Source crop drafts are local only.');
        return $this->verifiedSourceCrops($hashes);
    }

    private function verifiedSourceCrops(array $hashes): array
    {
        abort_unless(array_is_list($hashes) && count($hashes) <= 12, 422, 'A source draft accepts up to 12 source crops.');
        $disk = Storage::disk('local');
        return array_map(function ($hash) use ($disk) {
            abort_unless(is_string($hash) && preg_match('/^[a-f0-9]{64}$/D', $hash), 422, 'Invalid source crop hash.');
            $path = "structured/diagrams/{$hash}.png";
            $file = $disk->path($path);
            abort_unless(is_file($file) && is_readable($file) && hash_equals($hash, hash_file('sha256', $file)),
                422, 'A source crop is missing or has changed.');
            $size = @getimagesize($file);
            abort_unless($size && $size[2] === IMAGETYPE_PNG && $size[0] > 0 && $size[1] > 0,
                422, 'A source crop is not a PNG.');
            return ['sha256' => $hash, 'path' => $path, 'width' => $size[0], 'height' => $size[1]];
        }, $hashes);
    }

    public function draftFromExtractionIssue(string $id, int $revision, int $reviewer, ?string $label, ?int $sourceId = null): QuestionCorrection
    {
        abort_unless($this->available(), 503, 'Question correction setup is pending.');
        $reviews = app(QuestionReviewService::class);
        $issue = collect($reviews->currentExtractionIssues(sourceIds: $sourceId === null ? null : [$sourceId]))->firstWhere('id', $id);
        abort_unless($issue, 409, 'This extraction issue changed. Refresh the queue.');

        return DB::transaction(function () use ($id, $issue, $revision, $reviewer, $label, $reviews) {
            $origin = $issue['origins'][0];
            $source = LessonQuestionSource::lockForUpdate()->find($origin['source_id']);
            abort_unless($source && $source->revision === $revision, 409, 'This PDF changed. Refresh the queue.');
            $fresh = collect($reviews->currentExtractionIssues(sourceIds: [$source->id]))->firstWhere('id', $id);
            abort_unless($fresh && $fresh['coverage']['source_revision'] === $revision, 409, 'This extraction issue changed. Refresh the queue.');

            $label = $fresh['status'] === 'skipped' ? trim($label ?? '') : $origin['label'];
            abort_if($label === '', 422, 'Enter the question number or label from the PDF.');
            $origin['label'] = $label;
            if ($fresh['coverage']['rect']) $origin['rect'] = $fresh['coverage']['rect'];
            $draftId = hash('sha256', 'extraction-draft:' . $id . ':' . mb_strtolower(preg_replace('/\s+/u', ' ', $label)));
            $existing = QuestionCorrection::find($draftId);
            if ($existing && $existing->sources[0]['pdf_path'] !== $source->pdf_path) {
                $draftId = hash('sha256', $draftId . ':' . $source->pdf_path);
                $existing = QuestionCorrection::find($draftId);
            }
            if ($existing) return $existing;

            $content = ['instructions' => '', 'text' => $fresh['status'] === 'rejected'
                ? mb_substr($fresh['coverage']['raw_text'] ?? '', 0, 15000) : ''];
            $original = ['id' => $draftId, 'grade_id' => $source->grade_id, 'subject_id' => $source->subject_id,
                'content' => $content, 'origins' => [$origin]];
            QuestionReview::create($original + ['status' => 'needs_correction', 'reviewer_id' => $reviewer, 'rejected_at' => now()]);
            return QuestionCorrection::create([
                'question_id' => $draftId, 'status' => 'needs_manual', 'reason' => 'Transcribe from the original question PDF.',
                'flagged_by' => $reviewer, 'flagged_at' => now(), 'original' => $original,
                'sources' => [$source->only(['id', 'source_sha256', 'revision', 'lesson_id', 'slot', 'pdf_path', 'grade_id', 'subject_id', 'topic'])],
            ]);
        }, 3);
    }

    public function flag(string $id, int $revision, int $reviewer, ?string $reason, ?array $current = null): QuestionReview
    {
        return $this->flagCurrent($id, $revision, $reviewer, $reason, $current);
    }

    /** Recover source-verified characters lost from an already approved transcription. */
    public function repairApprovedTranscription(User $actor, string $id, string $expectedHash, string $expectedKey, array $content, array $answer): QuestionReview
    {
        abort_unless(in_array($actor->role, ['admin', 'tutor'], true), 403, 'Tutor access is required.');
        $keys = app(QuestionAnswerKeyService::class);
        return DB::transaction(function () use ($actor, $id, $expectedHash, $expectedKey, $content, $answer, $keys) {
            $original = QuestionReview::whereKey($id)->lockForUpdate()->firstOrFail();
            $current = $keys->currentQuestion($id);
            $old = $current['content'];
            $latest = QuestionAnswerKey::where('question_id', $id)->orderByDesc('version')->lockForUpdate()->firstOrFail();
            abort_unless($latest->id === $expectedKey && $latest->status === 'approved' && $latest->approved_at
                && hash_equals($expectedHash, $keys->contentHash($old)) && hash_equals($expectedHash, $latest->question_content_hash),
                409, 'The question or its reviewed answer changed.');
            $fixed = $this->validateContent($content);
            $text = $old['text'] ?? '';
            $parts = explode('?', $text);
            $pattern = implode('[²³⁴⁵⁶⁷⁸⁹θπ≠±−]{1,2}', array_map(fn ($part) => preg_quote($part, '~'), $parts));
            abort_unless(count($parts) > 1 && empty($old['math']) && $fixed !== $old
                && ($fixed['instructions'] ?? '') === ($old['instructions'] ?? '')
                && preg_match('~^'.$pattern.'$~uD', $fixed['text'] ?? '') === 1,
                422, 'Only verified missing mathematical characters can be restored.');
            $flag = $this->flagCurrent($id, $original->revision, $actor->id, 'Restore mathematical characters verified against the original PDF.', [$id => $current], $expectedKey);
            $replacement = $this->correct($id, $flag->revision, $fixed, $actor->id, true);
            $verified = $keys->currentQuestion($replacement->id);
            $hash = $keys->contentHash($verified['content']);
            $key = $keys->draft($actor, $replacement->id, hash('sha256', 'source-character-repair-v1:'.$id.':'.$hash), $hash, $answer, 'independent-content-review-v1');
            $keys->approve($actor, $key->id, $hash);
            return $replacement;
        }, 3);
    }

    private function flagCurrent(string $id, int $revision, int $reviewer, ?string $reason, ?array $current, ?string $approvedRepairKey = null): QuestionReview
    {
        abort_unless($this->available(), 503, 'Apply the question-correction migration first.');
        if ($current === null) {
            $review = QuestionReview::findOrFail($id);
            $current = app(QuestionReviewService::class)->currentQuestions(array_values(array_unique(array_column($review->origins, 'source_id'))));
        }
        return DB::transaction(function () use ($id, $revision, $reviewer, $reason, $current, $approvedRepairKey) {
            $review = QuestionReview::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($review->status === 'needs_correction' && QuestionCorrection::find($id)) return $review;
            $canCorrect = in_array($review->status, ['pending', 'review_again'], true);
            if ($review->status === 'approved') {
                $canCorrect = Schema::hasTable('question_answer_keys')
                    && !QuestionAnswerKey::where('question_id', $id)->whereNotNull('approved_at')->exists();
                if ($approvedRepairKey !== null) $canCorrect = true;
            }
            abort_unless($review->revision === $revision && $canCorrect && isset($current[$id]), 409, 'This question changed or has an approved answer history. Reload before flagging.');
            $question = $current[$id];
            $sources = LessonQuestionSource::whereIn('id', array_column($question['origins'], 'source_id'))->orderBy('id')->lockForUpdate()->get();
            $fresh = app(QuestionReviewService::class)->currentQuestions($sources->pluck('id')->all());
            abort_unless(isset($fresh[$id]) && $fresh[$id]['content'] === $question['content'], 409, 'This source changed. Reload before flagging.');
            $question = $fresh[$id];
            QuestionCorrection::create(['question_id' => $id, 'status' => 'needs_manual', 'reason' => $reason, 'flagged_by' => $reviewer, 'flagged_at' => now(),
                'original' => $question, 'sources' => $sources->map(fn ($s) => $s->only(['id', 'source_sha256', 'revision', 'lesson_id', 'slot', 'pdf_path', 'grade_id', 'subject_id', 'topic']))->all()]);
            $review->update(['status' => 'needs_correction', 'review_note' => $reason, 'reviewer_id' => $reviewer,
                'rejected_at' => now(), 'revision' => $review->revision + 1]);
            return $review->fresh();
        }, 3);
    }

    // Only validate the PDFs attached to this correction, never the entire bank.
    public function validOrigins(QuestionCorrection $issue, bool $processed = true, bool $verifyFiles = true, ?callable $fileHash = null, ?array $lookup = null): array
    {
        $valid = [];
        foreach ($issue->sources as $snapshot) {
            $source = $lookup === null ? LessonQuestionSource::find($snapshot['id']) : $lookup['sources']->get($snapshot['id']);
            $lesson = !$source ? null : ($lookup === null ? Lesson::find($source->lesson_id) : $lookup['lessons']->get($source->lesson_id));
            $ready = $source && (in_array($source->status, ['processed', 'processed_with_issues'], true) || ($source->status === 'failed' && !$source->next_attempt_at));
            if (!$source || !$lesson || !$lesson->is_active || ($processed && !$ready)) continue;
            foreach (['lesson_id', 'slot', 'pdf_path', 'grade_id', 'subject_id', 'topic'] as $field) if ($source->{$field} != $snapshot[$field]) continue 2;
            $field = LessonQuestionBankService::FIELDS[$source->slot];
            if ($lesson->{$field} !== $source->pdf_path || $lesson->topic !== $source->topic || (int) $lesson->grade_id !== (int) $source->grade_id || (int) $lesson->subject_id !== (int) $source->subject_id) continue;
            $file = Storage::disk('local')->path($source->pdf_path);
            if (!is_file($file) || ($verifyFiles && !hash_equals($snapshot['source_sha256'], $fileHash ? $fileHash($file) : hash_file('sha256', $file)))) continue;
            foreach ($issue->original['origins'] as $origin) if ($origin['source_id'] === $source->id) $valid[] = $origin;
        }
        return $valid;
    }

    // Finish previously claimed correction jobs; new flags use manual correction only.
    public function reconcile(array $current): void
    {
        if (!$this->available()) return;
        foreach (QuestionCorrection::where('status', 'processing')->get() as $candidate) {
            DB::transaction(function () use ($candidate, $current) {
                $issue = QuestionCorrection::whereKey($candidate->question_id)->lockForUpdate()->firstOrFail();
                if ($issue->status !== 'processing') return;
                foreach ($issue->retry_sources ?? [] as $id => $revision) {
                    $source = LessonQuestionSource::find($id);
                    if (!$source || $source->revision !== $revision) { $issue->update(['status' => 'stale', 'outcome' => 'source_changed']); return; }
                    if ($source && $source->revision === $revision && in_array($source->status, ['pending', 'processing'], true)) return;
                    if ($source && $source->revision === $revision && $source->status === 'failed' && $source->next_attempt_at) return;
                }
                if (!$this->validOrigins($issue, false)) { $issue->update(['status' => 'stale', 'outcome' => 'source_changed']); return; }
                if (isset($current[$issue->question_id]) && array_intersect(array_column($current[$issue->question_id]['origins'], 'source_id'), array_keys($issue->retry_sources ?? []))) {
                    $issue->update(['status' => 'needs_manual', 'outcome' => 'unchanged']); return;
                }
                $matches = collect($current)->filter(function ($q) use ($issue) {
                    foreach ($q['origins'] as $origin) foreach ($issue->original['origins'] as $old) {
                        if (isset($issue->retry_sources[$origin['source_id']]) && $origin['source_id'] === $old['source_id'] && $origin['page'] === $old['page'] && $origin['label'] === $old['label']) return true;
                    }
                    return false;
                });
                $issue->update($matches->count() === 1 ? ['status' => 'review_needed', 'outcome' => 'changed', 'replacement_id' => $matches->first()['id']]
                    : ['status' => 'needs_manual', 'outcome' => 'not_recovered']);
            });
        }
    }

    public function correct(string $id, int $revision, array $content, int $reviewer, bool $approve = false): QuestionReview
    {
        $content = $this->validateContent($content);
        return DB::transaction(function () use ($id, $revision, $content, $reviewer, $approve) {
            $issue = QuestionCorrection::whereKey($id)->lockForUpdate()->firstOrFail();
            $original = QuestionReview::whereKey($id)->lockForUpdate()->firstOrFail();
            // Preserve original figures; no arbitrary asset paths can be submitted by an editor.
            $content += array_intersect_key($issue->original['content'], ['diagrams' => true]);
            if ($approve && $issue->status === 'resolved' && $content === $issue->corrected_content) {
                $saved = QuestionReview::find($issue->replacement_id);
                abort_unless($saved?->status === 'approved' && $saved->content === $content, 409, 'This approved correction changed.');
                return $saved;
            }
            abort_unless($original->revision === $revision && in_array($issue->status, ['queued', 'needs_manual', 'review_needed'], true), 409, 'This correction changed or is processing. Reload it.');
            LessonQuestionSource::whereIn('id', array_column($issue->sources, 'id'))->orderBy('id')->lockForUpdate()->get();
            $origins = $this->validOrigins($issue);
            abort_unless($origins, 409, 'This source changed or is processing. Review its current extraction.');
            if ($approve && $content === $issue->corrected_content) {
                $saved = QuestionReview::find($issue->replacement_id);
                abort_unless($saved && $saved->content === $content, 409, 'The saved correction changed. Reload it.');
                return app(QuestionReviewService::class)->decide($saved->id, true, $saved->revision, $reviewer, null);
            }
            abort_if($content === $issue->corrected_content, 422, 'Make a change before saving another correction.');
            $replacement = hash('sha256', 'tutor-correction-v1:' . $id . ':' . ($original->revision + 1) . ':' . json_encode($content, JSON_THROW_ON_ERROR));
            $review = QuestionReview::create(['id' => $replacement, 'grade_id' => $original->grade_id, 'subject_id' => $original->subject_id,
                'content' => $content, 'origins' => $origins, 'status' => 'pending']);
            $issue->update(['status' => 'review_needed', 'replacement_id' => $replacement, 'corrected_content' => $content,
                'corrected_by' => $reviewer, 'corrected_at' => now(), 'outcome' => 'manual_correction']);
            $original->increment('revision');
            $review = $review->fresh();
            if ($approve) return app(QuestionReviewService::class)->decide($review->id, true, $review->revision, $reviewer, null);
            return $review;
        }, 3);
    }

    public function validateContent(array $content): array
    {
        $instructions = $content['instructions'] ?? '';
        abort_unless(is_string($instructions) && mb_strlen($instructions) <= 5000, 422, 'Instructions are too long.');
        $text = $content['text'] ?? null; $math = $content['math'] ?? null;
        abort_unless((is_string($text) && trim($text) !== '' && $math === null) || ($text === null && is_array($math)), 422, 'Supply question text or a mathematical expression.');
        if ($text !== null) { abort_unless(mb_strlen($text) <= 15000, 422, 'Question text is too long.'); return ['instructions' => $instructions, 'text' => $text]; }
        $nodes = 0;
        $validate = function ($node, $depth = 0) use (&$validate, &$nodes) {
            abort_unless(is_array($node) && $depth <= 12 && ++$nodes <= 300, 422, 'The expression is too large.');
            $type = $node['type'] ?? '';
            if (in_array($type, ['number', 'variable', 'operator'], true)) {
                abort_unless(is_string($node['value'] ?? null) && mb_strlen($node['value']) <= 100 && trim($node['value']) !== '', 422, 'Each maths value needs text.');
                return ['type' => $type, 'value' => $node['value']];
            }
            if ($type === 'expression') {
                abort_unless(is_array($node['children'] ?? null) && array_is_list($node['children']) && count($node['children']) >= 1, 422, 'An expression needs at least one part.');
                return ['type' => $type, 'children' => array_map(fn ($n) => $validate($n, $depth + 1), $node['children'])];
            }
            $fields = ['fraction' => ['numerator', 'denominator'], 'power' => ['base', 'exponent'], 'root' => ['radicand', 'index']][$type] ?? null;
            abort_unless($fields, 422, 'Unsupported maths type.');
            $result = ['type' => $type];
            foreach ($fields as $field) $result[$field] = $type === 'root' && $field === 'index' && empty($node[$field]) ? null : $validate($node[$field] ?? null, $depth + 1);
            return $result;
        };
        return ['instructions' => $instructions, 'math' => $validate($math)];
    }
}
