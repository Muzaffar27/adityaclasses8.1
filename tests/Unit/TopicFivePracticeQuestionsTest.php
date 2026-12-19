<?php

namespace Tests\Unit;

use App\Services\TopicFivePracticeQuestions;
use PHPUnit\Framework\TestCase;

class TopicFivePracticeQuestionsTest extends TestCase
{
    public function test_answers_and_first_thirty_distinct_questions(): void
    {
        $generator = new TopicFivePracticeQuestions();
        foreach (['binomial_expansion', 'quadratics'] as $rule) {
            $seen = [];
            for ($n = 1; $n <= 60; $n++) {
                [$text, $answer] = $generator->question($rule, $n);
                if ($rule === 'binomial_expansion') {
                    preg_match_all('/\d+/', $text, $m);
                    [$a, $power, $k] = array_map('intval', $m[0]);
                    $coefficients = [1];
                    for ($i = 0; $i < $power; $i++) {
                        $next = array_fill(0, count($coefficients) + 1, 0);
                        foreach ($coefficients as $j => $coefficient) {
                            $next[$j] += $a * $coefficient;
                            $next[$j + 1] += $coefficient;
                        }
                        $coefficients = $next;
                    }
                    $expected = $coefficients[$k];
                } else {
                    preg_match('/x² \+ (\d+)x (\+|−) (\d+)/u', $text, $m);
                    $b = (int) $m[1]; $c = $m[2] === '−' ? -(int) $m[3] : (int) $m[3];
                    $x = -$b / 2;
                    $expected = match (true) {
                        str_contains($text, 'minimum point. Find its x') => $x,
                        str_contains($text, 'minimum point. Find its y') => $x ** 2 + $b * $x + $c,
                        default => (-$b + sqrt($b ** 2 - 4 * $c)) / 2,
                    };
                }
                $this->assertEqualsWithDelta($expected, (float) $answer, 0.0000001, $text);
                $seen[$text] = true;
                if ($n === 30) $this->assertCount(30, $seen, $rule);
            }
        }
    }
}
