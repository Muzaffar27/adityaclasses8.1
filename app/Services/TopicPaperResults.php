<?php

namespace App\Services;

class TopicPaperResults
{
    public static function counts(iterable $questions, array $marking): array
    {
        $topics = [];
        foreach ($questions as $question) {
            $correct = $marking[$question->position]['correct'] ?? null;
            if (!is_bool($correct)) continue;
            $topic = $question->topic;
            $topics[$topic] ??= ['correct' => 0, 'total' => 0];
            $topics[$topic]['total']++;
            $topics[$topic]['correct'] += (int) $correct;
        }
        return $topics;
    }

    public static function grade(float $correct, float $total): string
    {
        static $bands;
        $bands ??= json_decode(file_get_contents(resource_path('topic-grade-bands.json')), true, flags: JSON_THROW_ON_ERROR);
        $percent = round(100 * $correct / $total);

        return collect($bands)->first(fn (array $band) => $percent >= $band['minimum'])['grade'];
    }
}
