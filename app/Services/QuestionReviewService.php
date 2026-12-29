<?php

namespace App\Services;

use App\Models\Lesson;
use App\Models\LessonQuestionSource;
use App\Models\QuestionReview;
use App\Models\QuestionCorrection;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class QuestionReviewService
{
    public function currentQuestions(?array $sourceIds = null, ?array $validatedSources = null, bool $verifyFiles = true, ?array $questionIds = null): array
    {
        if ($questionIds === [] || !Schema::hasTable('question_reviews')) return [];
        $path = Storage::disk('local')->path('structured/bank.json');
        if (!is_file($path)) return [];
        $bank = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $targetIds = $questionIds === null ? null : array_fill_keys($questionIds, true);
        $checkOriginFiles = $targetIds !== null && $verifyFiles;
        $valid = $validatedSources ?? $this->currentSources($sourceIds, $verifyFiles && !$checkOriginFiles);
        $hashes = [];
        $fileHash = static function (string $path) use (&$hashes): string {
            return $hashes[$path] ??= hash_file('sha256', $path) ?: '';
        };
        $current = [];
        foreach ($bank['questions'] ?? [] as $question) {
            if (empty($question['active']) || !preg_match('/^[a-f0-9]{64}$/', $question['id'] ?? '')) continue;
            if ($targetIds !== null && !isset($targetIds[$question['id']])) continue;
            $origins = [];
            foreach ($question['origins'] ?? [] as $origin) {
                $entry = $valid[$origin['source_key']] ?? null;
                if (!$entry || !hash_equals($entry['source']->source_sha256, $origin['source_sha256'])
                    || (int) $question['grade_id'] !== (int) $entry['source']->grade_id || (int) $question['subject_id'] !== (int) $entry['source']->subject_id
                    || !in_array($question['id'], $entry['source']->question_ids ?? [], true)) continue;
                if ($checkOriginFiles && !hash_equals($origin['source_sha256'], $fileHash(Storage::disk('local')->path($entry['source']->pdf_path)))) continue;
                $origins[] = [
                    'source_id' => $entry['source']->id, 'lesson_id' => $entry['lesson']->id,
                    'lesson_title' => $entry['lesson']->title, 'topic' => $entry['lesson']->topic,
                    'slot' => $entry['source']->slot, 'page' => $origin['page'], 'label' => $origin['label'],
                ];
            }
            if ($origins && $this->diagramsAvailable($question['diagrams'] ?? [], $verifyFiles)) $current[$question['id']] = ['id' => $question['id'], 'grade_id' => $question['grade_id'], 'subject_id' => $question['subject_id'],
                'content' => array_intersect_key($question, array_flip(['instructions', 'text', 'math', 'diagrams'])), 'origins' => $origins];
        }
        $corrections = app(QuestionCorrectionService::class);
        $superseded = [];
        $issues = $corrections->available() ? QuestionCorrection::whereNotNull('corrected_content')->whereNotNull('replacement_id')
            ->when($targetIds !== null, fn ($query) => $query->where(fn ($ids) => $ids->whereIn('question_id', $questionIds)->orWhereIn('replacement_id', $questionIds)))
            ->orderBy('flagged_at')->get() : collect();
        $sourceKeys = $issues->flatMap(fn ($issue) => array_column($issue->sources, 'id'))->unique();
        $sources = LessonQuestionSource::whereIn('id', $sourceKeys)->get()->keyBy('id');
        $lookup = ['sources' => $sources, 'lessons' => Lesson::whereIn('id', $sources->pluck('lesson_id'))->get()->keyBy('id')];
        foreach ($issues as $issue) {
            if ($sourceIds !== null && !array_intersect($sourceIds, array_column($issue->sources, 'id'))) continue;
            $origins = $corrections->validOrigins($issue, verifyFiles: $verifyFiles, fileHash: $fileHash, lookup: $lookup);
            if (!$origins || !$this->diagramsAvailable($issue->corrected_content['diagrams'] ?? [], $verifyFiles)) continue;
            $original = $issue->original;
            $current[$issue->replacement_id] = ['id' => $issue->replacement_id, 'grade_id' => $original['grade_id'],
                'subject_id' => $original['subject_id'], 'content' => $issue->corrected_content, 'origins' => $origins, 'correction_of' => $issue->question_id];
            $superseded[] = $issue->question_id;
        }
        foreach ($superseded as $id) unset($current[$id]);
        return $targetIds === null ? $current : array_intersect_key($current, $targetIds);
    }

    private function currentSources(?array $sourceIds = null, bool $verifyFiles = true): array
    {
        $sources = LessonQuestionSource::whereIn('status', ['processed', 'processed_with_issues'])->whereNotNull('source_sha256')
            ->when($sourceIds !== null, fn ($query) => $query->whereIn('id', $sourceIds))->get();
        $lessons = Lesson::whereIn('id', $sources->pluck('lesson_id'))->get()->keyBy('id');
        $valid = [];
        foreach ($sources as $source) {
            $lesson = $lessons->get($source->lesson_id);
            $field = LessonQuestionBankService::FIELDS[$source->slot];
            if (!$lesson || !$lesson->is_active || $lesson->{$field} !== $source->pdf_path || $lesson->topic !== $source->topic
                || (int) $lesson->grade_id !== (int) $source->grade_id || (int) $lesson->subject_id !== (int) $source->subject_id) continue;
            $file = Storage::disk('local')->path($source->pdf_path);
            if (!is_file($file) || ($verifyFiles && !hash_equals($source->source_sha256, hash_file('sha256', $file)))) continue;
            $key = "{$source->grade_id}:{$source->subject_id}:{$source->lesson_id}:{$source->slot}";
            $valid[$key] = ['source' => $source, 'lesson' => $lesson];
        }
        return $valid;
    }

    public function currentExtractionIssues(?array $validatedSources = null, ?array $sourceIds = null, bool $includeResolved = false): array
    {
        $path = Storage::disk('local')->path('structured/bank.json');
        if (!is_file($path)) return [];
        $bank = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $issues = [];
        $sourceEntries = $validatedSources ?? $this->currentSources($sourceIds);
        foreach ($sourceEntries as $key => $entry) {
            $source = $entry['source']; $lesson = $entry['lesson'];
            $record = $bank['sources'][$key] ?? null;
            if (!$record || !in_array($record['status'] ?? '', ['processed', 'processed_with_issues'], true)
                || ($record['processor_version'] ?? null) !== $source->processor_version
                || ($record['sha256'] ?? '') !== $source->source_sha256 || ($record['local_pdf'] ?? '') !== $source->pdf_path
                || (int) ($record['grade_id'] ?? 0) !== (int) $lesson->grade_id || (int) ($record['subject_id'] ?? 0) !== (int) $lesson->subject_id
                || ($record['topic'] ?? '') !== $lesson->topic) continue;
            foreach (['rejected' => 'rejected', 'skipped_pages' => 'skipped'] as $field => $kind) {
                foreach ($record[$field] ?? [] as $index => $issue) {
                    $page = $issue['page'] ?? null;
                    if (!is_int($page) || $page < 1) continue;
                    $version = $record['processor_version'] ?? '';
                    $issues[] = ['id' => hash('sha256', "issue:{$key}:{$source->source_sha256}:{$version}:{$kind}:{$index}"),
                        'grade_id' => $lesson->grade_id, 'subject_id' => $lesson->subject_id, 'status' => $kind, 'current' => false,
                        'content' => [], 'coverage' => ['kind' => $kind, 'source_revision' => $source->revision, 'reason' => $issue['reason'] ?? 'unknown',
                            'audit_hint' => $issue['audit_hint'] ?? 'inspection_required', 'raw_text' => $issue['raw_text'] ?? '', 'rect' => $issue['rect'] ?? null],
                        'origins' => [['source_id' => $source->id, 'lesson_id' => $lesson->id, 'lesson_title' => $lesson->title,
                            'topic' => $lesson->topic, 'slot' => $source->slot, 'page' => $page, 'label' => $issue['label'] ?? 'Whole page']]];
                }
            }
        }
        if ($includeResolved) return $issues;
        $resolved = $this->activeExtractionResolutions(array_column($sourceEntries, 'source'))->keyBy('issue_id');
        return array_values(array_filter($issues, fn ($issue) => $resolved->get($issue['id'])?->issue_hash !== $this->extractionIssueHash($issue)));
    }

    private function extractionIssueHash(array $issue): string
    {
        return hash('sha256', json_encode($issue, JSON_THROW_ON_ERROR));
    }

    private function activeExtractionResolutions(array $sources): \Illuminate\Support\Collection
    {
        if (!$sources || !Schema::hasTable('question_extraction_resolutions')) return collect();
        $sources = collect($sources)->keyBy('id');
        $resolutions = DB::table('question_extraction_resolutions')->whereIn('source_id', $sources->keys())
            ->orderByDesc('id')->get()->unique('issue_id')->filter(function ($resolution) use ($sources) {
                $source = $sources->get($resolution->source_id);
                return $source && (int) $source->revision === (int) $resolution->source_revision
                    && $source->source_sha256 === $resolution->source_sha256;
            });
        $approved = QuestionReview::whereIn('id', $resolutions->pluck('question_id')->filter()->unique())
            ->where('status', 'approved')->pluck('id')->flip();
        return $resolutions->filter(fn ($resolution) => $resolution->question_id === null || $approved->has($resolution->question_id));
    }

    public function unresolvedExtractionCounts(array $sources): array
    {
        $resolved = $this->activeExtractionResolutions($sources);
        if ($resolved->isNotEmpty()) {
            $raw = collect($this->currentExtractionIssues($this->currentSources($resolved->pluck('source_id')->unique()->all(), false), includeResolved: true))->keyBy('id');
            $resolved = $resolved->filter(fn ($row) => $raw->has($row->issue_id)
                && $row->issue_hash === $this->extractionIssueHash($raw->get($row->issue_id)));
        }
        $resolved = $resolved->groupBy('source_id');
        $counts = [];
        foreach ($sources as $source) {
            $rows = $resolved->get($source->id, collect());
            $counts[$source->id] = [
                'rejected_count' => max(0, $source->rejected_count - $rows->where('kind', 'rejected')->count()),
                'skipped_count' => max(0, $source->skipped_count - $rows->where('kind', 'skipped')->count()),
            ];
        }
        return $counts;
    }

    public function resolveExtractionIssue(string $id, int $revision, User $actor, string $reason, ?string $recoveredQuestionId = null): void
    {
        abort_unless(in_array($actor->role, ['tutor', 'admin'], true), 403);
        abort_unless(Schema::hasTable('question_extraction_resolutions'), 503, 'Extraction resolution setup is pending.');
        abort_if(trim($reason) === '' || mb_strlen($reason) > 1000, 422, 'Enter the verified reason for resolving this report.');
        $issue = collect($this->currentExtractionIssues(includeResolved: true))->firstWhere('id', $id);
        abort_unless($issue, 409, 'This extraction issue changed. Refresh the queue.');
        DB::transaction(function () use ($id, $revision, $actor, $reason, $recoveredQuestionId, $issue) {
            $origin = $issue['origins'][0];
            $source = LessonQuestionSource::whereKey($origin['source_id'])->lockForUpdate()->firstOrFail();
            $fresh = collect($this->currentExtractionIssues(sourceIds: [$source->id], includeResolved: true))->firstWhere('id', $id);
            abort_unless($source->revision === $revision && $fresh && $this->extractionIssueHash($fresh) === $this->extractionIssueHash($issue),
                409, 'This PDF or report changed. Refresh the queue.');
            if ($recoveredQuestionId !== null) {
                $question = QuestionReview::whereKey($recoveredQuestionId)->lockForUpdate()->firstOrFail();
                $current = $this->currentQuestions([$source->id], questionIds: [$recoveredQuestionId]);
                abort_unless($question->status === 'approved' && collect($current[$recoveredQuestionId]['origins'] ?? [])->contains(
                    fn ($candidate) => $candidate['source_id'] === $source->id && $candidate['page'] === $origin['page']),
                    409, 'The recovered question must be approved on this PDF page.');
            }
            $existing = $this->activeExtractionResolutions([$source])->firstWhere('issue_id', $id);
            if ($existing && $existing->issue_hash === $this->extractionIssueHash($fresh)) {
                abort_unless($existing->question_id === $recoveredQuestionId && $existing->reason === $reason, 409, 'This issue already has a verified resolution.');
                return;
            }
            DB::table('question_extraction_resolutions')->insert([
                'issue_id' => $id, 'source_id' => $source->id, 'source_revision' => $revision,
                'issue_hash' => $this->extractionIssueHash($fresh),
                'source_sha256' => $source->source_sha256, 'kind' => $issue['status'],
                'disposition' => $recoveredQuestionId === null ? 'non_question' : 'recovered', 'question_id' => $recoveredQuestionId,
                'reviewer_id' => $actor->id, 'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
    }

    public function retryExtractionIssue(string $id, int $revision): array
    {
        return DB::transaction(function () use ($id, $revision) {
            $issue = collect($this->currentExtractionIssues())->firstWhere('id', $id);
            abort_unless($issue, 409, 'This issue changed or its PDF is already processing. Refresh the queue.');
            $origin = $issue['origins'][0];
            $source = LessonQuestionSource::whereKey($origin['source_id'])->lockForUpdate()->firstOrFail();
            abort_unless($source->revision === $revision && in_array($source->status, ['processed', 'processed_with_issues'], true), 409, 'This PDF changed or is already processing. Refresh the queue.');
            // Recheck source binding and bytes after obtaining the lock.
            abort_unless(collect($this->currentExtractionIssues())->contains('id', $id), 409, 'This extraction report is no longer current. Refresh the queue.');
            $result = ['lesson_id' => $source->lesson_id, 'slot' => $source->slot, 'lesson_title' => $origin['lesson_title'],
                'before_count' => $source->question_count, 'before_rejected' => $source->rejected_count, 'before_skipped' => $source->skipped_count];
            $source->update(['status' => 'pending', 'revision' => $source->revision + 1, 'force_reprocess' => true,
                'question_ids' => null, 'question_count' => 0, 'processed_at' => null, 'requested_at' => now(),
                'claimed_at' => null, 'next_attempt_at' => null, 'last_error' => null, 'attempts' => 0]);
            return $result + ['status' => 'pending', 'revision' => $source->revision, 'requested_at' => $source->requested_at?->toIso8601String()];
        });
    }

    private function diagramsAvailable(array $diagrams, bool $verifyFiles = true): bool
    {
        if (count($diagrams) > 12) return false;
        foreach ($diagrams as $diagram) {
            $hash = $diagram['sha256'] ?? '';
            if (!is_string($hash) || !preg_match('/^[a-f0-9]{64}$/', $hash) || ($diagram['path'] ?? '') !== "structured/diagrams/{$hash}.png") return false;
            $file = Storage::disk('local')->path($diagram['path']);
            if (!is_file($file) || !is_readable($file) || ($verifyFiles && !hash_equals($hash, hash_file('sha256', $file)))) return false;
        }
        return true;
    }

    public function reviewDiagram(string $id, int $index): ?array
    {
        $review = QuestionReview::find($id);
        $sourceIds = $review ? array_values(array_unique(array_column($review->origins, 'source_id'))) : null;
        $question = $this->currentQuestions($sourceIds)[$id] ?? null;
        if ($question) return $question['content']['diagrams'][$index] ?? null;

        $corrections = app(QuestionCorrectionService::class);
        if ($review?->status !== 'needs_correction' || !$corrections->available()) return null;
        $draft = QuestionCorrection::whereKey($id)->whereIn('status', ['queued', 'needs_manual', 'review_needed'])->first();
        $diagrams = $draft?->original['content']['diagrams'] ?? [];
        return isset($diagrams[$index]) && $corrections->validOrigins($draft) && $this->diagramsAvailable($diagrams)
            ? $diagrams[$index] : null;
    }

    public function reviewQueue(bool $withIssues = true, bool $synchronizeReviews = true): array
    {
        $sources = $this->currentSources();
        $current = $synchronizeReviews ? $this->synchronize($sources) : $this->currentQuestions(validatedSources: $sources);
        return [$current, $withIssues ? $this->currentExtractionIssues($sources) : [], $this->sourcesById($sources)];
    }

    public function lessonReviewQueue(int $lessonId, bool $readOnly = false): array
    {
        $ids = LessonQuestionSource::where('lesson_id', $lessonId)->pluck('id')->all();
        $sources = $this->currentSources($ids);
        $current = $this->currentQuestions($ids, $sources);
        if ($readOnly) return [$current, [], $this->sourcesById($sources)];
        $this->ensureReviews($current);
        return [$current, $this->currentExtractionIssues($sources), $this->sourcesById($sources)];
    }

    public const LEGACY_AUTO_NOTE = 'Auto-approved: validated extraction and exact calculation v1';
    public const AUTO_NOTE = 'Auto-approved: extraction quality checks v2';
    public const VERIFIED_PDF_NOTE = 'Auto-approved: verified original PDF and question snapshot';

    public function autoApproveSources(array $sourceIds, bool $apply = false, ?array $verifiedSnapshots = null): int
    {
        if (!$sourceIds || !Schema::hasTable('question_reviews')) return 0;
        return DB::transaction(function () use ($sourceIds, $apply, $verifiedSnapshots) {
            $sources = LessonQuestionSource::whereIn('id', $sourceIds)->orderBy('id')
                ->when($apply, fn ($query) => $query->lockForUpdate())->get()->keyBy('id');
            $current = $this->currentQuestions($sourceIds);
            $verifiedCurrent = $verifiedSnapshots === null ? [] : $this->currentQuestions(questionIds: array_keys($verifiedSnapshots));
            $rows = QuestionReview::whereIn('id', array_keys($current))->orderBy('id')
                ->when($apply, fn ($query) => $query->lockForUpdate())->get()->keyBy('id');
            $blocked = [];
            foreach ($current as $id => $question) {
                $review = $rows->get($id);
                if ($review && in_array($review->status, ['needs_correction','review_again','reprocessing'], true)) {
                    foreach ($question['origins'] as $origin) $blocked[$origin['source_id']] = true;
                }
            }
            $policy = app(PdfSamplePolicy::class);
            $quality = app(ExtractionQuality::class);
            $corrections = collect();
            if (Schema::hasTable('question_corrections')) {
                $corrections = QuestionCorrection::whereIn('question_id', array_column($current, 'correction_of'))
                    ->where('status', 'review_needed')->where('outcome', 'manual_correction')
                    ->whereNull('reason')->whereNotNull('corrected_by')->orderBy('question_id')
                    ->when($apply, fn ($query) => $query->lockForUpdate())->get()->keyBy('question_id');
            }
            $eligible = $resolved = [];
            foreach ($rows as $id => $row) {
                $question = $current[$id];
                if ($row->status !== 'pending' || $row->reviewer_id || $row->review_cycles || $row->review_note
                    || $row->rejected_at || $row->revision !== 1
                    || $row->content != $question['content'] || $row->grade_id != $question['grade_id']
                    || $row->subject_id != $question['subject_id']) continue;
                $correction = isset($question['correction_of']);
                if ($correction) {
                    $issue = $corrections->get($question['correction_of']);
                    if (!$issue || $issue->replacement_id !== $id || $issue->corrected_content != $row->content
                        || !empty($issue->original['content']['diagrams'])) continue;
                }
                if ($verifiedSnapshots !== null) {
                    $snapshot = $verifiedSnapshots[$id] ?? null;
                    if ($correction || !$snapshot || !isset($verifiedCurrent[$id])
                        || $snapshot['question'] != $verifiedCurrent[$id]) continue;
                    foreach ($question['origins'] as $origin) {
                        $source = $sources->get($origin['source_id']);
                        $expected = $snapshot['sources'][$origin['source_id']] ?? null;
                        if (!$source || !$expected || $source->revision !== $expected['revision']
                            || $source->pdf_path !== $expected['pdf_path']
                            || $source->source_sha256 !== $expected['sha256']) continue 2;
                    }
                } elseif (!$policy->automatic($row->content) && !$quality->accepts($row->content)) continue;
                foreach ($question['origins'] as $origin) {
                    $source = $sources->get($origin['source_id']);
                    if (!$source || isset($blocked[$source->id]) || !$origin['page'] || trim((string) $origin['label']) === ''
                        || (!$correction && !in_array($id, $source->question_ids ?? [], true))) continue 2;
                }
                $eligible[] = $id;
                if ($correction) $resolved[] = $id;
            }
            if (!$apply || !$eligible) return count($eligible);
            $count = QuestionReview::whereIn('id', $eligible)->where('status', 'pending')->where('revision', 1)
                ->update(['status' => 'approved', 'approved_at' => now(), 'revision' => 2,
                    'review_note' => $verifiedSnapshots === null ? self::AUTO_NOTE : self::VERIFIED_PDF_NOTE]);
            if ($resolved) QuestionCorrection::whereIn('replacement_id', $resolved)
                ->where('status', 'review_needed')->update(['status' => 'resolved']);
            return $count;
        }, 3);
    }

    private function ensureReviews(array $current): void
    {
        $known = QuestionReview::whereIn('id', array_keys($current))->pluck('id')->flip()->all();
        foreach (array_diff_key($current, $known) as $id => $question) {
            QuestionReview::firstOrCreate(['id' => $id], $question + ['status' => 'pending']);
        }
    }

    public function reviewCountSnapshot(): array
    {
        $sources = $this->currentSources(verifyFiles: false);
        return [$this->currentQuestions(validatedSources: $sources, verifyFiles: false), $this->sourcesById($sources)];
    }

    private function sourcesById(array $sources): array
    {
        $indexed = [];
        foreach ($sources as $entry) $indexed[$entry['source']->id] = $entry['source'];
        return $indexed;
    }

    public function synchronize(?array $validatedSources = null): array
    {
        if (!Schema::hasTable('question_reviews')) return [];
        $current = $this->currentQuestions(validatedSources: $validatedSources);
        $existing = QuestionReview::whereIn('id', array_keys($current))->get(['id','origins'])->keyBy('id');
        foreach ($current as $id => $question) {
            $review = $existing->get($id) ?? QuestionReview::firstOrCreate(['id' => $id], $question + ['status' => 'pending']);
            if ($review->origins !== $question['origins']) $review->update(['origins' => $question['origins']]);
        }
        foreach (QuestionReview::where('status', 'reprocessing')->get() as $review) {
            DB::transaction(function () use ($review, $current) {
                $locked = QuestionReview::whereKey($review->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'reprocessing') return;
                $pending = false; $failed = false;
                foreach ($locked->retry_sources ?? [] as $id => $revision) {
                    $source = LessonQuestionSource::find($id);
                    if (!$source || $source->status === 'removed') continue;
                    if ($source->revision < $revision || in_array($source->status, ['pending', 'processing'], true)) $pending = true;
                    if ($source->status === 'failed') $failed = true;
                }
                if ($pending || $failed) return;
                $same = isset($current[$locked->id]);
                $locked->update(['status' => $same ? 'review_again' : 'needs_attention', 'revision' => $locked->revision + 1,
                    'retry_outcome' => $same ? 'unchanged' : 'not_in_current_extraction']);
            });
        }
        return $current;
    }

    public function decide(string $id, bool $yes, int $revision, int $reviewer, ?string $note): QuestionReview
    {
        $current = $yes ? [] : $this->synchronize();
        return DB::transaction(function () use ($id, $yes, $revision, $reviewer, $note, $current) {
            $review = QuestionReview::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($review->status === 'approved' && $yes) return $review; // Repeated clicks do not create another approval.
            $message = 'This question changed or is being processed. Refresh the review queue.';
            abort_unless($review->revision === $revision && in_array($review->status, ['pending', 'review_again'], true), 409, $message);
            if ($yes) {
                $sourceIds = LessonQuestionSource::whereIn('id', array_column($review->origins, 'source_id'))
                    ->orderBy('id')->lockForUpdate()->pluck('id')->all();
                $current = $this->currentQuestions($sourceIds);
            }
            abort_unless(isset($current[$id]), 409, $message);
            if ($yes) {
                $review->update(['status' => 'approved', 'reviewer_id' => $reviewer, 'approved_at' => now(),
                    'revision' => $review->revision + 1, 'review_note' => $note]);
                $this->resolveCorrection($id);
            } else {
                $retries = [];
                foreach (array_unique(array_column($current[$id]['origins'], 'source_id')) as $sourceId) {
                    $source = LessonQuestionSource::whereKey($sourceId)->lockForUpdate()->firstOrFail();
                    $source->update(['status' => 'pending', 'revision' => $source->revision + 1, 'force_reprocess' => true,
                        'question_ids' => null, 'question_count' => 0, 'processed_at' => null, 'requested_at' => now(), 'next_attempt_at' => null]);
                    $retries[$sourceId] = $source->revision;
                }
                $review->update(['status' => 'reprocessing', 'review_cycles' => $review->review_cycles + 1, 'retry_sources' => $retries,
                    'retry_outcome' => null, 'review_note' => $note, 'reviewer_id' => $reviewer, 'rejected_at' => now(), 'revision' => $review->revision + 1]);
            }
            return $review->fresh();
        });
    }

    public function pdfReview(int $sourceId): array
    {
        $sources = $this->currentSources([$sourceId]);
        $entry = reset($sources);
        abort_unless($entry, 409, 'This PDF changed or is being processed. Refresh the PDF list.');
        $source = $entry['source'];
        $current = $this->currentQuestions([$sourceId], $sources);
        $this->ensureReviews($current);
        $questions = QuestionReview::whereIn('id', array_keys($current))->orderBy('id')->get()
            ->filter(fn ($review) => in_array($sourceId, array_column($current[$review->id]['origins'], 'source_id'), true))
            ->map(fn ($review) => ['id' => $review->id, 'revision' => $review->revision, 'status' => $review->status,
                'content' => $current[$review->id]['content'], 'review_note' => $review->review_note,
                'origin' => collect($current[$review->id]['origins'])->firstWhere('source_id', $sourceId)])->values();
        $questions = $questions->sortBy(fn ($q) => sprintf('%06d:%s', $q['origin']['page'], $q['origin']['label']), SORT_NATURAL)->values();
        $sample = $questions->contains('status', 'needs_correction')
            ? null : app(PdfSamplePolicy::class)->group($questions);
        $snapshot = hash('sha256', json_encode([$sample, $source->id, $source->revision, $source->source_sha256,
            $questions->map(fn ($q) => [$q['id'], $q['revision'], $q['status'], $q['content']])->all()], JSON_THROW_ON_ERROR));
        return ['source' => ['id' => $source->id, 'lesson_id' => $source->lesson_id, 'lesson_title' => $entry['lesson']->title,
            'slot' => $source->slot, 'topic' => $source->topic, ...$this->unresolvedExtractionCounts([$source])[$source->id]],
            'snapshot' => $snapshot, 'questions' => $questions, 'sample' => $sample];
    }

    public function approvePdf(int $sourceId, string $snapshot, array $flagged, int $reviewer, ?array $questionIds = null, ?string $sampleId = null): int
    {
        return DB::transaction(function () use ($sourceId, $snapshot, $flagged, $reviewer, $questionIds, $sampleId) {
            $source = LessonQuestionSource::whereKey($sourceId)->lockForUpdate()->firstOrFail();
            // Lock in a stable order, including canonical questions shared by multiple PDFs.
            QuestionReview::whereIn('id', $source->question_ids ?? [])->orderBy('id')->lockForUpdate()->get();
            $batch = $this->pdfReview($sourceId);
            $locked = QuestionReview::whereIn('id', $batch['questions']->pluck('id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($batch['questions'] as $item) {
                $row = $locked->get($item['id']);
                abort_unless($row && $row->revision === $item['revision'] && $row->status === $item['status'], 409);
            }
            abort_unless(hash_equals($batch['snapshot'], $snapshot), 409, 'This PDF or its reviews changed. Reload it before approving.');
            $eligible = $batch['questions']->whereIn('status', ['pending', 'review_again'])->pluck('id')->all();
            abort_if(array_diff($flagged, $eligible), 422, 'Flagged questions must belong to this PDF and still need review.');
            if ($sampleId !== null) {
                abort_unless(!$flagged && $questionIds === null && ($batch['sample']['id'] ?? null) === $sampleId,
                    422, 'Select the current sample and leave exceptions for manual review.');
                $questionIds = $batch['sample']['ids'];
            }
            $requested = $questionIds ?? $eligible;
            abort_if(array_diff($requested, $eligible), 422, 'Only current questions displayed for this PDF can be approved.');
            $ids = array_values(array_diff($requested, $flagged));
            $current = $flagged ? $this->currentQuestions() : [];
            foreach ($flagged as $id) app(QuestionCorrectionService::class)->flag($id,
                $batch['questions']->firstWhere('id', $id)['revision'], $reviewer, null, $current);
            foreach ($ids as $id) {
                $review = $locked->get($id);
                $review->update(['status' => 'approved', 'reviewer_id' => $reviewer, 'approved_at' => now(),
                    'revision' => $review->revision + 1,
                    'review_note' => $sampleId && $sampleId !== $id ? "Auto-approved from PDF $sourceId sample $sampleId" : null]);
                $this->resolveCorrection($id);
            }
            return count($ids);
        }, 3);
    }

    public function approvedQuestions(int $grade, int $subject): array
    {
        if (!Schema::hasTable('question_reviews')) return [];
        $current = $this->currentQuestions();
        $approved = QuestionReview::where('grade_id', $grade)->where('subject_id', $subject)->where('status', 'approved')->pluck('id')->all();
        return array_values(array_filter($current, fn ($q) => in_array($q['id'], $approved, true)));
    }

    private function resolveCorrection(string $id): void
    {
        if (!Schema::hasTable('question_corrections')) return;
        $ids = [$id]; $seen = [];
        while ($ids) {
            $issues = QuestionCorrection::whereIn('replacement_id', $ids)->where('status', 'review_needed')->get();
            $ids = [];
            foreach ($issues as $issue) {
                if (isset($seen[$issue->question_id])) continue;
                $seen[$issue->question_id] = true;
                $issue->update(['status' => 'resolved']);
                $ids[] = $issue->question_id;
            }
        }
    }
}
