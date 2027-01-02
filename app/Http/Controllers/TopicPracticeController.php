<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\Handwriting;
use App\Services\{ExactMathAnswerService, QuestionAnswerKeyService, TopicPractice};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TopicPracticeController extends Controller
{
    private function json(array $data)
    {
        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    public function lessons(Request $request, TopicPractice $practice, QuestionAnswerKeyService $keys)
    {
        $keys->authorize($request->user());
        return $this->json(['lessons' => $practice->lessonCounts()]);
    }

    public function review(Request $request, string $pool, TopicPractice $practice, QuestionAnswerKeyService $keys)
    {
        $keys->authorize($request->user());
        $rows = $practice->drafts($pool);
        if ($request->isMethod('post')) {
            $input = $request->validate(['ids' => 'required|array|min:1|max:'.TopicPractice::TARGET, 'ids.*' => 'string|distinct|size:64',
                'decision' => 'required|in:approved,rejected']);
            DB::transaction(function () use ($input, $rows, $pool, $request) {
                foreach ($input['ids'] as $id) {
                    $row = $rows[$id] ?? null;
                    abort_unless($row && $row['status'] === 'pending', 409, 'Refresh the draft list before reviewing.');
                    abort_if($input['decision'] === 'approved' && $row['validation']['status'] === 'invalid', 422, $row['validation']['reason']);
                    $inserted = DB::table('practice_variations')->insertOrIgnore([
                        'id' => $id, 'pool' => $pool, 'parent' => $row['parent'], 'key_version' => $row['key'],
                        'snapshot' => json_encode($row['snapshot'], JSON_THROW_ON_ERROR), 'status' => $input['decision'],
                        'reviewer' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    abort_unless($inserted, 409, 'This variation has already been reviewed.');
                }
            });
            return $this->json(['saved' => count($input['ids'])]);
        }
        return $this->json(['rows' => array_values($rows)]);
    }

    public function topics(Request $request, TopicPractice $practice)
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['student', 'tutor', 'admin'], true), 403);
        $scope = $request->validate(['grade_id' => 'required_with:subject_id|integer', 'subject_id' => 'required_with:grade_id|integer',
            'pool' => 'sometimes|string|regex:/^[a-f0-9]{64}$/']);
        $pools = isset($scope['grade_id'], $scope['subject_id'])
            ? \App\Models\Lesson::where('grade_id', $scope['grade_id'])->where('subject_id', $scope['subject_id'])
                ->where('is_active', true)->whereNotNull('topic')->distinct()->pluck('topic')
                ->map(fn ($topic) => TopicPractice::pool($scope['grade_id'], $scope['subject_id'], $topic))->all()
            : null;
        if (isset($scope['pool'])) {
            $pools = $pools === null ? [$scope['pool']] : array_intersect($pools, [$scope['pool']]);
        }
        return $this->json(['topics' => $practice->availableTopics($user, $pools)]);
    }

    private function practiceSize(array $items): int
    {
        return count($items) >= 10 ? 10 : 5;
    }

    public function start(Request $request, string $pool, TopicPractice $practice)
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['student', 'tutor', 'admin'], true), 403);
        return DB::transaction(function () use ($user, $pool, $practice) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $items = $practice->allowed($user, $pool)[$pool]['items'] ?? [];
            abort_if(count($items) < 5, 403, 'This topic is no longer available.');
            $history = DB::table('topic_practice_tests')->where('student_id', $user->id)->where('pool', $pool)
                ->orderByDesc('created_at')->orderByDesc('id')->cursor();
            $seen = [];
            foreach ($history as $past) {
                $questions = json_decode($past->questions, true);
                if (!$past->results) {
                    if (!array_diff_key($questions, $items)) return $this->payload($past);
                    continue;
                }
                foreach ($questions as $id => $_) $seen[$id] = ($seen[$id] ?? 0) + 1;
            }
            $user->requireGradeForNewTest();
            $ids = array_keys($items);
            // Prefer unused questions, then the least-used questions in subsequent rounds.
            // Once a round is exhausted, all equally used questions are shuffled again.
            shuffle($ids);
            usort($ids, fn ($a, $b) => ($seen[$a] ?? 0) <=> ($seen[$b] ?? 0));
            $questions = [];
            foreach (array_slice($ids, 0, $this->practiceSize($items)) as $id) $questions[$id] = $items[$id];
            $id = (string) Str::uuid();
            DB::table('topic_practice_tests')->insert(['id' => $id, 'student_id' => $user->id, 'pool' => $pool,
                'questions' => json_encode($questions, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
            return $this->payload(DB::table('topic_practice_tests')->find($id));
        });
    }

    private function payload(object $test)
    {
        $questions = array_values(json_decode($test->questions, true));
        $lesson = \App\Models\Lesson::find($questions[0]['lesson'] ?? null, ['grade_id', 'subject_id']);
        return $this->json(['id' => $test->id, 'revision' => $test->revision, 'questions' => array_column($questions, 'content'),
            'answers' => $test->answers ? json_decode($test->answers, true) : array_fill(0, count($questions), ['answer' => '', 'working' => '']),
            'results' => $test->results ? json_decode($test->results, true) : null,
            'pool' => $test->pool, 'topic_name' => $questions[0]['topic'] ?? 'Topic practice',
            'grade_id' => $lesson?->grade_id, 'subject_id' => $lesson?->subject_id]);
    }

    public function show(Request $request, string $id)
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['student', 'tutor', 'admin'], true), 403);
        $test = DB::table('topic_practice_tests')->where('student_id', $user->id)->where('id', $id)->whereNotNull('results')->first();
        abort_unless($test, 404);
        return $this->payload($test);
    }

    public function save(Request $request, string $id, TopicPractice $practice, ExactMathAnswerService $maths)
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['student', 'tutor', 'admin'], true), 403);
        $input = $request->validate(['revision' => 'required|integer|min:0', 'submit' => 'required|boolean',
            'confirm_incomplete' => 'sometimes|boolean',
            'answers' => 'required|array|min:5|max:10', 'answers.*' => 'array:answer,working,working_ink',
            'answers.*.answer' => 'present|nullable|string|max:1000', 'answers.*.working' => 'present|nullable|string|max:8000',
            'answers.*.working_ink' => ['sometimes', 'nullable', new Handwriting]]);
        abort_unless(array_is_list($input['answers']), 422);
        return DB::transaction(function () use ($user, $input, $id, $practice, $maths) {
            $test = DB::table('topic_practice_tests')->where('student_id', $user->id)->where('id', $id)->lockForUpdate()->first();
            abort_unless($test, 404);
            $questions = json_decode($test->questions, true);
            $practice->authorizeAttempt($user, $test->pool, reset($questions)['lesson']);
            abort_unless(count($input['answers']) === count($questions), 422, 'Answer every question in this test.');
            if ($test->results) return $this->payload($test);
            abort_unless($test->revision == $input['revision'], 409, 'This test changed in another tab. Reopen it before continuing.');
            $previousAnswers = $test->answers ? json_decode($test->answers, true, flags: JSON_THROW_ON_ERROR) : [];
            $answers = $results = [];
            foreach (array_values($questions) as $i => $question) {
                $response = $input['answers'][$i];
                $answer = (string) $response['answer'];
                $ink = array_key_exists('working_ink', $response) ? $response['working_ink'] : ($previousAnswers[$i]['working_ink'] ?? null);
                $answers[] = ['answer' => $answer, 'working' => (string) $response['working'],
                    'working_ink' => empty($ink['strokes']) && empty($ink['pages']) ? null : $ink];
                if (!$input['submit']) continue;
                if (!$maths->completeFinalAnswer($answer)) {
                    abort_unless($input['confirm_incomplete'] ?? false, 422, 'Confirm submission with unanswered questions.');
                    $correct = false;
                } elseif (in_array($question['form'], \App\Services\AutomaticAlgebraAnswer::FORMS, true)) {
                    $correct = $maths->matchesFinalAnswer($answer, ['final_answer' => $question['answer'],
                        'answer_form' => $question['form'], 'marking_method' => 'exact_symbolic']);
                } elseif (str_starts_with($question['rule'], 'factor_')) {
                    $correct = $maths->practiceTermMatches($answer, $question['answer']) === true;
                } else {
                    $correct = $maths->numericResponse($answer)
                        && $maths->matchesFinalAnswer($answer, ['final_answer' => $question['answer'], 'answer_form' => $question['form']]);
                }
                $results[] = $correct ? ['correct' => true] : ['correct' => false, 'answer' => $question['answer'], 'working' => $question['working']];
            }
            DB::table('topic_practice_tests')->where('id', $id)->update(['answers' => json_encode($answers, JSON_THROW_ON_ERROR),
                'results' => $results ? json_encode($results, JSON_THROW_ON_ERROR) : null, 'revision' => $test->revision + 1, 'updated_at' => now()]);
            return $this->payload(DB::table('topic_practice_tests')->find($id));
        });
    }
}
