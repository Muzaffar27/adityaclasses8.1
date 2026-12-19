<?php

namespace Tests\Unit;

use App\Services\TopicOnePracticeQuestions;
use PHPUnit\Framework\TestCase;

class TopicOnePracticeQuestionsTest extends TestCase
{
    public function test_topic_one_candidates_are_distinct_and_answers_match_the_questions(): void
    {
        $generator = new TopicOnePracticeQuestions();
        foreach (['decimal_arithmetic', 'decimal_multiply_divide', 'bodmas', 'indices', 'factorisation', 'forces', 'poisson', 'accounting_intro', 'circulation'] as $rule) {
            $seen = [];
            for ($n = 1; $n <= 60; $n++) {
                [$text, $answer, $working] = $generator->question($rule, $n);
                $expected = match ($rule) {
                    'decimal_arithmetic', 'decimal_multiply_divide' => $this->decimal($text),
                    'bodmas' => $this->orderOfOperations($text),
                    'indices' => $this->exponent($text),
                    'factorisation' => $this->factor($text),
                    'forces' => $this->force($text),
                    'poisson' => $this->probability($text),
                    'accounting_intro' => $this->accounting($text),
                    'circulation' => $this->option($text, $working),
                };
                $this->assertEqualsWithDelta($expected, (float) $answer, 0.0000001, $text);
                $seen[$text] = true;
                if ($n === 30) $this->assertCount(30, $seen, $rule);
            }
        }
    }

    private function decimal(string $text): float
    {
        preg_match('/Calculate (\d+(?:\.\d+)?) (×|÷|\+|−) (\d+(?:\.\d+)?)/u', $text, $m);
        return match ($m[2]) {'×' => $m[1] * $m[3], '÷' => $m[1] / $m[3], '+' => $m[1] + $m[3], '−' => $m[1] - $m[3]};
    }

    private function orderOfOperations(string $text): int
    {
        preg_match_all('/\d+/', $text, $m);
        [$a, $b, $c] = $m[0];
        return str_contains($text, '(') ? ($a + $b) * $c : (str_contains($text, '²') ? $a * $b - $c * $c : $a + $b * $c);
    }

    private function exponent(string $text): int
    {
        preg_match_all('/\^(\d+)/', $text, $m);
        [$a, $b] = $m[1];
        return str_contains($text, '÷') ? $a - $b : (str_contains($text, ')^') ? $a * $b : $a + $b);
    }

    private function factor(string $text): float
    {
        preg_match('/Factorise (\d+)x² \+ (\d+)x \+ (\d+).*\((\d+)x \+ (\d+)\)/u', $text, $m);
        $other = $m[3] / $m[5];
        $this->assertEquals($m[1], $m[4]);
        $this->assertEquals($m[2], $m[4] * $other + $m[5]);
        return $other;
    }

    private function force(string $text): float
    {
        preg_match_all('/\d+(?:\.\d+)?/', $text, $m);
        $v = $m[0];
        return match (true) {
            str_contains($text, 'east') => $v[0] - $v[1],
            str_contains($text, 'normal contact'), str_contains($text, 'limiting friction') => $v[0] * $v[1],
            default => round($v[2] / ($v[0] + $v[1]), 3),
        };
    }

    private function probability(string $text): float
    {
        preg_match('/mean ([\d.]+).*P\(X (=|≤|>) (\d+)\)/u', $text, $m);
        $mean = (float) $m[1]; $k = (int) $m[3];
        $term = fn ($r) => exp(-$mean) * $mean ** $r / ($r === 0 ? 1 : array_product(range(1, $r)));
        $sum = array_sum(array_map($term, range(0, $k)));
        return round(match ($m[2]) {'=' => $term($k), '≤' => $sum, '>' => 1 - $sum}, 4);
    }

    private function accounting(string $text): int
    {
        preg_match_all('/\$(\d+)/', $text, $m);
        return str_contains($text, 'Calculate total assets') ? $m[1][0] + $m[1][1] : $m[1][0] - $m[1][1];
    }

    private function option(string $text, string $working): int
    {
        $choices = explode(' | ', substr($text, strpos($text, '1) ')));
        foreach ($choices as $choice) {
            if (substr($choice, 3).'.' === $working) return (int) $choice[0];
        }
        self::fail('Correct option missing from question.');
    }
}
