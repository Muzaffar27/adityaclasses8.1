<?php

namespace App\Services;

use App\Models\TestPaper;
use Illuminate\Support\Facades\DB;

class ClassroomHelp
{
    public function __construct(private SavedTestPaperService $papers) {}

    public function summary(int $student, string $type, string $attempt)
    {
        return DB::table('class_question_activity as a')
            ->leftJoin('class_explanations as e', 'e.activity_id', '=', 'a.id')
            ->where(['a.student_id' => $student, 'a.type' => $type, 'a.attempt' => $attempt])
            ->where(fn ($q) => $q->whereNotNull('a.requested_at')->orWhereNotNull('e.id'))
            ->orderBy('e.id')->get(['a.number', 'a.requested_at', 'e.state', 'e.id'])
            ->map(fn ($item) => ['number' => $item->number, 'requested' => (bool) $item->requested_at,
                'state' => $item->state, 'id' => $item->id]);
    }

    // Select just the student's question and draft. Never serialize answer keys or marking snapshots.
    public function inspect(string $type, string $attempt, int $number): array
    {
        abort_if($number < 1, 404);
        if ($type === 'practice') {
            $test = DB::table('topic_practice_tests')->find($attempt);
            abort_unless($test, 404);
            $questions = array_values(json_decode($test->questions, true, flags: JSON_THROW_ON_ERROR));
            $question = $questions[$number - 1] ?? null;
            abort_unless($question, 404);
            $answer = json_decode($test->answers ?? '[]', true, flags: JSON_THROW_ON_ERROR)[$number - 1] ?? [];
            return [
                'student_id' => $test->student_id, 'active' => !$test->results,
                'topic' => DB::table('lessons')->where('id', $question['lesson'])->value('topic'),
                'content' => array_intersect_key($question['content'], array_flip(['text','instructions','math'])),
                'draft' => $this->draft($answer),
            ];
        }
        $paper = TestPaper::with(['batch:id,student_id', 'questions:id,paper_id,position,topic', 'attempt:id,paper_id'])
            ->whereNotIn('status', ['generated', 'available', 'cancelled'])->findOrFail($attempt);
        $question = $this->papers->questionsInDisplayOrder($paper)->get($number - 1);
        abort_unless($question, 404);
        $content = json_decode(DB::table('test_paper_questions')->where('id', $question->id)->value('content'), true, flags: JSON_THROW_ON_ERROR);
        $answer = (array) DB::table('test_paper_answers')->where('attempt_id', $paper->attempt->id)
            ->where('question_id', $question->id)->first();
        $answer['working_ink'] = json_decode($answer['working_ink'] ?? 'null', true, flags: JSON_THROW_ON_ERROR);
        return [
            'student_id' => $paper->batch->student_id, 'active' => $paper->status === 'started', 'topic' => $question->topic,
            'content' => array_intersect_key($content, array_flip(['text','instructions','math'])),
            'diagrams' => array_map(fn ($d) => "/test-papers/$attempt/diagrams/{$d['sha256']}", $content['diagrams'] ?? []),
            'draft' => $this->draft($answer),
        ];
    }

    private function draft(array $answer): array
    {
        return ['answer' => $answer['answer'] ?? '', 'working' => $answer['working'] ?? '',
            'working_ink' => $answer['working_ink'] ?? null];
    }

    public function board(object $row): array
    {
        $data = (array) $row;
        foreach (['snapshot','tutor_ink','student_ink'] as $key) {
            $data[$key] = json_decode($row->$key ?? '[]', true, flags: JSON_THROW_ON_ERROR);
        }
        return $data;
    }
}
