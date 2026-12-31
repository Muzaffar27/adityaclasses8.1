<?php

namespace App\Http\Controllers;

use App\Models\{LessonAccess, TestPaper, User};
use Illuminate\Database\Eloquent\Builder;
use App\Services\{SavedTestPaperService, TopicPracticeHistory};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TestPaperController extends Controller
{
    private const PRIVATE_HEADERS = ['Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache', 'Vary' => 'Authorization, Cookie'];

    public function index(Request $request, SavedTestPaperService $service)
    {
        $service->ensureReady();
        abort_unless(in_array($request->user()->role, ['student', 'tutor', 'admin'], true), 403);
        $input = $request->validate([
            'per_page' => 'sometimes|integer|min:1|max:20',
            'pending_only' => 'sometimes|boolean',
            'include_practice' => 'sometimes|boolean',
            'view' => 'sometimes|in:all,current,past',
            'subject' => 'sometimes|nullable|string|max:255',
        ]);
        $actor = $request->user();
        $owned = $this->ownedPapers($actor);
        $history = app(TopicPracticeHistory::class);
        $practice = $request->boolean('include_practice') && !$request->boolean('pending_only')
            && DB::getSchemaBuilder()->hasTable('topic_practice_tests') ? $history->completed($actor->id) : null;
        $currentStatuses = ['available', 'started'];
        $subjects = isset($input['view']) ? (clone $owned)->distinct()->orderBy('subject_name')->pluck('subject_name') : null;
        if ($subjects !== null && $practice) $subjects = $subjects->merge($history->subjects($practice))->unique()->sort()->values();
        $owned->when($input['subject'] ?? null, fn ($query, $subject) => $query->where('subject_name', $subject));
        if ($practice) $history->filterSubject($practice, $input['subject'] ?? null);
        $summary = null;
        if (isset($input['view'])) {
            $counts = (clone $owned)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
            $current = (int) $counts->only($currentStatuses)->sum();
            $practiceCount = $practice ? (clone $practice)->count() : 0;
            $all = (int) $counts->sum() + $practiceCount;
            $progress = (clone $owned)->join('test_paper_attempts as attempts', 'attempts.paper_id', '=', 'test_papers.id')
                ->whereIn('test_papers.status', ['submitted', 'awaiting_review', 'marked'])
                ->whereNotNull('attempts.submitted_at')
                ->selectRaw('COUNT(*) AS submitted, AVG(CASE WHEN test_papers.status = ? AND attempts.total_marks > 0 THEN 100.0 * attempts.score / attempts.total_marks END) AS average_score', ['marked'])
                ->selectRaw('AVG(CASE WHEN attempts.started_at IS NOT NULL THEN attempts.duration_seconds END) AS average_seconds, COUNT(CASE WHEN attempts.started_at IS NOT NULL THEN attempts.duration_seconds END) AS timed')
                ->first();
            $summary = [
                'all' => $all, 'current' => $current, 'past' => $all - $current,
                'submitted' => (int) $progress->submitted + $practiceCount,
                'practice_submitted' => $practiceCount,
                'average_score' => $progress->average_score === null ? null : (int) round((float) $progress->average_score),
                'average_seconds' => $progress->average_seconds === null ? null : (int) round((float) $progress->average_seconds),
                'timed' => (int) $progress->timed,
            ];
            if ($input['view'] === 'current') {
                $owned->whereIn('status', $currentStatuses);
                $practice = null;
            }
            if ($input['view'] === 'past') $owned->whereNotIn('status', $currentStatuses);
        }
        if ($practice) {
            $page = $this->combinedHistory($owned, $practice, $history, $service, $actor, $input['per_page'] ?? 20);
            if ($summary !== null) $page += ['summary'=>$summary, 'subjects'=>$subjects];
            return response()->json($page, 200, self::PRIVATE_HEADERS);
        }
        $query = $request->boolean('pending_only')
            ? $this->pendingPapers($actor)->orderBy('available_at')->orderBy('id')
            : $owned
                ->orderByRaw("CASE WHEN status IN ('available', 'started') THEN 0 ELSE 1 END")
                ->orderByRaw("CASE WHEN status IN ('available', 'started') THEN available_at END ASC")
                ->orderByDesc('created_at')->orderBy('id');
        $page = $query->with(['batch', 'attempt'])->paginate($input['per_page'] ?? 20);
        $result = ['data' => $page->map(fn ($paper) => $service->payload($paper, $actor, false)),
            'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()];
        if ($summary !== null) $result += ['summary' => $summary, 'subjects' => $subjects, 'total' => $page->total()];
        return response()->json($result, 200, self::PRIVATE_HEADERS);
    }

    private function combinedHistory(Builder $owned, \Illuminate\Database\Query\Builder $practice, TopicPracticeHistory $history,
        SavedTestPaperService $service, User $actor, int $perPage): array
    {
        $papers = (clone $owned)->selectRaw("test_papers.id AS id, 'paper' AS kind,
            CASE WHEN status IN ('available','started') THEN 0 ELSE 1 END AS priority,
            CASE WHEN status IN ('available','started') THEN available_at END AS due_at,
            created_at AS history_at")->toBase();
        $topicTests = (clone $practice)->selectRaw("practice.id AS id, 'practice' AS kind, 1 AS priority,
            NULL AS due_at, practice.updated_at AS history_at");
        $page = DB::query()->fromSub($papers->unionAll($topicTests),'test_history')
            ->orderBy('priority')->orderBy('due_at')->orderByDesc('history_at')->orderBy('id')->paginate($perPage);
        $paperIds = $page->getCollection()->where('kind','paper')->pluck('id')->all();
        $practiceIds = $page->getCollection()->where('kind','practice')->pluck('id')->all();
        $paperRows = (clone $owned)->whereIn('test_papers.id',$paperIds)->with(['batch','attempt'])->get()->keyBy('id');
        $practiceRows = $history->rows($practice,$practiceIds);
        $data = $page->getCollection()->map(fn ($row) => $row->kind === 'practice' ? ($practiceRows[$row->id] ?? null)
            : (isset($paperRows[$row->id]) ? $service->payload($paperRows[$row->id],$actor,false) : null))->filter()->values();
        return ['data'=>$data,'current_page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()];
    }

    public function store(Request $request, SavedTestPaperService $service)
    {
        $service->staff($request->user());
        $input = $request->validate(['student_id' => 'required|integer|exists:users,id', 'grade_id' => 'required|integer|exists:grades,id',
            'subject_id' => 'required|integer|exists:subjects,id', 'batch_key' => 'required|uuid',
            'purpose' => 'required|in:main,revision,follow_up', 'topics' => 'required|array|size:3', 'topics.*' => 'required|string|max:255|distinct:strict']);
        $paper = $service->assign($request->user(), $input);
        return response()->json($service->payload($paper, $request->user()), 200, self::PRIVATE_HEADERS);
    }

    public function adminIndex(Request $request, SavedTestPaperService $service)
    {
        $service->staff($request->user()); $service->ensureReady();
        $input = $request->validate([
            'student_id' => 'sometimes|integer|min:1',
            'grade' => 'sometimes|nullable|string|max:255',
            'subject' => 'sometimes|nullable|string|max:255',
            'topic' => 'sometimes|nullable|string|max:1000',
            'status' => 'sometimes|nullable|in:generated,available,started,submitted,awaiting_review,marked,cancelled',
        ]);
        $query = TestPaper::query()->when(isset($input['student_id']), fn ($q) => $q->whereHas('batch',
            fn ($b) => $b->where('student_id', $input['student_id'])));
        $filterOptions = isset($input['student_id']) ? (clone $query)->join('test_paper_questions as questions', 'questions.paper_id', '=', 'test_papers.id')
            ->select('test_papers.grade_name as grade', 'test_papers.subject_name as subject', 'questions.topic')->distinct()->toBase()->get() : [];
        $page = $query->when($input['grade'] ?? null, fn ($q, $grade) => $q->where('grade_name', $grade))
            ->when($input['subject'] ?? null, fn ($q, $subject) => $q->where('subject_name', $subject))
            ->when($input['topic'] ?? null, fn ($q, $topic) => $q->whereHas('questions', fn ($questions) => $questions->where('topic', $topic)))
            ->when($input['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->with(['batch', 'attempt'])->orderByDesc('created_at')->orderBy('id')->paginate(20);
        return response()->json([
            'student_name' => isset($input['student_id']) ? User::whereKey($input['student_id'])->value('name') : null,
            'filter_options' => $filterOptions,
            'total' => $page->total(),
            'data' => $page->map(fn ($paper) => $service->payload($paper, $request->user(), false)),
            'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()], 200, self::PRIVATE_HEADERS);
    }

    public function attention(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['student', 'tutor', 'admin'], true), 403);
        $empty = ['total' => 0, 'available_count' => 0, 'started_count' => 0, 'next' => null];
        foreach (['assessment_batches', 'test_papers', 'test_paper_attempts', 'test_paper_questions'] as $table) {
            if (!\Illuminate\Support\Facades\Schema::hasTable($table)) return response()->json($empty, 200, self::PRIVATE_HEADERS);
        }
        $papers = $this->pendingPapers($request->user());
        $counts = (clone $papers)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $next = $papers->orderBy('available_at')->orderBy('id')->first(['id', 'status', 'grade_name', 'subject_name']);
        $available = (int) ($counts['available'] ?? 0);
        $started = (int) ($counts['started'] ?? 0);
        return response()->json(['total' => $available + $started, 'available_count' => $available, 'started_count' => $started,
            'next' => $next ? ['id' => $next->id, 'status' => $next->status, 'grade' => $next->grade_name, 'subject' => $next->subject_name] : null],
            200, self::PRIVATE_HEADERS);
    }

    private function ownedPapers(User $actor): Builder
    {
        return TestPaper::whereHas('batch', fn ($batch) => $batch->where('student_id', $actor->id));
    }

    private function pendingPapers(User $actor): Builder
    {
        $papers = $this->ownedPapers($actor)->whereIn('status', ['available', 'started']);
        if ($actor->role !== 'student') return $papers;

        $access = LessonAccess::query()->selectRaw('1')->where('user_id', $actor->id)->active()
            ->whereColumn('lesson_access.grade_id', 'assessment_batches.grade_id')
            ->whereColumn('lesson_access.subject_id', 'assessment_batches.subject_id')->toBase();
        return $papers->where(fn ($query) => $query->where('status', 'started')
            ->orWhereHas('batch', fn ($batch) => $batch->whereExists($access)));
    }

    public function timing(Request $request, SavedTestPaperService $service)
    {
        $service->staff($request->user());
        $service->ensureReady();

        $courses = DB::table('test_paper_attempts as attempts')
            ->join('test_papers as papers', 'papers.id', '=', 'attempts.paper_id')
            ->join('assessment_batches as batches', 'batches.id', '=', 'papers.batch_id')
            ->join('users as students', 'students.id', '=', 'batches.student_id')
            ->join('grades', 'grades.id', '=', 'batches.grade_id')
            ->join('subjects', 'subjects.id', '=', 'batches.subject_id')
            ->where('students.role', 'student')
            ->whereIn('papers.status', ['submitted', 'awaiting_review', 'marked'])
            ->whereNotNull(['attempts.started_at', 'attempts.submitted_at', 'attempts.duration_seconds'])
            ->select('batches.grade_id', 'batches.subject_id', 'grades.name as grade', 'subjects.name as subject', 'papers.blueprint')
            ->selectRaw('COUNT(*) as submissions, AVG(attempts.duration_seconds) as average_seconds')
            ->groupBy('batches.grade_id', 'batches.subject_id', 'grades.name', 'subjects.name', 'papers.blueprint')
            ->orderBy('batches.grade_id')->orderBy('subjects.name')->orderBy('papers.blueprint')
            ->get()
            ->map(function ($course) {
                $course->submissions = (int) $course->submissions;
                $course->average_seconds = (int) round((float) $course->average_seconds);

                return $course;
            });

        return response()->json(['data' => $courses], 200, self::PRIVATE_HEADERS);
    }

    public function show(Request $request, string $paper, SavedTestPaperService $service, \App\Services\TestPaperResponseService $responses)
    {
        $record = $service->findFor($request->user(), $paper);
        $record = $responses->recheck($record, $request->user());
        return response()->json($service->payload($record, $request->user()), 200, self::PRIVATE_HEADERS);
    }

    public function start(Request $request, string $paper, SavedTestPaperService $service)
    {
        $record = $service->start($request->user(), $paper);
        return response()->json($service->payload($record, $request->user()), 200, self::PRIVATE_HEADERS);
    }

    public function saveAnswers(Request $request, string $paper, \App\Services\TestPaperResponseService $responses, SavedTestPaperService $service)
    {
        $input = $request->validate(['revision' => 'required|integer|min:0', 'answers' => 'required|array|min:1|max:15',
            'answers.*.number' => 'required|integer|between:1,15|distinct', 'answers.*.answer' => 'present|nullable|string|max:1000',
            'answers.*.working' => 'present|nullable|string|max:8000', 'answers.*.photo' => 'prohibited', 'answers.*.file' => 'prohibited',
            'answers.*.answer_ink' => 'prohibited',
            'answers.*.working_ink' => ['sometimes', 'nullable', new \App\Rules\Handwriting],
            'answers.*.attachments' => 'prohibited', 'photo' => 'prohibited', 'files' => 'prohibited']);
        $record = $responses->save($request->user(), $paper, $input['revision'], $input['answers']);
        return response()->json(['revision' => (int) \Illuminate\Support\Facades\DB::table('test_paper_response_versions')
            ->where('attempt_id', $record->attempt->id)->value('revision')], 200, self::PRIVATE_HEADERS);
    }

    public function submit(Request $request, string $paper, \App\Services\TestPaperResponseService $responses, SavedTestPaperService $service)
    {
        $input = $request->validate(['revision' => 'required|integer|min:0', 'confirm_incomplete' => 'sometimes|boolean']);
        $record = $responses->submit($request->user(), $paper, $input['revision'], (bool) ($input['confirm_incomplete'] ?? false));
        return response()->json($service->payload($record, $request->user()), 200, self::PRIVATE_HEADERS);
    }

    public function cancel(Request $request, string $paper, SavedTestPaperService $service)
    {
        $service->staff($request->user());
        $input = $request->validate(['reason' => 'required|string|min:3|max:1000']);
        $record = $service->cancel($request->user(), $paper, $input['reason']);
        return response()->json($service->payload($record, $request->user()), 200, self::PRIVATE_HEADERS);
    }

    public function replace(Request $request, string $paper, SavedTestPaperService $service)
    {
        $service->staff($request->user());
        $input = $request->validate(['request_key' => 'required|uuid', 'reason' => 'required|string|min:3|max:1000']);
        $record = $service->replace($request->user(), $paper, $input['request_key'], $input['reason']);
        return response()->json($service->payload($record, $request->user()), 200, self::PRIVATE_HEADERS);
    }

    public function diagram(Request $request, string $paper, string $hash, SavedTestPaperService $service)
    {
        $record = $service->findFor($request->user(), $paper);
        return response($service->diagram($record, $hash), 200, self::PRIVATE_HEADERS + ['Content-Type' => 'image/png', 'X-Content-Type-Options' => 'nosniff']);
    }
}
