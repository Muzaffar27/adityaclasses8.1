<?php

namespace App\Services;

class TopicThreePracticeQuestions
{
    public function supports(string $rule): bool
    {
        return in_array($rule, ['hcf_lcm', 'logarithm', 'surds', 'trial_balance'], true);
    }

    public function question(string $rule, int $n): array
    {
        return match ($rule) {
            'hcf_lcm' => $this->hcfLcm($n),
            'logarithm' => $this->logarithm($n),
            'surds' => $this->surds($n),
            'trial_balance' => $this->trialBalance($n),
        };
    }

    private function hcfLcm(int $n): array
    {
        $factor = 2 + $n % 9; $a = $factor * ($n + 2); $b = $factor * ($n + 3);
        if ($n % 2 === 0) return ["Find the highest common factor (HCF) of $a and $b.", $factor, 'The remaining factors are consecutive integers and therefore coprime. HCF = '.$factor.'.'];
        $lcm = $a * intdiv($b, $factor);
        return ["Find the lowest common multiple (LCM) of $a and $b.", $lcm, "LCM = $a × $b ÷ $factor = $lcm."];
    }

    private function logarithm(int $n): array
    {
        $base = 2 + $n % 11; $a = 2 + intdiv($n, 10); $b = 1 + $n % 5;
        $x = $base ** $a; $y = $base ** $b;
        return match ($n % 3) {
            0 => ["Evaluate log base $base of $x.", $a, "$base^$a = $x."],
            1 => ["Evaluate log base $base of $x plus log base $base of $y.", $a + $b, "Add the logarithms: $a + $b = ".($a + $b).'.'],
            2 => ["Evaluate log base $base of $x minus log base $base of $y.", $a - $b, "Subtract the logarithms: $a − $b = ".($a - $b).'.'],
        };
    }

    private function surds(int $n): array
    {
        $a = 2 + $n; $b = 1 + $n % 7; $r = [2, 3, 5, 6, 7, 10, 11, 13][$n % 8];
        return match ($n % 3) {
            0 => ["Simplify √".($a ** 2 * $r)." to the form k√$r. Find k.", $a, "√({$a}² × $r) = {$a}√$r."],
            1 => ["Simplify {$a}√$r + {$b}√$r to the form k√$r. Find k.", $a + $b, 'Add the coefficients: '.($a + $b).'.'],
            2 => ["Rationalise ".($a * $r)."/√$r to the form k√$r. Find k.", $a, 'Multiply numerator and denominator by the surd, then cancel the radicand. k = '.$a.'.'],
        };
    }

    private function trialBalance(int $n): array
    {
        $cash = 500 + 13 * $n; $purchases = 800 + 17 * $n; $equipment = 1500 + 31 * $n; $sales = 1100 + 19 * $n;
        $capital = $cash + $purchases + $equipment - $sales;
        return match ($n % 3) {
            0 => ["A trial balance has debit balances: cash \$$cash, purchases \$$purchases and equipment \$$equipment. Its credit balances are sales \$$sales and capital. Find capital in dollars.", $capital, 'Total debits minus sales credit = '.$capital.'.'],
            1 => ["A trial balance has cash \$$cash, purchases \$$purchases and equipment \$$equipment as its only debit balances. Find the debit column total in dollars.", $cash + $purchases + $equipment, 'Add all debit balances = '.($cash + $purchases + $equipment).'.'],
            2 => ["A trial balance has credit balances for sales \$$sales and capital \$$capital only. Find its credit column total in dollars.", $sales + $capital, 'Add all credit balances = '.($sales + $capital).'.'],
        };
    }
}
