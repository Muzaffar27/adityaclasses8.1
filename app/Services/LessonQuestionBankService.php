<?php

namespace App\Services;

use App\Models\Lesson;
use App\Models\LessonQuestionSource;
use App\Models\QuestionReview;
use App\Models\Subject;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class LessonQuestionBankService
{
    public const FIELDS = ['question' => 'question_pdf_path', 'question2' => 'question_pdf_2_path'];

    public function synchronize(Lesson $lesson, bool $deleted = false): void
    {
        // Preserve normal lesson operations until the additive migration has been applied.
        if (!Schema::hasTable('lesson_question_sources')) return;
        foreach (self::FIELDS as $slot => $field) {
            $path = !$deleted && $lesson->is_active ? $lesson->{$field} : null;
            if (!$path && !LessonQuestionSource::where('lesson_id', $lesson->id)->where('slot', $slot)->exists()) continue;
            DB::transaction(function () use ($lesson, $slot, $path) {
                $source = LessonQuestionSource::firstOrCreate(['lesson_id' => $lesson->id, 'slot' => $slot], [
                    'grade_id' => $lesson->grade_id, 'subject_id' => $lesson->subject_id,
                    'topic' => $lesson->topic, 'status' => 'removed',
                ]);
                $source = LessonQuestionSource::whereKey($source->id)->lockForUpdate()->firstOrFail();
                if ($source->pdf_path === $path && (int) $source->grade_id === (int) $lesson->grade_id
                    && (int) $source->subject_id === (int) $lesson->subject_id && $source->topic === $lesson->topic) return;
                $source->fill([
                    'grade_id' => $lesson->grade_id, 'subject_id' => $lesson->subject_id, 'topic' => $lesson->topic,
                    'pdf_path' => $path, 'revision' => $source->revision + 1,
                    'status' => $path ? 'pending' : 'removed', 'source_sha256' => null,
                    'question_ids' => null, 'question_count' => 0, 'rejected_count' => 0, 'skipped_count' => 0,
                    'processed_at' => null, 'claimed_at' => null, 'next_attempt_at' => null,
                    'last_error' => null, 'attempts' => 0, 'requested_at' => now(),
                    'force_reprocess' => false,
                ])->save();
            });
        }
    }

    public function reconcile(array $lessonIds = []): void
    {
        Lesson::query()->when($lessonIds, fn ($query) => $query->whereIn('id', $lessonIds))->where(function ($query) {
            $query->whereNotNull('question_pdf_path')->orWhereNotNull('question_pdf_2_path')
                ->orWhereIn('id', LessonQuestionSource::query()->select('lesson_id'));
        })->chunkById(100, function ($lessons) {
            foreach ($lessons as $lesson) $this->synchronize($lesson);
        });
        // Query-builder bulk deletes/renames do not fire model events; reconcile them too.
        LessonQuestionSource::whereNotIn('lesson_id', Lesson::query()->select('id'))
            ->when($lessonIds, fn ($query) => $query->whereIn('lesson_id', $lessonIds))
            ->where('status', '!=', 'removed')->update([
                'status' => 'removed', 'pdf_path' => null, 'source_sha256' => null,
                'question_ids' => null, 'question_count' => 0, 'processed_at' => null,
                'revision' => DB::raw('revision + 1'), 'updated_at' => now(),
            ]);
    }

    public function exportWork(string $processor, int $limit = 100, array $lessonIds = []): array
    {
        $this->reconcile($lessonIds);
        // A parser update can recover incomplete sources. Complete, unchanged PDFs keep their review history.
        LessonQuestionSource::whereIn('status', ['processed', 'processed_with_issues'])
            ->when($lessonIds, fn ($query) => $query->whereIn('lesson_id', $lessonIds))
            ->where('question_count', '<', StarterQuestionReviewService::TARGET)
            ->where(function ($query) use ($processor) { $query->whereNull('processor_version')->orWhere('processor_version', '!=', $processor); })
            ->update(['status' => 'pending', 'question_ids' => null, 'question_count' => 0, 'processed_at' => null, 'updated_at' => now()]);

        return DB::transaction(function () use ($limit, $lessonIds) {
            $completed = $this->completedSourcesWithOldIssues($lessonIds);
            $jobs = LessonQuestionSource::when($lessonIds, fn ($query) => $query->whereIn('lesson_id', $lessonIds))->where(function ($query) use ($completed) {
                $query->where(function ($pending) {
                    $pending->where('status', 'pending')
                        ->orWhere(fn ($retry) => $retry->where('status', 'failed')->where('attempts', '<', config('question_bank.max_source_attempts'))->where('next_attempt_at', '<=', now()))
                        ->orWhere(fn ($stale) => $stale->where('status', 'processing')->where('claimed_at', '<', now()->subMinutes(10)));
                })->orWhere(fn ($removed) => $removed->whereNull('pdf_path')->where('status', 'removed')->whereNull('processed_at'))
                    ->orWhereIn('id', $completed);
            })
                ->orderByRaw('CASE WHEN CAST(topic AS SIGNED) > 0 THEN CAST(topic AS SIGNED) ELSE 9223372036854775807 END')
                ->orderBy('id')->limit(max(1, min(100, $limit)))->lockForUpdate()->get();
            foreach ($jobs as $source) $source->update(['status' => 'processing', 'claimed_at' => now(), 'attempts' => $source->attempts + 1]);
            $sources = LessonQuestionSource::whereNotNull('pdf_path')->where('status', '!=', 'removed')->orderBy('id')->get()
                ->sortBy(fn ($source) => TopicWorkOrder::number($source->topic))->values();
            $subjects = Subject::whereIn('id', $sources->pluck('subject_id')->unique())->pluck('name', 'id');
            $manifest = $sources->map(fn ($source) => [
                'lesson_id' => (int) $source->lesson_id, 'grade_id' => (int) $source->grade_id,
                'subject_id' => (int) $source->subject_id, 'topic' => $source->topic,
                'subject' => $subjects->get($source->subject_id),
                'slot' => $source->slot, 'local_pdf' => $source->pdf_path, 'force_reprocess' => (bool) $source->force_reprocess,
                'reconcile_starter_coverage' => in_array($source->id, $completed, true),
            ])->all();
            return ['jobs' => $jobs->map(fn ($source) => ['id' => $source->id, 'revision' => $source->revision, 'lesson_id' => (int) $source->lesson_id, 'slot' => $source->slot, 'action' => $source->pdf_path ? 'process' : 'remove'])->all(), 'manifest' => $manifest];
        });
    }

    private function completedSourcesWithOldIssues(array $lessonIds): array
    {
        if (!Schema::hasTable('question_reviews')) return [];
        // Older recovery imports could preserve the extraction report after reaching the starter target.
        $sources = LessonQuestionSource::whereIn('status', ['processed', 'processed_with_issues'])
            ->when($lessonIds, fn ($query) => $query->whereIn('lesson_id', $lessonIds))
            ->where('question_count', '>=', StarterQuestionReviewService::TARGET)
            ->where('force_reprocess', false)
            ->where(fn ($query) => $query->where('rejected_count', '>', 0)->orWhere('skipped_count', '>', 0))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($sources->isEmpty()) return [];

        $reviews = app(QuestionReviewService::class);
        $counts = $reviews->unresolvedExtractionCounts($sources->all());
        $sources = $sources->filter(fn ($source) => array_sum($counts[$source->id]) > 0);
        if ($sources->isEmpty()) return [];
        $current = $reviews->currentQuestions(sourceIds: $sources->keys()->all());
        $statuses = QuestionReview::whereIn('id', array_keys($current))->pluck('status', 'id');
        $positions = $blocked = [];
        foreach ($current as $id => $question) {
            foreach ($question['origins'] as $origin) {
                $sourceId = $origin['source_id'];
                $source = $sources->get($sourceId);
                if (!$source) continue;
                if (!in_array($statuses->get($id, 'pending'), ['pending', 'approved'], true)
                    || !in_array($id, $source->question_ids ?? [], true)) {
                    $blocked[$sourceId] = true;
                    continue;
                }
                $label = rtrim(preg_replace('/\s+/u', '', preg_replace('/^Question\s+/i', '', trim($origin['label']))), '.');
                if ($origin['page'] > 0 && $label !== '') $positions[$sourceId][$origin['page'].':'.$label] = $id;
            }
        }

        return $sources->keys()->filter(fn ($id) => !isset($blocked[$id])
            && count(array_unique($positions[$id] ?? [])) >= StarterQuestionReviewService::TARGET)->values()->all();
    }

    public function complete(array $result): string
    {
        $existing = LessonQuestionSource::find($result['id']);
        if (!$existing) return 'superseded';
        $lesson = Lesson::find($existing->lesson_id);
        if ($lesson) $this->synchronize($lesson);
        return DB::transaction(function () use ($result, $lesson) {
            $source = LessonQuestionSource::whereKey($result['id'])->lockForUpdate()->firstOrFail();
            if ($source->revision !== (int) $result['revision'] || $source->status !== 'processing') return 'superseded';
            if (($result['status'] ?? null) === 'removed' && !$source->pdf_path) {
                $source->update(['status' => 'removed', 'processed_at' => now(), 'question_ids' => null, 'question_count' => 0]);
                return 'removed';
            }
            if (($result['status'] ?? null) === 'failed') {
                $retry = $source->attempts < config('question_bank.max_source_attempts');
                $source->update(['status' => 'failed', 'last_error' => $retry ? 'Question extraction failed; awaiting a background retry.' : 'Question extraction failed after the retry limit. Manual attention is required.',
                    'next_attempt_at' => $retry ? now()->addMinutes(5 * max(1, $source->attempts)) : null]);
                return 'failed';
            }
            if (!$lesson) return 'superseded';
            if (!in_array($result['status'] ?? null, ['processed', 'processed_with_issues'], true)) throw new \InvalidArgumentException('Invalid source processing status.');
            $path = Storage::disk('local')->path($source->pdf_path);
            if (!is_file($path) || !hash_equals(hash_file('sha256', $path), (string) ($result['source_sha256'] ?? ''))) {
                $source->update(['status' => 'pending', 'revision' => $source->revision + 1, 'source_sha256' => null, 'question_ids' => null, 'question_count' => 0, 'processed_at' => null]);
                return 'superseded';
            }
            $ids = array_values(array_unique($result['question_ids'] ?? []));
            foreach ($ids as $id) if (!is_string($id) || !preg_match('/^[a-f0-9]{64}$/', $id)) throw new \InvalidArgumentException('Invalid question fingerprint.');
            $source->update([
                'status' => $result['status'], 'source_sha256' => $result['source_sha256'],
                'processor_version' => $result['processor_version'], 'question_ids' => $ids, 'question_count' => count($ids),
                'rejected_count' => (int) ($result['rejected_count'] ?? 0), 'skipped_count' => (int) ($result['skipped_count'] ?? 0),
                'processed_at' => now(), 'next_attempt_at' => null, 'last_error' => null,
                'force_reprocess' => false,
            ]);
            return $result['status'];
        });
    }
}
