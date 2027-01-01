<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Completed topic practice belongs to the learner's test history, independent of issued papers. */
class TopicPracticeHistory
{
    public function completed(int $studentId): Builder
    {
        // Practice snapshots are objects keyed by variation ID. Each item retains its source lesson.
        $lesson = DB::connection()->getDriverName() === 'sqlite'
            ? "(SELECT json_extract(item.value, '$.lesson') FROM json_each(practice.questions) AS item LIMIT 1)"
            : "JSON_UNQUOTE(JSON_EXTRACT(practice.questions, CONCAT('$.\"', JSON_UNQUOTE(JSON_EXTRACT(JSON_KEYS(practice.questions), '$[0]')), '\".lesson')))";

        return DB::table('topic_practice_tests as practice')
            ->leftJoin('lessons as practice_lesson', 'practice_lesson.id', '=', DB::raw($lesson))
            ->leftJoin('grades as practice_grade', 'practice_grade.id', '=', 'practice_lesson.grade_id')
            ->leftJoin('subjects as practice_subject', 'practice_subject.id', '=', 'practice_lesson.subject_id')
            ->where('practice.student_id', $studentId)->whereNotNull('practice.results');
    }

    public function filterSubject(Builder $query, ?string $subject): void
    {
        if ($subject) $query->whereRaw("COALESCE(practice_subject.name, 'Topic practice') = ?", [$subject]);
    }

    public function subjects(Builder $query): array
    {
        return (clone $query)->selectRaw("DISTINCT COALESCE(practice_subject.name, 'Topic practice') AS subject")->pluck('subject')->all();
    }

    public function rows(Builder $query, array $ids): array
    {
        return (clone $query)->whereIn('practice.id', $ids)->get(['practice.*', 'practice_grade.name as grade', 'practice_subject.name as subject'])->mapWithKeys(function ($test) {
            $questions = array_values(json_decode($test->questions, true, flags: JSON_THROW_ON_ERROR));
            $results = json_decode($test->results, true, flags: JSON_THROW_ON_ERROR);
            $score = count(array_filter($results, fn ($result) => ($result['correct'] ?? false) === true));
            $topic = $questions[0]['topic'] ?? 'Topic practice';

            return [$test->id => [
                'id' => $test->id, 'kind' => 'practice', 'purpose' => 'topic_practice', 'status' => 'marked',
                'grade' => $test->grade ?? '', 'subject' => $test->subject ?? 'Topic practice', 'topics' => [$topic],
                'version' => 1, 'created_at' => $test->created_at,
                'attempt' => ['started_at' => $test->created_at, 'submitted_at' => $test->updated_at,
                    'score' => $score, 'total_marks' => count($questions), 'duration_seconds' => null],
            ]];
        })->all();
    }

}
