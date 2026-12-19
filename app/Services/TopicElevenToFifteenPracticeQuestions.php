<?php

namespace App\Services;

class TopicElevenToFifteenPracticeQuestions
{
    public function supports(string $rule): bool
    {
        return in_array($rule, ['ratio', 'functions', 'areas', 'proportion', 'trigonometry', 'differentiation',
            'signed_numbers', 'standard_form', 'arithmetic_progression', 'conversion'], true);
    }

    public function question(string $rule, int $n): array
    {
        return match ($rule) {
            'ratio' => $this->ratio($n),
            'functions' => $this->functions($n),
            'areas' => $this->areas($n),
            'proportion' => $this->proportion($n),
            'trigonometry' => $this->trigonometry($n),
            'differentiation' => $this->differentiation($n),
            'signed_numbers' => $this->signedNumbers($n),
            'standard_form' => $this->standardForm($n),
            'arithmetic_progression' => $this->arithmeticProgression($n),
            'conversion' => $this->conversion($n),
        };
    }

    private function ratio(int $n): array
    {
        $a = 2 + $n % 7; $b = $a + 1; $k = $n + 3; $total = ($a + $b) * $k;
        return match ($n % 3) {
            0 => ["Divide $total in the ratio $a:$b. Find the smaller share.", $a * $k, 'Total / total parts × smaller parts = '.($a * $k).'.'],
            1 => ["Two quantities are in the ratio $a:$b. The first quantity is ".($a * $k).'. Find the second quantity.', $b * $k, 'Divide the first by its parts, then multiply by the second parts = '.($b * $k).'.'],
            2 => ["Simplify the ratio ".($a * $k).':'.($b * $k)." to $a:k. Find k.", $b, 'Divide both original quantities by their common factor to obtain '.$a.':'.$b.'.'],
        };
    }

    private function functions(int $n): array
    {
        $a = 2 + $n % 6; $b = $n + 3; $x = $n - 10; $y = $a * $x + $b;
        return match ($n % 3) {
            0 => ["The function f(x) = {$a}x + $b. Find f($x).", $y, "Substitute x = $x to obtain $y."],
            1 => ["The function f(x) = {$a}x + $b. Find the inverse function value f inverse($y).", $x, "f inverse(y) = (y − $b)/$a = $x."],
            2 => ["The functions f(x) = {$a}x + $b and g(x) = x². Find f(g($x)).", $a * $x ** 2 + $b, 'First square the input, then apply f to obtain '.($a * $x ** 2 + $b).'.'],
        };
    }

    private function areas(int $n): array
    {
        $a = $n + 3; $b = 2 + $n % 9; $r = $n + 1; $angle = 30 + 10 * ($n % 12);
        [$prompt, $answer] = match ($n % 5) {
            0 => ["A rectangle has length $a cm and width $b cm. Find its area in cm².", $a * $b],
            1 => ["A triangle has base $a cm and perpendicular height $b cm. Find its area in cm².", $a * $b / 2],
            2 => ["A trapezium has parallel sides $a cm and ".($a + 4)." cm and perpendicular height $b cm. Find its area in cm².", (2 * $a + 4) * $b / 2],
            3 => ["A circle has radius $r cm. Find its area in cm², rounded to 2 decimal places.", number_format(pi() * $r ** 2, 2, '.', '')],
            4 => ["A sector of radius $r cm has central angle $angle degrees. Find its area in cm², rounded to 2 decimal places.", number_format(pi() * $r ** 2 * $angle / 360, 2, '.', '')],
        };
        return [$prompt, $answer, 'Applying the area formula gives '.$answer.' cm².'];
    }

    private function proportion(int $n): array
    {
        $k = $n + 2; $x = 2 + $n % 8; $y = 3 + $n % 9;
        return $n % 2
            ? ["y is directly proportional to x. When x = $x, y = ".($k * $x).". Find y when x = $y.", $k * $y, 'Constant of proportionality = '.$k.'; multiply by the new x.']
            : ["y is inversely proportional to x. When x = $x, y = ".($k * $y).". Find y when x = $y.", $k * $x, 'The product xy is constant, so divide it by the new x.'];
    }

