<?php

namespace App\Services;

class TopicWorkOrder
{
    public static function number(?string $topic): int
    {
        if (preg_match('/^\s*(?:topic\s+)?(\d+)/i', $topic ?? '', $match) && (int) $match[1] > 0) {
            return (int) $match[1];
        }

        return PHP_INT_MAX;
    }

    public static function questionNumber(array $question): int
    {
        return min([PHP_INT_MAX, ...array_map(
            fn ($origin) => self::number($origin['topic'] ?? null), $question['origins'] ?? []
        )]);
    }
}
