<?php

namespace App\Http\Controllers;

use App\Models\Lesson;
use App\Models\LessonAccess;
use App\Models\LessonProgress;
use App\Models\TestPaper;
use App\Models\User;
use App\Services\ClassroomTopicAccess;
use App\Services\LessonProgressService;
use App\Services\StudentLearningActivityService;
use App\Services\TopicPaperResults;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

class StudentDashboardController extends Controller
{
    private const TOPIC_HISTORY_LIMIT = 5;

    public function show(Request $request, ClassroomTopicAccess $classroom): JsonResponse
    {
        $user = $request->user();

        abort_unless(in_array($user?->role, ['student', 'tutor', 'admin'], true), 403);

        $user->load('studentProfile.grade');

        $accesses = LessonAccess::with(['subject:id,name', 'grade:id,name'])
            ->latestActiveForUser($user->id)
            ->orderByDesc('updated_at')
            ->get();
        $restricted = $classroom->courseRestrictions($accesses);

        $lessonCounts = collect();

        if ($accesses->isNotEmpty()) {
            $lessons = Lesson::query()
                ->selectRaw('grade_id, subject_id, COUNT(*) as total')
                ->where('is_active', true);
            $classroom->limitToCourses($lessons, $accesses, $restricted);
            $lessonCounts = $lessons
                ->groupBy('grade_id', 'subject_id')
                ->get()
                ->keyBy(fn ($lesson) => $lesson->grade_id . ':' . $lesson->subject_id);
        }

        $courses = $accesses->map(function ($access) use ($lessonCounts) {
            $key = $access->grade_id . ':' . $access->subject_id;

            return [
                'id' => $access->id,
                'grade_id' => $access->grade_id,
                'subject_id' => $access->subject_id,
                'grade' => $access->grade?->name,
                'subject' => $access->subject?->name,
                'expires_at' => $access->expires_at,
                'lesson_count' => (int) ($lessonCounts->get($key)?->total ?? 0),
            ];
        })->values();

        $continueLearning = null;

        if ($accesses->isNotEmpty() && Schema::hasTable('lesson_progress')) {
            $progress = LessonProgress::with([
                'lesson:id,grade_id,subject_id,topic,title,vimeo_url,answer_vimeo_url,is_active',
                'lesson.grade:id,name',
                'lesson.subject:id,name',
            ])
                ->where('user_id', $user->id)
                ->whereIn('video_type', ['lesson', 'answer'])
                ->whereNull('completed_at')
                ->whereHas('lesson', function ($query) use ($classroom, $accesses, $restricted) {
                    $classroom->limitToCourses($query->where('is_active', true), $accesses, $restricted);
                })
                ->latest('last_viewed_at')
                ->get()
                ->first(fn (LessonProgress $row) => app(LessonProgressService::class)->matchesCurrentSource($row));

            if ($progress?->lesson) {
                $duration = (int) ($progress->duration_seconds ?? 0);
                $position = (int) $progress->position_seconds;

                $continueLearning = [
                    'lesson_id' => $progress->lesson->id,
                    'grade_id' => $progress->lesson->grade_id,
                    'subject_id' => $progress->lesson->subject_id,
                    'grade' => $progress->lesson->grade?->name,
                    'subject' => $progress->lesson->subject?->name,
                    'topic' => $progress->lesson->topic,
                    'title' => $progress->lesson->title,
                    'video_type' => $progress->video_type,
                    'position_seconds' => $position,
                    'duration_seconds' => $duration ?: null,
                    'progress_percent' => $duration > 0 ? min(100, (int) round(($position / $duration) * 100)) : 0,
                ];
            }
        }

        $assessment = $this->assessmentSummary($user->id);

        return response()->json([
            'student' => [
                'name' => $user->name,
                'grade_id' => $user->studentProfile?->grade_id,
                'grade' => $user->studentProfile?->grade?->name,
                'is_preview' => $user->role !== 'student',
            ],
            'stats' => [
                'active_courses' => $courses->count(),
                'available_lessons' => $courses->sum('lesson_count'),
                'tests_attempted' => $assessment['submitted'],
                'average_score' => $assessment['average_score'],
            ],
            'topic_performance' => $assessment['courses'],
            'courses' => $courses,
            'continue_learning' => $continueLearning,
            'recent_activity' => Schema::hasTable('lesson_progress')
                ? app(LessonProgressService::class)->recentActivity($user->id, $accesses, $restricted) : [],
            'recent_results' => [],
            'learning_activity' => app(StudentLearningActivityService::class)->summary($user->id),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function assessmentStudents(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);

        $paperTopics = collect();
        if (Schema::hasTable('assessment_batches') && Schema::hasTable('test_papers') && Schema::hasTable('test_paper_questions')) {
            $paperTopics = DB::table('assessment_batches as batches')
                ->join('test_papers as papers', 'papers.batch_id', '=', 'batches.id')
                ->join('test_paper_questions as questions', 'questions.paper_id', '=', 'papers.id')
                ->select('batches.student_id', 'papers.grade_name as grade', 'papers.subject_name as subject', 'questions.topic')
                ->distinct()->get()->groupBy('student_id');
        }

        $students = User::whereIn('role', ['student', 'tutor', 'admin'])->select(['id', 'name', 'email', 'role'])
            ->with('studentProfile.grade:id,name')->orderBy('name')->orderBy('id')->get()
            ->map(fn ($student) => [
                'id' => $student->id,
                'name' => $student->name,
                'email' => $student->email,
                'role' => $student->role,
                'grade' => $student->studentProfile?->grade?->name,
                'paper_topics' => $paperTopics->get($student->id, collect())->map(fn ($row) => [
                    'grade' => $row->grade, 'subject' => $row->subject, 'topic' => $row->topic,
                ])->values(),
            ]);

        return response()->json($students, 200, ['Cache-Control' => 'private, no-store']);
    }

    public function assessmentPerformance(Request $request, int $student): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['tutor', 'admin'], true), 403);
        User::whereIn('role', ['student', 'tutor', 'admin'])->findOrFail($student);

