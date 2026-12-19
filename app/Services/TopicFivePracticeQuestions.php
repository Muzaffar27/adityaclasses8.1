<?php

namespace App\Services;

class TopicFivePracticeQuestions
{
    public function supports(string $rule): bool
    {
        return in_array($rule, ['binomial_expansion', 'quadratics'], true);
    }

    public function question(string $rule, int $n): array
    {
        return match ($rule) {
            'binomial_expansion' => $this->binomial($n),
            'quadratics' => $this->quadratics($n),
        };
    }

    private function binomial(int $n): array
    {
        $a = $n + 1; $power = 2 + $n % 5; $k = 1 + $n % ($power - 1);
        $choose = 1;
        for ($i = 1; $i <= $k; $i++) $choose = intdiv($choose * ($power - $i + 1), $i);
        $coefficient = $choose * $a ** ($power - $k);
        return ["Expand (x + $a)^$power. Find the coefficient of x^$k.", $coefficient,
            "The coefficient is C($power, $k) × $a^".($power - $k)." = $coefficient."];
    }

    private function quadratics(int $n): array
    {
        $p = $n + 1; $q = 1 + $n % 9; $middle = 2 * $p; $constant = $p ** 2 - $q ** 2;
        $constantTerm = $constant < 0 ? '− '.abs($constant) : '+ '.$constant;
        $expression = "x² + {$middle}x $constantTerm";
        return match ($n % 3) {
            0 => ["The curve y = $expression has a minimum point. Find its x-coordinate.", -$p, "Completing the square gives y = (x + $p)² − ".($q ** 2).", so x = ".(-$p).'.'],
            1 => ["The curve y = $expression has a minimum point. Find its y-coordinate.", -$q ** 2, "At x = ".(-$p).', the minimum value is '.(-$q ** 2).'.'],
            2 => ["The curve y = $expression crosses the x-axis twice. Find the larger x-coordinate of these intersections.", -$p + $q, "Set (x + $p)² = ".($q ** 2).'. The larger root is '.(-$p + $q).'.'],
        };
    }
}
