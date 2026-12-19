<?php

namespace Tests\Unit;

use App\Services\TopicElevenToFifteenPracticeQuestions;
use PHPUnit\Framework\TestCase;

class TopicElevenToFifteenPracticeQuestionsTest extends TestCase
{
    public function test_answers_and_first_thirty_distinct_questions(): void
    {
        $generator = new TopicElevenToFifteenPracticeQuestions();
        foreach (['ratio', 'functions', 'areas', 'proportion', 'trigonometry', 'differentiation', 'signed_numbers', 'standard_form', 'arithmetic_progression', 'conversion'] as $rule) {
            $seen = [];
            for ($n = 1; $n <= 60; $n++) {
                [$text, $answer] = $generator->question($rule, $n);
                preg_match_all('/[−-]?\d+(?:\.\d+)?/u', $text, $m);
                $v = array_map(fn ($value) => (float) str_replace('−', '-', $value), $m[0]);
                $expected = match ($rule) {
                    'ratio' => str_contains($text, 'Divide') ? $v[0] * $v[1] / ($v[1] + $v[2]) : (str_contains($text, 'first quantity') ? $v[2] * $v[1] / $v[0] : $v[1] * $v[2] / $v[0]),
                    'functions' => str_contains($text, 'inverse') ? ($v[2] - $v[1]) / $v[0] : (str_contains($text, 'g(x)') ? $v[0] * $v[2] ** 2 + $v[1] : $v[0] * $v[2] + $v[1]),
                    'areas' => $this->areas($text, $v),
                    'proportion' => str_contains($text, 'directly') ? $v[1] * $v[2] / $v[0] : $v[0] * $v[1] / $v[2],
                    'trigonometry' => $this->trigonometry($text, $v),
                    'differentiation' => $this->differentiation($text, $v),
                    'signed_numbers' => str_contains($text, '×') ? $v[0] * $v[1] : (str_contains($text, '÷') ? $v[0] / $v[1] : (str_contains($text, '− (') ? $v[0] - $v[1] : $v[0] + $v[1])),
                    'standard_form' => str_starts_with($text, 'Write') ? $v[0] / 10 ** $v[2] : (str_contains($text, '÷') ? $v[2] - $v[5] : $v[2] + $v[5]),
                    'arithmetic_progression' => $this->progression($text, $v),
                    'conversion' => $this->conversion($text, $v),
                };
                $this->assertEqualsWithDelta($expected, (float) $answer, 0.0000001, $text);
                $seen[$text] = true;
                if ($n === 30) $this->assertCount(30, $seen, $rule);
            }
        }
    }

    private function areas(string $text, array $v): float
    {
        return match (true) {
            str_contains($text, 'sector') => round(pi() * $v[0] ** 2 * $v[1] / 360, 2),
            str_contains($text, 'circle') => round(pi() * $v[0] ** 2, 2),
            str_contains($text, 'trapezium') => ($v[0] + $v[1]) * $v[2] / 2,
            str_contains($text, 'triangle') => $v[0] * $v[1] / 2,
            default => $v[0] * $v[1],
        };
    }

    private function trigonometry(string $text, array $v): float
    {
        return match (true) {
            str_contains($text, 'Find sin A'), str_contains($text, 'Find tan A') => $v[1] / $v[0],
            str_contains($text, 'hypotenuse') => round($v[0] * sin(deg2rad($v[1])), 2),
            default => round($v[0] * tan(deg2rad($v[1])), 2),
        };
    }

    private function differentiation(string $text, array $v): float
    {
        if (str_contains($text, 'x^')) return $v[0] * $v[1] * $v[3] ** ($v[1] - 1) + $v[2];
        if (str_contains($text, 'gradient')) return 2 * $v[0] * $v[2] + $v[1];
        return 3 * $v[0] * $v[2] ** 2 + 2 * $v[1] * $v[2];
    }

    private function progression(string $text, array $v): float
    {
        $terms = [];
        for ($i = 0; $i < $v[2]; $i++) $terms[] = $v[0] + $i * $v[1];
        return str_contains($text, 'sum') ? array_sum($terms) : end($terms);
    }

    private function conversion(string $text, array $v): float
    {
        return $v[0] * match (true) {
            str_contains($text, 'm²') => 10000,
            str_contains($text, 'm/s') => 3.6,
            str_contains($text, ' h to') => 60,
            default => 1000,
        };
    }
}
