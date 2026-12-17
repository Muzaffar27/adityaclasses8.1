<?php

namespace App\Services;

use Illuminate\Support\Collection;

class StarterQuestionReviewService
{
    public const TARGET = 5;

    public function lessonShortlists(array $current, Collection $reviews, Collection $corrections, array $sources): array
    {
        $reviews = $reviews->keyBy('id');
        $candidates = [];
        foreach ($current as $id => $question) {
            $priority = match ($reviews->get($id)?->status ?? 'pending') {
                'approved' => 0,
                'needs_correction' => 1,
                'pending', 'review_again' => isset($question['correction_of']) ? 1 : 2,
                default => null,
            };
            if ($priority === null) continue;
            foreach ($question['origins'] as $origin) {
                $candidates[$origin['lesson_id']][$id] = $priority;
            }
        }
        foreach ($corrections as $correction) {
            if (!in_array($correction->status, ['needs_manual', 'review_needed', 'queued'], true)
                || trim($correction->original['content']['text'] ?? '') === ''
                || isset($current[$correction->question_id]) || isset($current[$correction->replacement_id ?? ''])) continue;
            foreach ($correction->sources as $snapshot) {
                $source = $sources[$snapshot['id']] ?? null;
                if ($source && $source->pdf_path === $snapshot['pdf_path'] && $source->source_sha256 === $snapshot['source_sha256']
                    && $source->topic === ($correction->original['origins'][0]['topic'] ?? null)
                    && $source->grade_id === (int) $correction->original['grade_id']
                    && $source->subject_id === (int) $correction->original['subject_id']) {
                    $candidates[$source->lesson_id][$correction->question_id] = 1;
                }
            }
        }

        $shortlists = [];
        foreach ($candidates as $lessonId => $questions) {
            ksort($questions);
            asort($questions, SORT_NUMERIC);
            $selected = array_slice($questions, 0, self::TARGET, true);
            $shortlists[$lessonId] = [
                'available' => count($selected),
                'approved_total' => count(array_filter($questions, fn ($priority) => $priority === 0)),
                'pending_total' => count(array_filter($questions)),
                'all_draft_ids' => array_keys(array_diff_key($questions, $current)),
                'approved' => count(array_filter($selected, fn ($priority) => $priority === 0)),
                'ids' => array_values(array_filter(array_keys($selected), fn ($id) => isset($current[$id]))),
                'draft_ids' => array_values(array_filter(array_keys($selected), fn ($id) => !isset($current[$id]))),
            ];
        }
        return $shortlists;
    }