    private function trigonometry(int $n): array
    {
        $k = $n + 2; $angle = [30, 45, 60][$n % 3];
        return match ($n % 4) {
            0 => ["A right-angled triangle has hypotenuse ".(5 * $k)." cm and opposite side ".(3 * $k)." cm relative to its acute angle A. Find sin A as a decimal.", '0.6', 'sin A = opposite / hypotenuse = 3/5 = 0.6.'],
            1 => ["A right-angled triangle has hypotenuse $k cm and acute angle $angle degrees. Find the side opposite that angle to 2 decimal places in cm.", number_format($k * sin(deg2rad($angle)), 2, '.', ''), 'Opposite = hypotenuse × sin(angle).'],
            2 => ["A right-angled triangle has adjacent side $k cm and acute angle $angle degrees. Find the opposite side to 2 decimal places in cm.", number_format($k * tan(deg2rad($angle)), 2, '.', ''), 'Opposite = adjacent × tan(angle).'],
            3 => ["A right-angled triangle has adjacent side ".(4 * $k)." cm and opposite side ".(3 * $k)." cm relative to its acute angle A. Find tan A as a decimal.", '0.75', 'tan A = opposite / adjacent = 3/4 = 0.75.'],
        };
    }

    private function differentiation(int $n): array
    {
        $a = $n + 1; $b = 2 + $n % 8; $k = 2 + $n % 4; $x = 1 + $n % 5;
        return match ($n % 3) {
            0 => ["Differentiate y = {$a}x^$k + {$b}x with respect to x, then find dy/dx at x = $x.", $a * $k * $x ** ($k - 1) + $b, 'Power rule: dy/dx = '.($a * $k).'x^'.($k - 1)." + $b."],
            1 => ["Find the gradient of y = {$a}x² + {$b}x at x = $x.", 2 * $a * $x + $b, 'Differentiate to obtain dy/dx = '.(2 * $a)."x + $b."],
            2 => ["For y = ({$a}x + $b)x², find dy/dx at x = $x.", 3 * $a * $x ** 2 + 2 * $b * $x, 'Expand the product, then differentiate each term.'],
        };
    }

    private function signedNumbers(int $n): array
    {
        $a = $n + 2; $b = 1 + $n % 8;
        [$expression, $answer] = match ($n % 4) {
            0 => ["−$a + $b", -$a + $b],
            1 => ["$a − (−$b)", $a + $b],
            2 => ["−$a × (−$b)", $a * $b],
            3 => ['−'.($a * $b)." ÷ $b", -$a],
        };
        return ["Calculate $expression.", $answer, "$expression = $answer."];
    }

    private function standardForm(int $n): array
    {
        $coefficient = (11 + $n) / 10; $power = 2 + $n % 7; $other = 1 + $n % 4;
        return match ($n % 3) {
            0 => ["Write ".($coefficient * 10 ** $power)." in standard form a × 10^$power. Find a.", $coefficient, 'Divide by the stated power of ten = '.$coefficient.'.'],
            1 => ["Calculate ($coefficient × 10^$power) × (1 × 10^$other) in standard form. Find the exponent of 10.", $power + $other, 'Add the powers of ten = '.($power + $other).'.'],
            2 => ["Calculate ($coefficient × 10^$power) ÷ (1 × 10^$other) in standard form. Find the exponent of 10.", $power - $other, 'Subtract the powers of ten = '.($power - $other).'.'],
        };
    }

    private function arithmeticProgression(int $n): array
    {
        $a = $n + 2; $d = 2 + $n % 9; $k = 3 + $n % 7;
        return $n % 2
            ? ["An arithmetic progression has first term $a and common difference $d. Find term number $k.", $a + ($k - 1) * $d, 'a + (n − 1)d = '.($a + ($k - 1) * $d).'.']
            : ["An arithmetic progression has first term $a and common difference $d. Find the sum of the first $k terms.", $k * (2 * $a + ($k - 1) * $d) / 2, 'n(2a + (n − 1)d)/2 = '.($k * (2 * $a + ($k - 1) * $d) / 2).'.'];
    }

    private function conversion(int $n): array
    {
        $a = $n + 2;
        [$from, $to, $factor] = match ($n % 6) {
            0 => ['km', 'm', 1000], 1 => ['kg', 'g', 1000], 2 => ['L', 'mL', 1000],
            3 => ['h', 'min', 60], 4 => ['m²', 'cm²', 10000], 5 => ['m/s', 'km/h', 3.6],
        };
        return ["Convert $a $from to $to. Enter the numerical value.", $a * $factor, "Multiply by $factor to obtain ".($a * $factor)." $to."];
    }
}
