<?php

namespace Tests\Unit;

use App\Services\TopicSixToTenPracticeQuestions;
use PHPUnit\Framework\TestCase;

class TopicSixToTenPracticeQuestionsTest extends TestCase
{
    public function test_answers_and_first_thirty_distinct_questions(): void
    {
        $generator = new TopicSixToTenPracticeQuestions();
        foreach (['common_factor', 'nature_roots', 'subject_formula', 'polynomial_division', 'depreciation', 'linear_equation',
            'binomial_theorem', 'cubic_equation', 'inequality', 'circle_equation', 'percentage', 'pythagoras', 'progression', 'rates'] as $rule) {
            $seen = [];
            for ($n = 1; $n <= 60; $n++) {
                [$text, $answer] = $generator->question($rule, $n);
                preg_match_all('/[−-]?\d+(?:\.\d+)?/u', $text, $m);
                $v = array_map(fn ($value) => (float) str_replace('−', '-', $value), $m[0]);
                $expected = match ($rule) {
                    'common_factor' => $v[0] / $v[2],
                    'nature_roots' => $this->natureRoots($text, $v),
                    'subject_formula' => $this->subjectFormula($text, $v),
                    'polynomial_division' => $v[0] * $v[3] ** 2 + $v[1] * $v[3] + $v[2],
                    'depreciation' => str_contains($text, 'annual straight-line') ? ($v[0] - $v[1]) / $v[2] : $v[0] - ($v[0] - $v[1]) / $v[2] * $v[3],
                    'linear_equation' => ($v[3] - $v[1]) / ($v[0] - $v[2]),
                    'binomial_theorem' => $this->binomial($v),
                    'cubic_equation' => $this->cubic($v),
                    'inequality' => ($v[2] - $v[1]) / $v[0],
                    'circle_equation' => str_contains($text, 'radius') ? sqrt($v[2]) : (str_contains($text, 'x-coordinate') ? $v[0] : -$v[1]),
                    'percentage' => $this->percentage($text, $v),
                    'pythagoras' => str_contains($text, 'Find the hypotenuse') ? sqrt($v[0] ** 2 + $v[1] ** 2) : sqrt($v[0] ** 2 - $v[1] ** 2),
                    'progression' => $this->progression($text, $v),
                    'rates' => str_contains($text, 'tap') ? $v[0] * $v[1] : (str_contains($text, 'printer') ? $v[1] / $v[0] : $v[0] / $v[1]),
                };
                $this->assertEqualsWithDelta($expected, (float) $answer, 0.0000001, $text);
                $seen[$text] = true;
                if ($n === 30) $this->assertCount(30, $seen, $rule);
            }
        }
    }

    private function natureRoots(string $text, array $v): float
    {
        $discriminant = $v[1] ** 2 - 4 * $v[0] * $v[2];
        return str_contains($text, 'calculate the discriminant') ? $discriminant : ($discriminant > 0 ? 2 : ($discriminant === 0.0 ? 1 : 0));
    }

    private function subjectFormula(string $text, array $v): float
    {
        if (str_contains($text, 'y = (x')) return $v[1] * $v[2] - $v[0];
        if (str_contains($text, '/(x')) return $v[0] / ($v[2] / $v[3]) - $v[1];
        return ($v[2] - $v[1]) / $v[0];
    }

    private function binomial(array $v): float
    {
        [, $a, $power, $k] = $v;
        $p = abs($power);
        $coefficient = array_product(range($p, $p + $k - 1)) / array_product(range(1, $k));
        return (-1) ** $k * $coefficient * $a ** $k;
    }

    private function cubic(array $v): float
    {
        [$root, $sum, $pair, $product] = $v;
        // The leading polynomial is monic; division by its given root yields the quadratic.
        $b = -$sum + $root; $c = $pair + $root * $b;
        $this->assertEquals($product, $root * $c);
        return max($root, (-$b + sqrt($b ** 2 - 4 * $c)) / 2);
    }

    private function percentage(string $text, array $v): float
    {
        return match (true) {
            str_contains($text, 'Calculate') => $v[0] / 100 * $v[1],
            str_contains($text, 'Increase') => $v[0] * (1 + $v[1] / 100),
            str_contains($text, 'reduced') => $v[0] * (1 - $v[1] / 100),
            default => $v[0] / $v[1] * 100,
        };
    }

    private function progression(string $text, array $v): float
    {
        [$a, $step, $k] = $v;
        $terms = [];
        for ($i = 0; $i < $k; $i++) $terms[] = str_contains($text, 'arithmetic') ? $a + $i * $step : $a * $step ** $i;
        return str_contains($text, 'sum') ? array_sum($terms) : end($terms);
    }
}
