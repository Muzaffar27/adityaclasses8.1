<?php

namespace Tests\Unit;

use App\Services\TopicTwoPracticeQuestions;
use PHPUnit\Framework\TestCase;

class TopicTwoPracticeQuestionsTest extends TestCase
{
    public function test_topic_two_answers_and_first_thirty_distinct_questions(): void
    {
        $generator = new TopicTwoPracticeQuestions();
        foreach (['fraction_operations', 'simultaneous_equations', 'double_entry', 'random_variables', 'straight_line_motion'] as $rule) {
            $seen = [];
            for ($n = 1; $n <= 60; $n++) {
                [$text, $answer, $working] = $generator->question($rule, $n);
                $expected = match ($rule) {
                    'fraction_operations' => $this->fractions($text),
                    'simultaneous_equations' => $this->equations($text),
                    'double_entry' => $this->entry($text, $working),
                    'random_variables' => $this->randomVariables($text),
                    'straight_line_motion' => $this->motion($text),
                };
                $actual = str_contains((string) $answer, '/') ? (function () use ($answer) { [$a, $b] = explode('/', $answer); return $a / $b; })() : (float) $answer;
                $this->assertEqualsWithDelta($expected, $actual, 0.0000001, $text);
                $seen[$text] = true;
                if ($n === 30) $this->assertCount(30, $seen, $rule);
            }
        }
    }

    private function fractions(string $text): float
    {
        preg_match('/(\d+)\/(\d+) (\+|−|×|÷) (\d+)\/(\d+)/u', $text, $m);
        $a = $m[1] / $m[2]; $b = $m[4] / $m[5];
        return match ($m[3]) {'+' => $a + $b, '−' => $a - $b, '×' => $a * $b, '÷' => $a / $b};
    }

    private function equations(string $text): float
    {
        preg_match('/(\d+)x \+ (\d+)y = (-?\d+) and (\d+)x − (\d+)y = (-?\d+)/u', $text, $m);
        $det = -$m[1] * $m[5] - $m[2] * $m[4];
        return str_ends_with($text, 'x.') ? (-$m[3] * $m[5] - $m[2] * $m[6]) / $det : ($m[1] * $m[6] - $m[3] * $m[4]) / $det;
    }

    private function entry(string $text, string $working): int
    {
        preg_match('/Debit (.+) and credit (.+) by \$/', $working, $m);
        $correct = str_contains($text, 'debited') ? $m[1] : $m[2];
        foreach (explode(' | ', substr($text, strpos($text, '1) '))) as $choice) {
            if (substr($choice, 3) === $correct) return (int) $choice[0];
        }
        self::fail('Missing correct account option.');
    }

    private function randomVariables(string $text): float
    {
        preg_match_all('/\d+(?:\.\d+)?/', $text, $m);
        $v = $m[0];
        return match (true) {
            str_contains($text, 'binomial') => $v[0] * $v[1] * $v[2],
            str_contains($text, 'Poisson') => $v[0] + $v[1],
            str_contains($text, 'E(X)') => $v[0] * $v[2] - $v[1] * $v[3],
            default => $v[0] * $v[2] ** 2 + $v[1] * $v[3] ** 2,
        };
    }

    private function motion(string $text): float
    {
        preg_match_all('/\d+/', $text, $m);
        $v = $m[0];
        return match (true) {
            str_contains($text, 'stone') => $v[0] * $v[1],
            str_contains($text, 'graph') => $v[0] * $v[1],
            str_contains($text, 'Find its acceleration') => ($v[1] - $v[0]) / $v[2],
            str_contains($text, 'final speed') => $v[0] + $v[1] * $v[2],
            default => ($v[0] + $v[0] + $v[1] * $v[2]) / 2 * $v[2],
        };
    }
}