    public function select(array $current, Collection $reviews, iterable $lessons = [], iterable $issues = [],
        iterable $corrections = [], array $currentSources = []): array
    {
        $reviews = $reviews->keyBy('id');
        $groups = []; $pending = []; $formatKeys = []; $pdfs = []; $coverage = []; $openCorrections = []; $drafts = [];
        foreach ($lessons as $lesson) {
            $key = $lesson->grade_id . ':' . $lesson->subject_id . ':' . $lesson->topic;
            $groups[$key] ??= [];
            $pdfs[$key] = ($pdfs[$key] ?? 0) + (int) $lesson->has_question_pdf + (int) $lesson->has_question_pdf_2;
        }
        foreach ($issues as $issue) {
            $key = $issue['grade_id'] . ':' . $issue['subject_id'] . ':' . $issue['origins'][0]['topic'];
            $status = $issue['status'];
            $coverage[$key][$status] = ($coverage[$key][$status] ?? 0) + 1;
        }
        foreach ($corrections as $correction) {
            if ($correction->status === 'stale') continue;
            $original = $correction->original;
            $topic = $original['origins'][0]['topic'] ?? null;
            if ($topic === null) continue;
            $key = $original['grade_id'] . ':' . $original['subject_id'] . ':' . $topic;
            $openCorrections[$key] = ($openCorrections[$key] ?? 0) + 1;
            if (isset($current[$correction->question_id]) || isset($current[$correction->replacement_id ?? ''])
                || !in_array($correction->status, ['needs_manual', 'review_needed', 'queued'], true)) continue;

            foreach ($correction->sources as $snapshot) {
                $source = $currentSources[$snapshot['id']] ?? null;
                if (!$source || $source->pdf_path !== $snapshot['pdf_path'] || $source->source_sha256 !== $snapshot['source_sha256']
                    || $source->topic !== $topic || $source->grade_id !== (int) $original['grade_id']
                    || $source->subject_id !== (int) $original['subject_id']) continue;
                $groups[$key] ??= [];
                $drafts[$key][$correction->question_id] = true;
                break;
            }
        }
        foreach ($current as $id => $question) {
            $status = $reviews->get($id)?->status;
            if ($status === null) continue;
            $formatKeys[$id] = $this->format($question['content']);
            if (in_array($status, ['pending', 'review_again'], true)) $pending[$id] = true;
            foreach ($question['origins'] as $origin) {
                $key = $question['grade_id'] . ':' . $question['subject_id'] . ':' . $origin['topic'];
                $groups[$key][$id] = $question;
            }
        }
        ksort($groups);
        $selected = []; $topics = [];
        foreach ($groups as $key => $questions) {
            [$grade, $subject, $topic] = explode(':', $key, 3);
            $approved = count(array_filter(array_keys($questions), fn ($id) => $reviews[$id]->status === 'approved'));
            $needsCorrection = fn ($id) => $reviews[$id]->status === 'needs_correction'
                || (isset($questions[$id]['correction_of']) && in_array($reviews[$id]->status, ['pending', 'review_again'], true));
            $covered = $drafts[$key] ?? [];
            $flagged = count(array_filter(array_keys($questions), $needsCorrection)) + count($covered);
            $lessons = []; $formats = [];
            $record = function ($id, $question) use (&$covered, &$lessons, &$formats, $formatKeys) {
                $covered[$id] = true;
                foreach (array_unique(array_column($question['origins'], 'lesson_id')) as $lesson) $lessons[$lesson] = ($lessons[$lesson] ?? 0) + 1;
                $format = $formatKeys[$id];
                $formats[$format] = ($formats[$format] ?? 0) + 1;
            };
            // A flag consumes a review slot; fix that version instead of endlessly replacing it.
            foreach ($questions as $id => $question) if ($reviews[$id]->status === 'approved' || $needsCorrection($id) || isset($selected[$id])) $record($id, $question);
            while (count($covered) < self::TARGET) {
                $candidates = array_filter($questions, fn ($q) => isset($pending[$q['id']]) && !isset($covered[$q['id']]));
                if (!$candidates) break;
                uasort($candidates, function ($a, $b) use ($lessons, $formats, $formatKeys) {
                    $score = fn ($q) => [min(array_map(fn ($id) => $lessons[$id] ?? 0, array_column($q['origins'], 'lesson_id'))),
                        $formats[$formatKeys[$q['id']]] ?? 0, $q['id']];
                    return $score($a) <=> $score($b);
                });
                $question = reset($candidates);
                $selected[$question['id']] = true;
                $record($question['id'], $question);
            }
            $available = min(self::TARGET, count($covered));
            $topics[] = ['key' => $key, 'grade_id' => (int) $grade, 'subject_id' => (int) $subject, 'topic' => $topic,
                'approved' => $approved, 'flagged' => $flagged, 'target' => self::TARGET, 'available' => $available,
                'ready' => $available >= self::TARGET, 'question_pdfs' => $pdfs[$key] ?? 0, 'rejected' => $coverage[$key]['rejected'] ?? 0,
                'skipped' => $coverage[$key]['skipped'] ?? 0, 'open_corrections' => $openCorrections[$key] ?? 0];
        }
        return ['ids' => array_keys($selected), 'target_per_topic' => self::TARGET, 'topic_count' => count($groups),
            'remaining' => count($selected), 'library_pending' => count($pending), 'topics' => $topics,
            'goal_total' => count($topics) * self::TARGET,
            'available_for_goal' => array_sum(array_column($topics, 'available')),
            'approved_for_goal' => array_sum(array_map(fn ($topic) => min($topic['approved'], self::TARGET), $topics)),
            'flagged_for_goal' => array_sum(array_map(fn ($topic) => min($topic['flagged'], max(0, self::TARGET - $topic['approved'])), $topics)),
            'topics_ready' => count(array_filter($topics, fn ($topic) => $topic['ready']))];
    }

    private function format(array $content): string
    {
        $shape = function ($value) use (&$shape) {
            if (!is_array($value)) return $value;
            if (($value['type'] ?? null) === 'number') return ['type' => 'number', 'value' => '#'];
            return array_map(fn ($part) => is_array($part) ? $shape($part) : $part, $value);
        };
        return hash('sha256', json_encode([preg_replace('/\s+/', ' ', mb_strtolower($content['instructions'] ?? '')),
            isset($content['math']) ? $shape($content['math']) : 'text', !empty($content['diagrams'])]));
    }
}
