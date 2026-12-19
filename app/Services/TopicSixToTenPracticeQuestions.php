<?php

namespace App\Services;

class TopicSixToTenPracticeQuestions
{
    public function supports(string $rule): bool
    {
        return in_array($rule, ['common_factor', 'nature_roots', 'subject_formula', 'polynomial_division',
            'depreciation', 'linear_equation', 'binomial_theorem', 'cubic_equation', 'inequality', 'circle_equation',
            'percentage', 'pythagoras', 'progression', 'rates'], true);
    }

    public function question(string $rule, int $n): array
    {
        return match ($rule) {
            'common_factor' => $this->commonFactor($n),
            'nature_roots' => $this->natureRoots($n),
            'subject_formula' => $this->subjectFormula($n),
            'polynomial_division' => $this->polynomialDivision($n),
            'depreciation' => $this->depreciation($n),
            'linear_equation' => $this->linearEquation($n),
            'binomial_theorem' => $this->binomial($n),
            'cubic_equation' => $this->cubic($n),
            'inequality' => $this->inequality($n),
            'circle_equation' => $this->circle($n),
            'percentage' => $this->percentage($n),
            'pythagoras' => $this->pythagoras($n),
            'progression' => $this->progression($n),
            'rates' => $this->rates($n),
        };
    }

    private function commonFactor(int $n): array
    {
        $k = $n + 2; $a = 2 + $n % 9; $b = $a + 1;
        return ["Factorise ".($k * $a).'x + '.($k * $b)."y by taking out the highest common numerical factor. Write the factorisation as k({$a}x + {$b}y). Find k.",
            $k, "The coefficients have highest common factor $k."];
    }

    private function natureRoots(int $n): array
    {
        $a = 1 + $n % 4; $b = 2 * $a * ($n + 1); $c = $a * ($n + 1) ** 2 + ($n % 3 - 1) * $n;
        $discriminant = $b ** 2 - 4 * $a * $c;
        $count = $discriminant > 0 ? 2 : ($discriminant === 0 ? 1 : 0);
        return $n % 2
            ? ["For the quadratic {$a}x² + {$b}x + $c = 0, calculate the discriminant.", $discriminant, "b² − 4ac = $discriminant."]
            : ["How many distinct real roots does {$a}x² + {$b}x + $c = 0 have?", $count, "The discriminant is $discriminant, so there are $count distinct real roots."];
    }

    private function subjectFormula(int $n): array
    {
        $a = 2 + $n % 7; $b = $n + 3; $x = 3 + $n; $y = $a * $x + $b;
        return match ($n % 3) {
            0 => ["Make x the subject of y = {$a}x + $b, then find x when y = $y.", $x, "x = (y − $b)/$a = $x."],
            1 => ["Make x the subject of y = (x + $b)/$a, then find x when y = $x.", $a * $x - $b, 'x = ay − b = '.($a * $x - $b).'.'],
            2 => ["Make x the subject of y = $a/(x + $b), then find x when y = ".$a.'/'.($x + $b).'.', $x, "x = $a/y − $b = $x."],
        };
    }

    private function polynomialDivision(int $n): array
    {
        $a = 2 + $n % 7; $b = $n + 2; $c = 3 + $n % 9; $r = 1 + $n % 5;
        $remainder = $a * $r ** 2 + $b * $r + $c;
        return ["Divide {$a}x² + {$b}x + $c by (x − $r). Find the constant remainder.", $remainder, "The remainder is the polynomial evaluated at x = $r, giving $remainder."];
    }

    private function depreciation(int $n): array
    {
        $residual = 500 + 20 * $n; $years = 3 + $n % 5; $annual = 300 + 11 * $n;
        $cost = $residual + $years * $annual; $elapsed = 1 + $n % ($years - 1);
        return $n % 2
            ? ["Equipment costs \$$cost with residual value \$$residual and useful life $years years. Find annual straight-line depreciation in dollars.", $annual, "(Cost − residual value) / useful life = $annual."]
            : ["Equipment costs \$$cost with residual value \$$residual and useful life $years years. Find its carrying amount after $elapsed complete years using straight-line depreciation, in dollars.", $cost - $elapsed * $annual, 'Cost − accumulated depreciation = '.($cost - $elapsed * $annual).'.'];
    }

    private function linearEquation(int $n): array
    {
        $x = $n - 12; $a = 3 + $n % 9; $b = $n + 7; $c = 1 + $n % ($a - 1); $d = ($a - $c) * $x + $b;
        return ["Solve {$a}x + $b = {$c}x + ($d). Find x.", $x, "({$a} − {$c})x = ".($d - $b).", so x = $x."];
    }

