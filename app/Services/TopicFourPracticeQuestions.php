<?php

namespace App\Services;

class TopicFourPracticeQuestions
{
    public function supports(string $rule): bool
    {
        return in_array($rule, ['partial_fraction', 'completing_square'], true);
    }

    public function question(string $rule, int $n): array
    {
        return match ($rule) {
            'partial_fraction' => $this->partialFraction($n),
            'completing_square' => $this->completingSquare($n),
        };
    }

    private function partialFraction(int $n): array
    {
        $a = $n + 1; $b = $a + 2 + $n % 5;
        $p = 1 + $n % 7; $q = 2 + $n % 11;
        $coefficient = $p + $q; $constant = $p * $b + $q * $a;
        $variable = $n % 2 ? 'A' : 'B';
        return ["Write ({$coefficient}x + $constant) / ((x + $a)(x + $b)) as A/(x + $a) + B/(x + $b). Find $variable.",
            $variable === 'A' ? $p : $q, "Equating coefficients gives A + B = $coefficient and {$b}A + {$a}B = $constant. Hence A = $p and B = $q."];
    }

    private function completingSquare(int $n): array
    {
        $p = $n + 1; $q = $n % 11 - 5; $constant = $p ** 2 + $q; $middle = 2 * $p;
        $variable = $n % 2 ? 'p' : 'q';
        return ["Write x² + {$middle}x + $constant in the form (x + p)² + q. Find $variable.",
            $variable === 'p' ? $p : $q, "Half the x coefficient is $p. Subtract its square from $constant to obtain q = $q."];
    }
}
