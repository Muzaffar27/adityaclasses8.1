<?php

namespace App\Http\Controllers;

use App\Models\Grade;
use App\Models\Lesson;
use App\Models\QuestionCorrection;
use App\Models\Subject;
use App\Models\QuestionReview;
use App\Services\QuestionReviewService;
use App\Services\QuestionCorrectionService;
use App\Services\QuestionAnswerKeyService;
use App\Services\StarterQuestionReviewService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class QuestionReviewController extends Controller
{
    private const COUNTS_CACHE_KEY = 'question-review.badge-counts.v4';
    private const COUNTS_TTL_SECONDS = 30;

    private function authorizeStaff(Request $request): void
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);
        abort_unless(Schema::hasTable('question_reviews'), 503, 'Question review setup is pending.');
    }

    public function counts(Request $request, QuestionReviewService $service, StarterQuestionReviewService $starter)
    {
        $this->authorizeStaff($request);
        if ($request->boolean('refresh')) Cache::forget(self::COUNTS_CACHE_KEY);
        $counts = Cache::remember(self::COUNTS_CACHE_KEY, self::COUNTS_TTL_SECONDS, function () use ($service, $starter) {
            [$current, $sources] = $service->reviewCountSnapshot();
            $reviews = QuestionReview::whereIn('id', array_keys($current))->get(['id', 'status']);
            $corrections = $this->openCorrections();
            $shortlists = $starter->lessonShortlists($current, $reviews, $corrections, $sources);
            return $this->notificationCounts($shortlists, $this->reviewLessons()->get());
        });
        return response()->json(['notification_counts' => $counts]);
    }

    public function index(Request $request, QuestionReviewService $service)
    {
        $this->authorizeStaff($request);
        $filters = $request->validate(['grade_id' => 'nullable|integer', 'subject_id' => 'nullable|integer', 'lesson_id' => 'nullable|integer',
            'status' => 'nullable|in:pending,approved,reprocessing,all,rejected,skipped', 'page' => 'nullable|integer|min:1', 'review_scope' => 'nullable|in:all,starter',
            'topic' => 'nullable|string|max:255', 'starter_view' => 'nullable|in:overview,lesson', 'answer_review' => 'sometimes|boolean', 'full_lesson' => 'sometimes|boolean']);
        $starterView = $filters['starter_view'] ?? null;
        $overview = $starterView === 'overview';
        $lessonView = $starterView === 'lesson';
        $fullLesson = $lessonView && $request->boolean('full_lesson');
        $verified = ($filters['status'] ?? null) === 'approved';
        $answerReview = $verified && !$starterView && $request->boolean('answer_review');
        if ($starterView === 'lesson') $request->validate(['lesson_id' => 'required|integer|min:1']);
        if ($overview) {
            [$current, $currentSources] = $service->reviewCountSnapshot();
            $extractionIssues = [];
            $reviews = QuestionReview::whereIn('id', array_keys($current))->get(['id', 'grade_id', 'subject_id', 'origins', 'status']);
            $existingIds = $reviews->pluck('id')->flip();
            foreach ($current as $id => $question) {
                if (!$existingIds->has($id)) $reviews->push(new QuestionReview(['id' => $id, 'status' => 'pending']));
            }
        } elseif ($lessonView) {
            [$current, $extractionIssues, $currentSources] = $service->lessonReviewQueue((int) $filters['lesson_id'], $verified);
            $reviews = QuestionReview::whereIn('id', array_keys($current))->orderBy('created_at')->orderBy('id')->get();
            foreach ($reviews as $review) $review->origins = $current[$review->id]['origins'];
        } elseif ($answerReview) {
            $reviews = QuestionReview::where('status', 'approved')->orderBy('created_at')->orderBy('id')->get();
            $current = $service->currentQuestions(questionIds: $reviews->pluck('id')->all());
            $reviews = $reviews->filter(fn ($review) => isset($current[$review->id]));
            foreach ($reviews as $review) $review->origins = $current[$review->id]['origins'];
            $extractionIssues = $currentSources = [];
        } else {
            [$current, $extractionIssues, $currentSources] = $service->reviewQueue(synchronizeReviews: !$verified);
            $reviews = QuestionReview::orderBy('created_at')->orderBy('id')->get();
            if ($verified) {
                $existingIds = $reviews->pluck('id')->flip();
                foreach ($reviews as $review) {
                    if (isset($current[$review->id])) $review->origins = $current[$review->id]['origins'];
                }
                foreach ($current as $id => $question) {
                    if (!$existingIds->has($id)) $reviews->push(new QuestionReview($question + ['status' => 'pending']));
                }
            }
        }
        $matches = function ($grade, $subject, $origins) use ($filters) {
            if (!empty($filters['grade_id']) && (int) $grade !== (int) $filters['grade_id']) return false;
            if (!empty($filters['subject_id']) && (int) $subject !== (int) $filters['subject_id']) return false;
            if (!empty($filters['lesson_id']) && !in_array((int) $filters['lesson_id'], array_column($origins, 'lesson_id'), true)) return false;
            if (!empty($filters['topic']) && !in_array($filters['topic'], array_column($origins, 'topic'), true)) return false;
            return true;
        };
        $allIssues = collect($extractionIssues);
        $issues = $allIssues->filter(fn ($row) => $matches($row['grade_id'], $row['subject_id'], $row['origins']));
        $suggestedIssue = $lessonView ? ($issues->firstWhere('status', 'rejected')
            ?? $issues->first(fn ($issue) => $issue['coverage']['reason'] === 'no_exercise_heading'
                && $issue['coverage']['audit_hint'] === 'question_markers_found')
            ?? $issues->first(fn ($issue) => in_array($issue['coverage']['audit_hint'], ['question_markers_found', 'exercise_heading_found'], true))
            ?? $issues->first()) : null;
        $corrections = $answerReview ? [] : $this->openCorrections();
        $lessonOptions = $this->reviewLessons()->orderBy('title');
        $gradeOptions = Grade::select('id', 'name');
        $subjectOptions = Subject::select('id', 'name');
        $optionQuestions = $current;
        $answered = [];
        if ($answerReview) {
            $answered = app(QuestionAnswerKeyService::class)->approvedFor($current);
            $optionQuestions = array_diff_key($current, $answered);
            $pending = collect($optionQuestions);
            $lessonOptions->whereIn('id', $pending->pluck('origins')->collapse()->pluck('lesson_id')->unique());
            $gradeOptions->whereIn('id', $pending->pluck('grade_id')->unique());
            $subjectOptions->whereIn('id', $pending->pluck('subject_id')->unique());
        }
        $lessons = $lessonOptions->get();
        $starter = app(StarterQuestionReviewService::class);
        $selection = $starter->select($optionQuestions, $reviews, $lessons, $allIssues, $corrections, $currentSources);
        $shortlists = $answerReview ? [] : $starter->lessonShortlists($current, $reviews, $corrections, $currentSources);
        $lessonShortlist = $lessonView ? ($shortlists[$filters['lesson_id']] ?? []) : [];
        $draftIds = $lessonShortlist[$fullLesson ? 'all_draft_ids' : 'draft_ids'] ?? [];
        if ($draftIds) {
            $drafts = QuestionReview::whereIn('id', $draftIds)->where('status', 'needs_correction')->get();
            $reviews = $reviews->concat($drafts);
        }
        $needsRecovery = $lessonView && !$verified && ($fullLesson || ($shortlists[$filters['lesson_id']]['available'] ?? 0) < StarterQuestionReviewService::TARGET);
        $recovery = $needsRecovery ? $issues->map(fn ($issue) => [
            'id' => $issue['id'], 'kind' => $issue['status'], ...$issue['origins'][0], 'rect' => $issue['coverage']['rect'],
        ])->values() : [];
        if ($starterView) {
            $unresolvedCounts = $service->unresolvedExtractionCounts($currentSources);
            $issuesByLesson = collect($currentSources)->groupBy('lesson_id')
                ->map(fn ($sources) => $sources->sum(fn ($source) => array_sum($unresolvedCounts[$source->id])));
            foreach ($lessons as $lesson) {
                $lesson->setAttribute('approved_total', $shortlists[$lesson->id]['approved_total'] ?? 0);
                $lesson->setAttribute('pending_total', $shortlists[$lesson->id]['pending_total'] ?? 0);
                $lesson->setAttribute('extraction_issues', $issuesByLesson->get($lesson->id, 0));
                $lesson->setAttribute('starter_available', $shortlists[$lesson->id]['available'] ?? 0);
                $lesson->setAttribute('starter_approved', $shortlists[$lesson->id]['approved'] ?? 0);
                $lesson->title = html_entity_decode($lesson->title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
        $notificationCounts = $lessonView || $answerReview ? null : $this->notificationCounts($shortlists, $lessons);
        if ($notificationCounts !== null) Cache::put(self::COUNTS_CACHE_KEY, $notificationCounts, self::COUNTS_TTL_SECONDS);
        if ($overview) {
            return response()->json(['data' => [], 'total' => 0, 'last_page' => 1,
                'counts' => ['pending' => $selection['remaining'], 'approved' => $reviews->where('status', 'approved')->count(),
                    'corrections' => $corrections->count()],
                'notification_counts' => $notificationCounts, 'grades' => $gradeOptions->get(),
                'subjects' => $subjectOptions->get(), 'lessons' => $lessons, 'selection' => $selection]);
        }
        $rows = $reviews->filter(function ($row) use ($current, $matches, $draftIds) {
            if (!isset($current[$row->id]) && !in_array($row->id, $draftIds, true)
                && !in_array($row->status, ['reprocessing', 'needs_attention'], true)) return false;
            return $matches($row->grade_id, $row->subject_id, $row->origins);
        });
        $counts = ['pending' => $rows->whereIn('status', ['pending', 'review_again', 'needs_attention'])->count(),
            'approved' => $rows->where('status', 'approved')->count(), 'reprocessing' => $rows->where('status', 'reprocessing')->count(),
            'rejected' => $issues->where('status', 'rejected')->count(), 'skipped' => $issues->where('status', 'skipped')->count(),
            'corrections' => Schema::hasTable('question_corrections') ? \App\Models\QuestionCorrection::where('status', '!=', 'resolved')->count() : 0];
        $status = $filters['status'] ?? 'pending';
        $counts['library_pending'] = $counts['pending'];
        if (($filters['review_scope'] ?? 'all') === 'starter') {
            $counts['pending'] = $rows->whereIn('id', $selection['ids'])->count();
            if ($status === 'pending' && $starterView !== 'lesson') $rows = $rows->whereIn('id', $selection['ids']);
        }
        $coverage = in_array($status, ['rejected', 'skipped'], true);
        if ($coverage) $rows = $issues->where('status', $status);
        elseif ($starterView === 'lesson' && $status === 'pending') {
            $rows = $fullLesson
                ? $rows->whereIn('status', ['pending', 'review_again', 'needs_correction'])
                : $rows->whereIn('id', array_merge($lessonShortlist['ids'] ?? [], $draftIds));
            $rows = $rows->sortBy(fn ($row) => match ($row->status) {
                'pending', 'review_again' => 0,
                'needs_correction' => 1,
                default => 2,
            });
        }
        elseif ($status !== 'all') $rows = $rows->whereIn('status', $status === 'pending' ? ['pending', 'review_again', 'needs_attention'] : [$status]);
        $page = (int) ($filters['page'] ?? 1);
        $slice = $rows->values()->slice(($page - 1) * 20, 20);
        $total = $rows->count();
        if ($answerReview) {
            // Page by question position so approvals on earlier pages cannot shift later questions.
            $slice = $slice->reject(fn ($row) => isset($answered[$row->id]));
            $total -= count(array_intersect_key($answered, $rows->keyBy('id')->all()));
        }
        $items = $coverage ? $slice->values() : $slice->map(fn ($row) => [
            'id' => $row->id, 'grade_id' => $row->grade_id, 'subject_id' => $row->subject_id,
            'content' => $row->content, 'origins' => $row->origins, 'status' => $row->status,
            'revision' => $row->revision, 'review_cycles' => $row->review_cycles,
            'retry_outcome' => $row->retry_outcome, 'review_note' => $row->review_note,
            'current' => isset($current[$row->id]), 'approved_at' => $row->approved_at?->toIso8601String(),
        ])->values();
        return response()->json(['data' => $items, 'counts' => $counts, 'notification_counts' => $notificationCounts, 'total' => $total, 'page' => $page,
            'last_page' => max(1, (int) ceil($rows->count() / 20)), 'grades' => $gradeOptions->get(),
            'subjects' => $subjectOptions->get(), 'lessons' => $lessons, 'selection' => $selection,
            'lesson_sources' => array_values(array_map(fn ($source) => $source->only(['id', 'slot', 'revision']), $lessonView ? $currentSources : [])),
            'suggested_page' => $needsRecovery && $suggestedIssue ? ['id' => $suggestedIssue['id'], ...$suggestedIssue['origins'][0]] : null,
            'recovery_candidates' => $recovery]);
    }

    public function pdfs(Request $request, QuestionReviewService $service)
    {
        $this->authorizeStaff($request);
        $filters = $request->validate(['grade_id' => 'nullable|integer', 'subject_id' => 'nullable|integer', 'lesson_id' => 'nullable|integer', 'review_scope' => 'nullable|in:all,starter', 'topic' => 'nullable|string|max:255']);
        $starter = ($filters['review_scope'] ?? 'all') === 'starter';
        if ($starter) {
            [$current, , $currentSources] = $service->reviewQueue(withIssues: false);
            $reviews = QuestionReview::whereIn('id', array_keys($current))->get();
            $selection = app(StarterQuestionReviewService::class)->select($current, $reviews,
                corrections: $this->openCorrections(), currentSources: $currentSources);
            $pending = array_fill_keys($selection['ids'], true);
        } else {
            // A fast index only. Opening and approving a PDF both verify the actual file.
            [$current] = $service->reviewCountSnapshot();
            $selection = null;
            $pending = array_diff_key($current, QuestionReview::whereNotIn('status', ['pending','review_again'])->pluck('id')->flip()->all());
        }
        $sources = [];
        foreach ($current as $question) {
            if (!isset($pending[$question['id']])) continue;
            if (!empty($filters['grade_id']) && (int) $filters['grade_id'] !== (int) $question['grade_id']) continue;
            if (!empty($filters['subject_id']) && (int) $filters['subject_id'] !== (int) $question['subject_id']) continue;
            foreach ($question['origins'] as $origin) {
                if (!empty($filters['lesson_id']) && (int) $filters['lesson_id'] !== (int) $origin['lesson_id']) continue;
                if (!empty($filters['topic']) && $filters['topic'] !== $origin['topic']) continue;
                $id = $origin['source_id'];
                $sources[$id] ??= $origin + ['question_ids' => []];
                $sources[$id]['question_ids'][$question['id']] = true;
            }
        }
        return response()->json(['data' => array_values(array_map(function ($source) {
            $source['pending_count'] = count($source['question_ids']);
            unset($source['question_ids']);
            return $source;
        }, $sources)), 'selection' => $selection]);
    }

    public function pdf(Request $request, int $source, QuestionReviewService $service)
    {
        $this->authorizeStaff($request);
        return response()->json($service->pdfReview($source));
    }

    private function openCorrections(): Collection
    {
        return Schema::hasTable('question_corrections')
            ? QuestionCorrection::where('status', '!=', 'resolved')->get(['question_id', 'replacement_id', 'status', 'original', 'sources'])
            : collect();
    }

    private function reviewLessons(): Builder
    {
        return Lesson::where('is_active', true)->whereNotNull('topic')->whereRaw("TRIM(topic) <> ''")
            ->select(['id', 'title', 'grade_id', 'subject_id', 'topic', 'question_pdf_path', 'question_pdf_2_path']);
    }

    private function notificationCounts(array $shortlists, Collection $lessons): array
    {
        return [
            'pending_lessons' => $lessons->filter(function (Lesson $lesson) use ($shortlists) {
                $shortlist = $shortlists[$lesson->id] ?? null;
                return ($lesson->has_question_pdf || $lesson->has_question_pdf_2) && $shortlist
                    && $shortlist['available'] >= StarterQuestionReviewService::TARGET
                    && $shortlist['pending_total'] > 0;
            })->count(),
        ];
    }

    public function approvePdf(Request $request, int $source, QuestionReviewService $service)
    {
        $this->authorizeStaff($request);
        $input = $request->validate(['snapshot' => 'required|string|size:64', 'flagged' => 'present|array', 'sample_id' => 'sometimes|string|size:64',
            'flagged.*' => 'required|string|size:64|distinct', 'question_ids' => 'sometimes|array|max:5000', 'question_ids.*' => 'required|string|size:64|distinct']);
        return response()->json(['approved_count' => $service->approvePdf($source, $input['snapshot'], $input['flagged'], $request->user()->id, $input['question_ids'] ?? null, $input['sample_id'] ?? null)]);
    }

    public function diagram(Request $request, string $id, string $index, QuestionReviewService $service)
    {
        $this->authorizeStaff($request);
        abort_unless(preg_match('/^[a-f0-9]{64}$/', $id) && preg_match('/^\d{1,2}$/', $index), 404);
        $diagram = $service->reviewDiagram($id, (int) $index);
        abort_unless($diagram, 404);
        return response()->file(Storage::disk('local')->path($diagram['path']), [
            'Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function retryIssue(Request $request, string $id, QuestionReviewService $service)
    {
        $this->authorizeStaff($request);
        abort_unless(preg_match('/^[a-f0-9]{64}$/', $id), 404);
        $input = $request->validate(['revision' => 'required|integer|min:1']);
        return response()->json($service->retryExtractionIssue($id, $input['revision']), 202);
    }

    public function draftIssue(Request $request, string $id, QuestionCorrectionService $service)
    {
        $this->authorizeStaff($request);
        abort_unless(preg_match('/^[a-f0-9]{64}$/', $id), 404);
        $input = $request->validate(['revision' => 'required|integer|min:1', 'label' => 'nullable|string|max:80']);
        $issue = $service->draftFromExtractionIssue($id, $input['revision'], $request->user()->id, $input['label'] ?? null);
        return response()->json(['id' => $issue->question_id, 'status' => $issue->status]);
    }

    public function resolveIssue(Request $request, string $id, QuestionReviewService $service)
    {
        $this->authorizeStaff($request);
        abort_unless(preg_match('/^[a-f0-9]{64}$/', $id), 404);
        $input = $request->validate(['revision' => 'required|integer|min:1', 'reason' => 'required|string|max:1000',
            'recovered_question_id' => ['nullable', 'string', 'regex:/^[a-f0-9]{64}$/']]);
        $service->resolveExtractionIssue($id, $input['revision'], $request->user(), $input['reason'], $input['recovered_question_id'] ?? null);
        return response()->json(['id' => $id, 'status' => 'resolved']);
    }

    public function decide(Request $request, string $id, QuestionReviewService $service)
    {
        $this->authorizeStaff($request);
        abort_unless(preg_match('/^[a-f0-9]{64}$/', $id), 404);
        $input = $request->validate(['approved' => 'required|boolean', 'revision' => 'required|integer|min:1', 'note' => 'nullable|string|max:1000']);
        $review = $service->decide($id, $input['approved'], $input['revision'], $request->user()->id, $input['note'] ?? null);
        return response()->json(['id' => $review->id, 'status' => $review->status, 'revision' => $review->revision]);
    }
}