    private function binomial(int $n): array
    {
        $a = 1 + $n; $power = -(2 + $n % 6); $k = 1 + $n % 4;
        $coefficient = 1;
        for ($i = 1; $i <= $k; $i++) $coefficient = intdiv($coefficient * ($power - $i + 1), $i);
        $answer = $coefficient * $a ** $k;
        return ["For sufficiently small |x|, expand (1 + {$a}x)^($power). Find the coefficient of x^$k.", $answer, "Generalised binomial coefficient = $coefficient, multiplied by $a^$k gives $answer."];
    }

    private function cubic(int $n): array
    {
        $a = $n + 1; $b = $a + 1; $c = $b + 1;
        $sum = $a + $b + $c; $pair = $a * $b + $b * $c + $c * $a; $product = $a * $b * $c;
        return ["Given that x = $a is a root of x³ − {$sum}x² + {$pair}x − $product = 0, find the largest real root.", $c,
            "Dividing by (x − $a) gives the quadratic (x − $b)(x − $c), so the largest root is $c."];
    }

    private function inequality(int $n): array
    {
        $k = 2 + $n % 8; $b = $n + 3; $x = $n - 10; $c = $k * $x + $b;
        return $n % 2
            ? ["Solve {$k}x + $b < $c. Express the solution as x < p and enter p.", $x, "Subtract $b and divide by positive $k, giving x < $x."]
            : ["Solve −{$k}x + $b < ".(-$k * $x + $b).'. Express the solution as x > p and enter p.', $x, "Dividing by negative −$k reverses the inequality, giving x > $x."];
    }

    private function circle(int $n): array
    {
        $a = $n + 1; $b = 2 + $n % 9; $r = 3 + $n % 13;
        [$coordinate, $answer] = match ($n % 3) {0 => ['x-coordinate of the centre', $a], 1 => ['y-coordinate of the centre', -$b], 2 => ['radius', $r]};
        return ["The circle has equation (x − $a)² + (y + $b)² = ".($r ** 2).". Find its $coordinate.", $answer, "Centre ($a, −$b), radius $r."];
    }

    private function percentage(int $n): array
    {
        $amount = 100 + 20 * $n; $rate = 5 + $n % 25; $part = $amount * $rate / 100;
        return match ($n % 4) {
            0 => ["Calculate $rate% of $amount.", $part, "$amount × $rate / 100 = $part."],
            1 => ["Increase $amount by $rate%.", $amount + $part, 'Original + increase = '.($amount + $part).'.'],
            2 => ["A price of \$$amount is reduced by $rate%. Find the new price in dollars.", $amount - $part, 'Original − discount = '.($amount - $part).'.'],
            3 => ["Express $part as a percentage of $amount. Give the percentage as a number.", $rate, "$part / $amount × 100 = $rate."],
        };
    }

    private function pythagoras(int $n): array
    {
        $a = 3 * $n; $b = 4 * $n; $c = 5 * $n;
        return $n % 2
            ? ["A right-angled triangle has perpendicular sides $a cm and $b cm. Find the hypotenuse in cm.", $c, "√({$a}² + {$b}²) = $c."]
            : ["A right-angled triangle has hypotenuse $c cm and one perpendicular side $a cm. Find the other perpendicular side in cm.", $b, "√({$c}² − {$a}²) = $b."];
    }

    private function progression(int $n): array
    {
        $a = $n + 2; $d = 2 + $n % 7; $k = 3 + $n % 8; $r = 2 + $n % 3;
        return match ($n % 4) {
            0 => ["An arithmetic progression has first term $a and common difference $d. Find term number $k.", $a + ($k - 1) * $d, 'a + (n − 1)d = '.($a + ($k - 1) * $d).'.'],
            1 => ["An arithmetic progression has first term $a and common difference $d. Find the sum of the first $k terms.", $k * (2 * $a + ($k - 1) * $d) / 2, 'n(2a + (n − 1)d)/2 = '.($k * (2 * $a + ($k - 1) * $d) / 2).'.'],
            2 => ["A geometric progression has first term $a and common ratio $r. Find term number $k.", $a * $r ** ($k - 1), 'ar^(n − 1) = '.($a * $r ** ($k - 1)).'.'],
            3 => ["A geometric progression has first term $a and common ratio $r. Find the sum of the first $k terms.", $a * ($r ** $k - 1) / ($r - 1), 'a(r^n − 1)/(r − 1) = '.($a * ($r ** $k - 1) / ($r - 1)).'.'],
        };
    }

    private function rates(int $n): array
    {
        $rate = 5 + $n; $time = 2 + $n % 8;
        return match ($n % 3) {
            0 => ['A cyclist travels '.($rate * $time)." km in $time hours. Find the average speed in km/h.", $rate, "Distance / time = $rate."],
            1 => ["A tap fills a tank at $rate litres per minute. How many litres flow in $time minutes?", $rate * $time, 'Rate × time = '.($rate * $time).'.'],
            2 => ["A printer prints $rate pages per minute. How many minutes are needed to print ".($rate * $time).' pages?', $time, "Pages / rate = $time."],
        };
    }
}
