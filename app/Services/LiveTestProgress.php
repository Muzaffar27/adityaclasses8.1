<?php

namespace App\Services;

use App\Models\TestPaper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class LiveTestProgress
{
    public function __construct(private SavedTestPaperService $papers, private ExactMathAnswerService $maths) {}

    private function key(int $student): string
    {
        return 'live-test:'.$student;
    }

    // Store only the visible display number. Scores, topics and answer counts never come from the client.
    public function record(int $student, string $type, string $id, int $question, bool $paused = false): bool
    {
        if (!DB::table('tutor_group_members')->where('student_id', $student)->exists()) return false;

        if ($type === 'paper') {
            $size = DB::table('test_papers as t')->join('assessment_batches as b', 'b.id', 't.batch_id')
                ->join('test_paper_questions as q', 'q.paper_id', 't.id')
                ->where('t.id', $id)->where('b.student_id', $student)->where('t.status', 'started')->count();
        } else {
            $questions = DB::table('topic_practice_tests')->where('id', $id)->where('student_id', $student)
                ->whereNull('results')->value('questions');
            $size = $questions ? count(json_decode($questions, true, flags: JSON_THROW_ON_ERROR)) : 0;
        }
        abort_unless($size, 404);
        abort_if($question > $size, 422);
        $key = $this->key($student);
        $now = now();
        $previous = Cache::get($key);
        $same = $previous && $previous['type'] === $type && $previous['id'] === $id;
        if ($paused && (!$same || $previous['question'] !== $question)) return true;
        $gap = $previous ? max(0, $now->timestamp - $previous['seen']) : 0;
        $continuing = $same && !($previous['paused'] ?? false) && $gap <= 18;
        $scope = ['student_id' => $student, 'type' => $type, 'attempt' => $id];
        DB::transaction(function () use ($scope, $question, $continuing, $previous, $gap, $now, $paused) {
            $query = DB::table('class_question_activity')->where($scope);
            if ($continuing && $gap) {
                (clone $query)->where('number', $previous['question'])->increment('seconds', $gap, ['updated_at' => $now]);
            }
            if (!$paused && (!$continuing || $previous['question'] !== $question)) {
                DB::table('class_question_activity')->insertOrIgnore($scope + [
                    'number' => $question, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $query->where('number', $question)->increment('visits', 1, ['updated_at' => $now]);
            }
        });
        Cache::put($key, compact('type', 'id', 'question', 'paused') + ['seen' => $now->timestamp], $now->copy()->addHours(4));
        return true;
    }

    public function roster(Collection $students, int $tutor): Collection
    {
        $keys = $students->mapWithKeys(fn ($s) => [$s->id => $this->key($s->id)]);
        $cached = Cache::many($keys->values()->all());
        $sessions = $keys->map(fn ($key) => $cached[$key] ?? null)->filter();
        $progress = $this->papers($sessions->where('type', 'paper')) + $this->practice($sessions->where('type', 'practice'));

        $activity = DB::table('class_question_activity as a')
            ->leftJoin('class_explanations as e', fn ($join) => $join->on('e.activity_id', '=', 'a.id')
                ->where('e.tutor_id', $tutor)->whereIn('e.state', ['invited','joined']))
            ->whereIn('a.attempt', $sessions->pluck('id'))->whereIn('a.student_id', $keys->keys())
            ->select('a.*', 'e.state as board_state')
            ->selectSub(DB::table('class_explanations as saved')->selectRaw('1')
                ->whereColumn('saved.activity_id', 'a.id')->where('saved.tutor_id', $tutor)
                ->where('saved.state', 'saved')->limit(1), 'help_saved')
            ->orderByDesc('e.id')->get()->groupBy('student_id');
        return $students->map(function ($student) use ($sessions, $progress, $activity) {
            $test = $progress[$student->id] ?? null;
            if ($test) {
                $session = $sessions[$student->id];
                $test['question'] = $session['question'];
                $test['id'] = $session['id'];
                $questions = $activity->get($student->id, collect())->where('attempt', $session['id'])->where('type', $session['type']);
                $board = $questions->firstWhere('board_state', 'joined') ?? $questions->firstWhere('board_state', 'invited');
                if ($board && $test['status'] !== 'submitted') {
                    $test['board'] = ['number' => $board->number, 'state' => $board->board_state];
                }
                $test['activity'] = $questions->mapWithKeys(fn ($row) => [$row->number => [
                        'seconds' => $row->seconds, 'visits' => $row->visits,
                        'help_saved' => (bool) $row->help_saved,
                        'waiting' => $row->requested_at ? max(0, now()->timestamp - \Illuminate\Support\Carbon::parse($row->requested_at)->timestamp) : null,
                    ]]);
                $test['seconds_ago'] = max(0, now()->timestamp - $session['seen']);
                if ($test['status'] === 'live' && (($session['paused'] ?? false) || $test['seconds_ago'] > 35)) $test['status'] = 'away';
            }
            return (array) $student + ['test' => $test];
        });
    }

    private function papers(Collection $sessions): array
    {
        if ($sessions->isEmpty()) return [];
        $papers = TestPaper::whereKey($sessions->pluck('id')->all())->where('status', '!=', 'cancelled')
            ->with(['batch:id,student_id', 'attempt:id,paper_id', 'questions:id,paper_id,position,topic'])->get();
        $answers = DB::table('test_paper_answers')->whereIn('attempt_id', $papers->pluck('attempt.id'))
            ->pluck('answer', 'question_id');
        $rows = [];
        foreach ($papers as $paper) {
            $student = $paper->batch->student_id;
            if (($sessions[$student]['id'] ?? null) !== $paper->id) continue;
            $questions = $this->papers->questionsInDisplayOrder($paper);
            $rows[$student] = [
                'type' => 'paper', 'subject' => $paper->subject_name,
                'topic' => $questions[$sessions[$student]['question'] - 1]->topic,
                'topics' => $questions->pluck('topic')->values()->all(),
                'status' => $paper->status === 'started' ? 'live' : 'submitted',
                'completed' => $questions->map(fn ($q) => $this->maths->completeFinalAnswer($answers->get($q->id) ?? ''))->all(),
            ];
        }
        return $rows;
    }

    private function practice(Collection $sessions): array
    {
        if ($sessions->isEmpty()) return [];
        $tests = DB::table('topic_practice_tests')->whereIn('id', $sessions->pluck('id'))
            ->get(['id', 'student_id', 'revision', 'results']);
        $rows = [];
        $lessons = [];
        // Practice drafts include ink. Read the full draft only when its revision changes.
        $keys = $tests->mapWithKeys(fn ($test) => [$test->id => "live-practice:$test->id:$test->revision"]);
        $summaries = Cache::many($keys->values()->all());
        $missing = $keys->filter(fn ($key) => !isset($summaries[$key]))->keys();
        if ($missing->isNotEmpty()) {
            foreach (DB::table('topic_practice_tests')->whereIn('id', $missing)->get(['id', 'revision', 'questions', 'answers']) as $draft) {
                $questions = json_decode($draft->questions, true, flags: JSON_THROW_ON_ERROR);
                $answers = json_decode($draft->answers ?? '[]', true, flags: JSON_THROW_ON_ERROR);
                $summary = [
                    'lesson' => reset($questions)['lesson'],
                    'completed' => array_map(fn ($i) => $this->maths->completeFinalAnswer($answers[$i]['answer'] ?? ''), range(0, count($questions) - 1)),
                ];
                $summaries[$keys[$draft->id]] = $summary;
                Cache::put("live-practice:$draft->id:$draft->revision", $summary, 60);
            }
        }
        foreach ($tests as $test) {
            if (($sessions[$test->student_id]['id'] ?? null) !== $test->id) continue;
            $summary = $summaries[$keys[$test->id]] ?? null;
            if (!$summary) continue;
            $lessons[$test->student_id] = $summary['lesson'];
            $rows[$test->student_id] = [
                'type' => 'practice', 'status' => $test->results ? 'submitted' : 'live', 'completed' => $summary['completed'],
            ];
        }
        $topics = DB::table('lessons as l')->join('subjects as s', 's.id', 'l.subject_id')
            ->whereIn('l.id', $lessons)->get(['l.id', 'l.topic', 's.name'])->keyBy('id');
        foreach ($lessons as $student => $id) {
            $rows[$student] += ['topic' => $topics[$id]->topic ?? 'Topic unavailable', 'subject' => $topics[$id]->name ?? 'Practice'];
        }
        return $rows;
    }
}
