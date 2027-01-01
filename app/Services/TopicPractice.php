<?php

namespace App\Services;

use App\Models\{Lesson, LessonQuestionSource, QuestionReview, User};
use Illuminate\Support\Facades\DB;

class TopicPractice
{
    public const TARGET = 30;
    private const CANDIDATES = self::TARGET * 2;

    public function __construct(private GenerationReport $report, private QuestionReviewService $reviews,
        private QuestionAnswerKeyService $keys, private ExactMathAnswerService $maths, private ClassroomTopicAccess $access,
        private IndependentTopicPractice $independent, private PracticeQuestionValidation $validation) {}

    public static function pool(int $grade, int $subject, string $topic): string
    {
        return hash('sha256', "$grade:$subject:$topic");
    }

    private function fingerprint(array $content, string $rule): string
    {
        if (str_starts_with($rule, 'factor_')) {
            $terms = preg_split('/\s+and\s+|\s*,\s*/i', trim($content['text']));
        } elseif (!in_array($rule, ['fractions','hcf','lcm'], true)) {
            return $rule.':'.$this->keys->contentHash($content['math'] ?? $content);
        } elseif ($rule === 'fractions') {
            $nodes = $content['math']['children'];
            $terms = array_map(fn ($f) => $f['numerator']['value'].'/'.$f['denominator']['value'], [$nodes[0], $nodes[2]]);
        } else {
            preg_match_all('/\d+/', $content['text'], $matches);
            $terms = $matches[0];
        }
        sort($terms);
        return $rule.':'.implode('+', $terms);
    }

    // The tile list uses source metadata only. Revalidate the selected topic's files on open and decision.
    private function groups(?string $only = null): array
    {
        $groups = [];
        $sources = null;
        if ($only !== null) {
            $sources = LessonQuestionSource::get(['id','grade_id','subject_id','topic'])
                ->filter(fn ($s) => self::pool($s->grade_id, $s->subject_id, (string) $s->topic) === $only)
                ->pluck('id')->all();
        }
        $questions = $this->reviews->currentQuestions(sourceIds: $sources, verifyFiles: $only !== null);
        foreach ($questions as $id => $q) {
            foreach ($q['origins'] as $origin) {
                $topic = $origin['topic'];
                if (!$topic) continue;
                $pool = self::pool($q['grade_id'], $q['subject_id'], $topic);
                if ($only !== null && $pool !== $only) continue;
                $groups[$pool][$id] ??= $q + ['topic' => $topic, 'lesson' => $origin['lesson_id']];
            }
        }
        return $groups;
    }

    public function lessonCounts(): array
    {
        $groups = $this->groups();
        $independent = $this->independent->pools();
        foreach ($independent as $pool => $entry) $groups[$pool] ??= [];
        $all = [];
        foreach ($groups as $group) $all += $group;
        $approved = $this->approved($all);
        $keys = $this->keys->approvedFor($approved);
        $saved = DB::table('practice_variations')->get()->groupBy('pool');
        $lessons = [];
        foreach ($groups as $pool => $group) {
            $questions = array_intersect_key($group, $approved, $keys);
            $records = ($saved[$pool] ?? collect())->keyBy('id');
            foreach ($this->withIndependent($pool, $this->buildRows($pool, $questions, $keys, $records), $records, $independent[$pool] ?? null) as $row) {
                $lesson = $row['snapshot']['lesson'];
                $lessons[$lesson] ??= ['pool' => $pool, 'pending' => 0, 'approved' => 0];
                $lessons[$lesson][$row['status']]++;
            }
        }
        return $lessons;
    }

    // A reviewed source and its approved answer are prerequisites for generated practice.
    public function publishFor(string $questionId): int
    {
        if (!DB::getSchemaBuilder()->hasTable('practice_variations')) return 0;
        $parent = $this->reviews->currentQuestions(questionIds: [$questionId])[$questionId] ?? null;
        if (!$parent || !empty($parent['content']['diagrams'])) return 0;
        $pools = [];
        foreach ($parent['origins'] as $origin) {
            if ($origin['topic']) $pools[self::pool($parent['grade_id'], $parent['subject_id'], $origin['topic'])] = true;
        }
        $count = 0;
        foreach (array_keys($pools) as $pool) $count += $this->publishPool($pool);
        return $count;
    }

