<?php

namespace Tests\Unit;

use App\Services\TopicThreePracticeQuestions;
use PHPUnit\Framework\TestCase;

class TopicThreePracticeQuestionsTest extends TestCase
{
    public function test_answers_and_first_thirty_distinct_questions(): void
    {
        $generator = new TopicThreePracticeQuestions();
        foreach (['hcf_lcm', 'logarithm', 'surds', 'trial_balance'] as $rule) {
            $seen = [];
            for ($n = 1; $n <= 60; $n++) {
                [$text, $answer] = $generator->question($rule, $n);
                preg_match_all('/\d+/', $text, $m);
                $v = array_map('intval', $m[0]);
                $expected = match ($rule) {
                    'hcf_lcm' => $this->commonFactor($text, $v),
                    'logarithm' => $this->logarithm($text, $v),
                    'surds' => $this->surds($text, $v),
                    'trial_balance' => str_contains($text, 'Find capital') ? $v[0] + $v[1] + $v[2] - $v[3] : array_sum($v),
                };
                $this->assertEqualsWithDelta($expected, (float) $answer, 0.0000001, $text);
                $seen[$text] = true;
                if ($n === 30) $this->assertCount(30, $seen, $rule);
            }
        }
    }

    private function commonFactor(string $text, array $v): int
    {
        [$a, $b] = $v;
        for ($gcd = min($a, $b); $gcd >= 1; $gcd--) {
            if ($a % $gcd === 0 && $b % $gcd === 0) break;
        }
        return str_contains($text, 'HCF') ? $gcd : intdiv($a * $b, $gcd);
    }

    private function logarithm(string $text, array $v): float
    {
        $a = log($v[1], $v[0]);
        if (count($v) === 2) return $a;
        $b = log($v[3], $v[2]);
        return str_contains($text, 'plus') ? $a + $b : $a - $b;
    }

    private function surds(string $text, array $v): float
    {
        if (str_contains($text, 'Rationalise')) return $v[0] / $v[1];
        if (str_contains($text, '+')) return $v[0] + $v[2];
        return sqrt($v[0] / $v[1]);
    }
}