        $filters = $request->validate([
            'grade' => 'sometimes|nullable|string|max:255',
            'subject' => 'sometimes|nullable|string|max:255',
            'topic' => 'sometimes|nullable|string|max:1000',
        ]);

        return response()->json($this->assessmentSummary($student, $filters), 200, ['Cache-Control' => 'private, no-store']);
    }

    private function assessmentSummary(int $studentId, array $filters = []): array
    {
        $empty = ['submitted' => 0, 'average_score' => null, 'courses' => []];
        foreach (['assessment_batches', 'test_papers', 'test_paper_attempts'] as $table) {
            if (!Schema::hasTable($table)) return $empty;
        }

        $papers = TestPaper::whereHas('batch', fn ($batch) => $batch->where('student_id', $studentId));
        $papers->when($filters['grade'] ?? null, fn ($query, $grade) => $query->where('test_papers.grade_name', $grade))
            ->when($filters['subject'] ?? null, fn ($query, $subject) => $query->where('test_papers.subject_name', $subject));
        $topicFilter = $filters['topic'] ?? null;
        if ($topicFilter) {
            if (!Schema::hasTable('test_paper_questions')) return $empty;
            $papers->whereHas('questions', fn ($query) => $query->where('topic', $topicFilter));
        }
        $totals = (clone $papers)->join('test_paper_attempts as attempts', 'attempts.paper_id', '=', 'test_papers.id')
            ->whereNotNull('attempts.submitted_at')
            ->selectRaw('COUNT(*) AS submitted, AVG(CASE WHEN test_papers.status = ? AND attempts.total_marks > 0 THEN 100.0 * attempts.score / attempts.total_marks END) AS average_score', ['marked'])
            ->first();

        $courses = [];
        if (Schema::hasTable('test_paper_questions') && Schema::hasColumn('test_paper_attempts', 'marking_results')) {
            $papers->where('status', 'marked')->whereHas('attempt', fn ($attempt) => $attempt->whereNotNull(['submitted_at', 'marking_results']))
                ->with(['batch:id,grade_id,subject_id', 'attempt:id,paper_id,submitted_at,marking_results', 'questions:id,paper_id,position,topic'])
                ->chunkById(100, function ($papers) use (&$courses, $topicFilter) {
                    foreach ($papers as $paper) {
                        $key = $paper->batch->grade_id . ':' . $paper->batch->subject_id;
                        $courses[$key] ??= ['id' => $key, 'grade' => $paper->grade_name, 'subject' => $paper->subject_name, 'topics' => []];
                        foreach (TopicPaperResults::counts($paper->questions, $paper->attempt->marking_results) as $topic => $result) {
                            if ($topicFilter && (string) $topic !== $topicFilter) continue;
                            $courses[$key]['topics'][$topic] ??= ['topic' => $topic, 'correct' => 0, 'total' => 0, 'recent' => []];
                            $stats = &$courses[$key]['topics'][$topic];
                            $stats['total'] += $result['total'];
                            $stats['correct'] += $result['correct'];
                            $stats['recent'][] = $result + ['submitted_at' => $paper->attempt->submitted_at->toISOString(), 'paper_id' => $paper->id];
                            usort($stats['recent'], fn ($a, $b) => [$b['submitted_at'], $b['paper_id']] <=> [$a['submitted_at'], $a['paper_id']]);
                            $stats['recent'] = array_slice($stats['recent'], 0, self::TOPIC_HISTORY_LIMIT);
                            unset($stats);
                        }
                    }
                });
        }

        foreach ($courses as &$course) {
            usort($course['topics'], fn ($a, $b) => ($a['recent'][0]['correct'] * $b['recent'][0]['total'] <=> $b['recent'][0]['correct'] * $a['recent'][0]['total'])
                ?: strnatcasecmp($a['topic'], $b['topic']));
            foreach ($course['topics'] as &$topic) {
                $topic['recent'] = array_map(fn ($result) => [
                    'correct' => $result['correct'], 'total' => $result['total'], 'submitted_at' => $result['submitted_at'],
                ], array_reverse($topic['recent']));
            }
            unset($topic);
        }
        unset($course);

        return [
            'submitted' => (int) $totals->submitted,
            'average_score' => $totals->average_score === null ? null : (int) round($totals->average_score),
            'courses' => array_values(array_filter($courses, fn ($course) => $course['topics'])),
        ];
    }
}