    public function publishPool(string $pool): int
    {
        return DB::transaction(function () use ($pool) {
            // Serialize concurrent approvals for the same topic and recheck the current key versions.
            $ids = array_keys($this->groups($pool)[$pool] ?? []);
            QuestionReview::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $added = 0;
            $rows = $this->drafts($pool);
            $reviewers = \App\Models\QuestionAnswerKey::whereIn('id', array_column($rows, 'key'))
                ->where('status', 'approved')->pluck('approved_by', 'id');
            foreach ($rows as $row) {
                $independent = $row['key'] === IndependentTopicPractice::VERSION;
                $reviewer = $independent ? 0 : ($reviewers[$row['key']] ?? null);
                if ($reviewer === null) continue;
                if ($row['status'] !== 'pending' || !empty($row['snapshot']['content']['diagrams'])) continue;
                if (!in_array($row['validation']['status'], ['verified', 'option_consistent', 'source_validated'], true)) continue;
                $snapshot = $row['snapshot'] + ['auto_approved' => true];
                $added += DB::table('practice_variations')->insertOrIgnore([
                    'id' => $row['id'], 'pool' => $pool, 'parent' => $row['parent'], 'key_version' => $row['key'],
                    'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'status' => 'approved',
                    'reviewer' => $reviewer, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            return $added;
        }, 3);
    }

    public function drafts(string $pool): array
    {
        $group = $this->groups($pool)[$pool] ?? [];
        $questions = $this->approved($group);
        $keys = $this->keys->approvedFor($questions);
        $saved = DB::table('practice_variations')->where('pool', $pool)->get()->keyBy('id');
        $rows = $this->buildRows($pool, array_intersect_key($questions, $keys), $keys, $saved);
        $rows = $this->withIndependent($pool, $rows, $saved, $this->independent->pools()[$pool] ?? null);
        foreach ($rows as &$row) {
            $row['validation'] = $this->validation->inspect($row['snapshot']);
        }
        unset($row);
        return $rows;
    }

    private function withIndependent(string $pool, array $rows, $saved, ?array $entry): array
    {
        if (!$entry) return $rows;
        $candidates = $this->independent->rows($pool, $entry);
        $approved = array_filter($rows, fn ($row) => $row['status'] === 'approved');
        $pending = array_diff_key($rows, $approved);
        foreach ($candidates as $id => $row) {
            $record = $saved->get($id);
            if (!$record) continue;
            unset($candidates[$id]);
            if ($record->status !== 'approved' || $record->parent !== $row['parent'] || $record->key_version !== $row['key']) continue;
            $snapshot = json_decode($record->snapshot, true, 512, JSON_THROW_ON_ERROR);
            if (array_diff_key($snapshot, ['auto_approved' => true]) != $row['snapshot']) continue;
            $approved[$id] = array_replace($row, ['status' => 'approved', 'snapshot' => $snapshot]);
        }
        $seen = [];
        foreach ($approved as $row) $seen[$this->keys->contentHash($row['snapshot']['content'])] = true;
        $available = [];
        foreach ($pending + $candidates as $id => $row) {
            $fingerprint = $this->keys->contentHash($row['snapshot']['content']);
            if (isset($seen[$fingerprint])) continue;
            $seen[$fingerprint] = true;
            $available[$id] = $row;
        }
        return $approved + array_slice($available, 0, max(0, self::TARGET - count($approved)), true);
    }

    private function buildRows(string $pool, array $questions, array $keys, $saved): array
    {
        ksort($questions);
        $seen = $queues = $rules = [];
        foreach ($questions as $parent => $q) {
            $content = $q['content'];
            $check = $this->report->inspect($content, $keys[$parent]->answer ?? null);
            $rule = $check['rule'];
            if (!$rule) continue;
            $seen[$this->fingerprint($content, $rule)] = true;
            if ($check['status'] !== 'ready') continue;
            $rules[$parent] = $rule;
            $queues[$parent] = $this->report->samples($content, $rule, range(2, self::CANDIDATES + 1));
        }
        $rows = [];
        // Keep earlier approvals visible even when a newly added source changes the order.
        foreach ($saved as $id => $record) {
            $parent = $record->parent;
            if (!isset($rules[$parent]) || (string) $keys[$parent]->id !== $record->key_version) continue;
            $snapshot = json_decode($record->snapshot, true, 512, JSON_THROW_ON_ERROR);
            if ($snapshot['lesson'] !== $questions[$parent]['lesson']) continue;
            $seen[$this->fingerprint($snapshot['content'], $snapshot['rule'])] = true;
            if ($record->status === 'approved') {
                $rows[$id] = compact('id','parent','snapshot') + ['key' => $record->key_version, 'status' => 'approved'];
            }
        }
        $available = count($rows);
        for ($i = 0; $i < self::CANDIDATES && $available < self::TARGET; $i++) {
            foreach ($queues as $parent => $queue) {
                if (!isset($queue[$i])) continue;
                $q = $questions[$parent];
                $sample = $queue[$i];
                $rule = $rules[$parent];
                $fingerprint = $this->fingerprint($sample['content'], $rule);
                if (isset($seen[$fingerprint])) continue;
                $seen[$fingerprint] = true;
                $snapshot = $sample + ['lesson' => $q['lesson'], 'topic' => $q['topic'], 'rule' => $rule, 'version' => 1];
                $key = $keys[$parent]->id;
                $id = hash('sha256', json_encode([$pool, $parent, $key, $snapshot], JSON_THROW_ON_ERROR));
                $status = 'pending';
                $rows[$id] = compact('id','parent','key','snapshot','status');
                if (++$available === self::TARGET) break;
            }
        }
        return $rows;
    }

    private function approved(array $questions): array
    {
        $rows = QuestionReview::whereIn('id', array_keys($questions))->where('status','approved')->get()->keyBy('id');
        return array_filter($questions, fn ($q) => isset($rows[$q['id']])
            && $rows[$q['id']]->grade_id == $q['grade_id'] && $rows[$q['id']]->subject_id == $q['subject_id']);
    }

    public function authorizeAttempt(User $user, string $pool, int $lessonId): void
    {
        $lesson = Lesson::where('is_active', true)->findOrFail($lessonId);
        abort_unless(self::pool($lesson->grade_id, $lesson->subject_id, $lesson->topic ?? '') === $pool
            && $this->mayPractise($user, $lesson), 403);
    }

    private function mayPractise(User $user, Lesson $lesson): bool
    {
        return in_array($user->role, ['tutor', 'admin'], true)
            || ($user->role === 'student' && $this->access->allowsLesson($user->id, $lesson));
    }

    public function availableTopics(User $user, ?array $pools = null): array
    {
        if (!DB::getSchemaBuilder()->hasTable('practice_variations') || !DB::getSchemaBuilder()->hasTable('topic_practice_tests')) return [];

        // A pool with fewer than five published records cannot provide a practice test.
        $candidates = DB::table('practice_variations')->where('status', 'approved')
            ->when($pools !== null, fn ($query) => $query->whereIn('pool', $pools))
            ->groupBy('pool')->havingRaw('COUNT(*) >= 5')->pluck('pool')->all();
        if (!$candidates) return [];

        $groups = $this->allowed($user, pools: $candidates, verifyFiles: false);
        $drafts = DB::table('topic_practice_tests')->where('student_id', $user->id)
            ->whereIn('pool', array_keys($groups))->whereNull('results')
            ->orderByDesc('created_at')->orderByDesc('id')->get(['pool', 'questions'])->groupBy('pool');
        $completed = DB::table('topic_practice_tests')->where('student_id', $user->id)
            ->whereIn('pool', array_keys($groups))->whereNotNull('results')->distinct()->pluck('pool')->flip();
        $topics = [];
        foreach ($groups as $pool => $group) {
            $items = $group['items'];
            if (count($items) < 5) continue;
            $size = count($items) >= 10 ? 10 : 5;
            $resume = false;
            foreach ($drafts[$pool] ?? [] as $draft) {
                $questions = json_decode($draft->questions, true);
                if (!array_diff_key($questions, $items)) {
                    $size = count($questions);
                    $resume = true;
                    break;
                }
            }
            unset($group['items']);
            $topics[] = ['id' => $pool, 'size' => $size, 'resume' => $resume, 'completed' => $completed->has($pool)] + $group;
        }
        return $topics;
    }

    public function allowed(User $user, ?string $pool = null, ?array $pools = null, bool $verifyFiles = true): array
    {
        return $this->eligibleItems($user, $pool, $pools, $verifyFiles);
    }

    /** Internal paper generation uses the same published, current variation catalog. */
    public function officialItems(int $grade, int $subject, array $topics): array
    {
        if (!$topics || !DB::getSchemaBuilder()->hasTable('practice_variations')) return [];
        $pools = array_map(fn ($topic) => self::pool($grade, $subject, $topic), $topics);
        return $this->eligibleItems(null, null, $pools, true);
    }

    private function eligibleItems(?User $user, ?string $pool, ?array $pools, bool $verifyFiles): array
    {
        $rows = DB::table('practice_variations')->where('status', 'approved')->when($pool, fn ($q) => $q->where('pool', $pool))
            ->when($pools !== null, fn ($q) => $q->whereIn('pool', $pools))->get();
        if ($rows->isEmpty()) return [];
        $questions = $this->approved($this->reviews->currentQuestions(verifyFiles: $verifyFiles, questionIds: $rows->where('key_version', '!=', IndependentTopicPractice::VERSION)->pluck('parent')->unique()->values()->all()));
        $keys = $this->keys->approvedFor($questions);
        $independent = $this->independent->pools();
        $catalog = [];
        $groups = $access = $allowed = [];
        foreach ($rows as $row) {
            $item = json_decode($row->snapshot, true, 512, JSON_THROW_ON_ERROR);
            if ($row->key_version === IndependentTopicPractice::VERSION) {
                if (!isset($independent[$row->pool])) continue;
                $catalog[$row->pool] ??= $this->independent->rows($row->pool, $independent[$row->pool]);
                $candidate = $catalog[$row->pool][$row->id] ?? null;
                if (!$candidate || $row->parent !== $candidate['parent'] || array_diff_key($item, ['auto_approved' => true]) != $candidate['snapshot']) continue;
            } else {
                $q = $questions[$row->parent] ?? null;
                if (!$q || (string) ($keys[$row->parent]->id ?? '') !== $row->key_version
                    || !in_array($item['lesson'], array_column($q['origins'], 'lesson_id'), true)) continue;
            }
            $lesson = $access[$item['lesson']] ??= Lesson::with(['grade','subject'])->where('is_active', true)->find($item['lesson']);
            if (!$lesson || self::pool($lesson->grade_id, $lesson->subject_id, $lesson->topic ?? '') !== $row->pool) continue;
            $allowed[$row->pool] ??= $user === null || $this->mayPractise($user, $lesson);
            if (!$allowed[$row->pool]) continue;
            $groups[$row->pool]['name'] = $lesson->grade->name.' · '.$lesson->subject->name.' · '.$lesson->topic;
            $groups[$row->pool]['items'][$row->id] = $item;
            $groups[$row->pool]['topic'] = $lesson->topic;
            $groups[$row->pool]['grade_id'] = $lesson->grade_id;
            $groups[$row->pool]['subject_id'] = $lesson->subject_id;
        }
        return $groups;
    }
}
