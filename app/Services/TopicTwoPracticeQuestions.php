<?php

namespace App\Services;

class TopicTwoPracticeQuestions
{
    public function supports(string $rule): bool
    {
        return in_array($rule, ['fraction_operations', 'simultaneous_equations', 'double_entry', 'random_variables', 'straight_line_motion'], true);
    }

    public function question(string $rule, int $n): array
    {
        return match ($rule) {
            'fraction_operations' => $this->fractions($n),
            'simultaneous_equations' => $this->equations($n),
            'double_entry' => $this->doubleEntry($n),
            'random_variables' => $this->randomVariables($n),
            'straight_line_motion' => $this->motion($n),
        };
    }

    private function fractions(int $n): array
    {
        $a = $n + 3; $b = $n + 9; $c = 1 + $n % 5; $d = 7 + $n % 4;
        [$operator, $numerator, $denominator] = match ($n % 4) {
            0 => ['+', $a * $d + $b * $c, $b * $d],
            1 => ['−', $a * $d - $b * $c, $b * $d],
            2 => ['×', $a * $c, $b * $d],
            3 => ['÷', $a * $d, $b * $c],
        };
        $gcdA = abs($numerator); $gcdB = $denominator;
        while ($gcdB !== 0) [$gcdA, $gcdB] = [$gcdB, $gcdA % $gcdB];
        $answer = intdiv($numerator, $gcdA).'/'.intdiv($denominator, $gcdA);
        return ["Calculate $a/$b $operator $c/$d. Give your answer as a fraction.", $answer,
            "Using fraction arithmetic gives $numerator/$denominator = $answer."];
    }

    private function equations(int $n): array
    {
        $x = $n - 10; $y = 3 + $n % 13;
        $a = 2 + $n % 4; $b = 1 + $n % 3; $c = 1 + $n % 5; $d = 2 + $n % 6;
        // The opposite signs of the y coefficients ensure a nonzero determinant.
        $r = $a * $x + $b * $y; $s = $c * $x - $d * $y;
        $variable = $n % 2 ? 'x' : 'y';
        return ["Solve the simultaneous equations {$a}x + {$b}y = $r and {$c}x − {$d}y = $s. Enter the value of $variable.",
            $variable === 'x' ? $x : $y, "Eliminating y gives x = $x. Substitution gives y = $y."];
    }

    private function doubleEntry(int $n): array
    {
        $amount = 50 + 17 * $n;
        [$transaction, $debit, $credit, $distractor] = match ($n % 6) {
            0 => ["Paid rent of \$$amount in cash", 'Rent', 'Cash', 'Capital'],
            1 => ["Bought goods for resale for \$$amount in cash", 'Purchases', 'Cash', 'Sales'],
            2 => ["Sold goods for \$$amount in cash under the periodic inventory system", 'Cash', 'Sales', 'Purchases'],
            3 => ["The owner introduced \$$amount in cash into the business", 'Cash', 'Capital', 'Drawings'],
            4 => ["The owner withdrew \$$amount in business cash for personal use", 'Drawings', 'Cash', 'Sales'],
            5 => ["Bought office equipment for \$$amount by bank transfer", 'Office equipment', 'Bank', 'Purchases'],
        };
        $askDebit = $n % 2 === 0;
        $correct = $askDebit ? $debit : $credit;
        $choices = [$askDebit ? $credit : $debit, $distractor];
        $position = ($n - 1) % 3;
        array_splice($choices, $position, 0, [$correct]);
        $side = $askDebit ? 'debited' : 'credited';
        return ["$transaction. Which account should be $side? Enter the correct option number. 1) {$choices[0]} | 2) {$choices[1]} | 3) {$choices[2]}",
            $position + 1, "Debit $debit and credit $credit by \$$amount."];
    }

    private function randomVariables(int $n): array
    {
        $a = 1 + $n % 4; $b = 2 + $n % 5; $m = 10 + $n; $r = 5 + $n % 9; $v = 2 + $n; $w = 3 + $n % 7;
        return match ($n % 5) {
            0 => ["E(X) = $m and E(Y) = $r. Find E({$a}X − {$b}Y).", $a * $m - $b * $r, "E = $a × $m − $b × $r = ".($a * $m - $b * $r).'.'],
            1 => ["X and Y are independent with Var(X) = $v and Var(Y) = $w. Find Var({$a}X + {$b}Y).", $a ** 2 * $v + $b ** 2 * $w, 'Variances add after squaring the coefficients = '.($a ** 2 * $v + $b ** 2 * $w).'.'],
            2 => ["X and Y are independent Poisson variables with means $m and $r. Find the mean of X + Y.", $m + $r, 'Add the two Poisson means = '.($m + $r).'.'],
            3 => ["X and Y are independent normal variables with variances $v and $w. Find the variance of {$a}X − {$b}Y.", $a ** 2 * $v + $b ** 2 * $w, 'Independent variances add even when subtracting variables = '.($a ** 2 * $v + $b ** 2 * $w).'.'],
            4 => ["X has a binomial distribution with $m trials and success probability 0.4. Find E({$a}X).", number_format($a * $m * 0.4, 1, '.', ''), 'E(X) = np; multiply by the coefficient to obtain '.number_format($a * $m * 0.4, 1, '.', '').'.'],
        };
    }

    private function motion(int $n): array
    {
        $u = 2 + $n; $a = 1 + $n % 5; $t = 2 + $n % 9;
        return match ($n % 5) {
            0 => ["A particle starts at $u m/s and accelerates uniformly at $a m/s² for $t seconds. Find its final speed in m/s.", $u + $a * $t, 'v = u + at = '.($u + $a * $t).'.'],
            1 => ["A particle starts at $u m/s and accelerates uniformly at $a m/s² for $t seconds. Find its displacement in metres.", $u * $t + 0.5 * $a * $t ** 2, 's = ut + ½at² = '.($u * $t + 0.5 * $a * $t ** 2).'.'],
            2 => ["A particle accelerates uniformly from $u m/s to ".($u + $a * $t)." m/s in $t seconds. Find its acceleration in m/s².", $a, "a = (v − u) / t = $a."],
            3 => ["A stone is dropped from rest. Take g = 10 m/s² and neglect air resistance. Find its speed after $t seconds, in m/s.", 10 * $t, 'v = gt = '.(10 * $t).'.'],
            4 => ["A velocity–time graph shows a constant velocity of $u m/s for $t seconds. Find the displacement in metres.", $u * $t, 'Area under graph = '.($u * $t).'.'],
        };
    }
}
