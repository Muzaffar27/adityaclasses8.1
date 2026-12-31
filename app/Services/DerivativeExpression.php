<?php

namespace App\Services;

use DomainException;

/** Exact, bounded identities for derivatives made of rational powers and products. */
class DerivativeExpression
{
    // Exponents of x are in units of 1/420. The low bit of each term key
    // represents one occurrence of a single reviewed polynomial square root.
    private const SCALE = 420;
    private const LIMIT = 2000000000000000;
    private array $tokens = [];
    private int $position = 0;
    private ?array $radicand = null;
    private bool $nonnegativeX = false;
    private bool $reference = true;

    public function compare(string $response, string $expected): ?bool
    {
        try {
            $target = $this->parse($expected);
            $this->reference = false;
            $actual = $this->parse($response);
            if ($target === $actual) return true;
            return $this->multiply($actual[0], $target[1]) === $this->multiply($target[0], $actual[1]);
        } catch (DomainException|\ArithmeticError) {
            return null;
        }
    }

    private function parse(string $text): array
    {
        if (strlen($text) > 600) throw new DomainException('Expression is too long.');
        $text = trim(str_replace(['\\left', '\\right', '\\,', '\\;', '\\!', '\\ ', '\\times', '\\cdot', '×', '−', '–', '\\dfrac', '\\tfrac', '\\frac', '\\sqrt', '√'],
            ['', '', '', '', '', '', '*', '*', '*', '-', '-', 'frac', 'frac', 'frac', 'sqrt', 'sqrt'], $text));
        $text = preg_replace('/^(?:dy\s*\/\s*dx|frac\{dy\}\{dx\}|f\x27\(x\)|y\x27)\s*=\s*/i', '', $text);
        $text = preg_replace_callback('/[⁻⁰¹²³⁴⁵⁶⁷⁸⁹]+/u', fn ($match) => '^'.strtr($match[0], ['⁻'=>'-', '⁰'=>'0', '¹'=>'1', '²'=>'2', '³'=>'3', '⁴'=>'4', '⁵'=>'5', '⁶'=>'6', '⁷'=>'7', '⁸'=>'8', '⁹'=>'9']), $text);
        $text = preg_replace('/\s+/u', '', $text);
        preg_match_all('/\d+(?:\.\d+)?|sqrt|frac|x|[+*\/(){}\[\]^\-]/', $text, $matches);
        $this->tokens = $matches[0]; $this->position = 0;
        if (count($this->tokens) > 180 || implode('', $this->tokens) !== $text || !$this->tokens) throw new DomainException('Unsupported derivative notation.');
        $result = $this->sum();
        if ($this->peek() !== null) throw new DomainException('Incomplete derivative expression.');
        return $result;
    }

    private function sum(): array
    {
        $value = $this->product();
        while (in_array($this->peek(), ['+', '-'], true)) {
            $subtract = $this->take() === '-';
            $right = $this->product();
            $value = $this->normalise($this->add($this->multiply($value[0], $right[1]), $this->multiply($right[0], $value[1]), $subtract ? -1 : 1), $this->multiply($value[1], $right[1]));
        }
        return $value;
    }

    private function product(): array
    {
        $value = $this->unary();
        while (in_array($this->peek(), ['*', '/', 'x', '(', '{', 'sqrt', 'frac'], true)) {
            $operator = in_array($this->peek(), ['*', '/'], true) ? $this->take() : '*';
            $right = $this->unary();
            if ($operator === '/') $right = $this->normalise($right[1], $right[0]);
            $value = $this->times($value, $right);
        }
        return $value;
    }

    private function unary(): array
    {
        if ($this->peek() === '+') { $this->take(); return $this->unary(); }
        if ($this->peek() === '-') {
            $this->take(); $value = $this->unary();
            return $this->normalise(array_map(fn ($c) => -$c, $value[0]), $value[1]);
        }
        $value = $this->primary();
        if ($this->peek() === '^') {
            $this->take(); [$n, $d] = $this->exponent();
            $value = $this->power($value, $n, $d);
        }
        return $value;
    }

    private function primary(): array
    {
        $token = $this->take();
        if ($token === 'x') return [[2*self::SCALE => 1], [0 => 1]];
        if ($token === '(' || $token === '{') {
            $value = $this->sum(); $this->expect($token === '(' ? ')' : '}');
            return $value;
        }
        if ($token === 'frac') {
            $this->expect('{'); $n = $this->sum(); $this->expect('}');
            $this->expect('{'); $d = $this->sum(); $this->expect('}');
            return $this->times($n, $this->normalise($d[1], $d[0]));
        }
        if ($token === 'sqrt') {
            $degree = 2;
            if ($this->peek() === '[') { $this->take(); $degree = (int) $this->take(); $this->expect(']'); }
            return $this->power($this->primary(), 1, $degree);
        }
        if (!preg_match('/^\d{1,9}(?:\.\d{1,6})?$/D', $token)) throw new DomainException('Unsupported derivative term.');
        $parts = explode('.', $token);
        $denom = isset($parts[1]) ? 10 ** strlen($parts[1]) : 1;
        return $this->normalise([0 => (int) implode('', $parts)], [0 => $denom]);
    }

    private function exponent(): array
    {
        $open = in_array($this->peek(), ['(', '{'], true) ? $this->take() : null;
        $sign = 1;
        if ($this->peek() === '-') { $this->take(); $sign = -1; }
        $numerator = $this->take();
        $denominator = 1;
        if ($open && $numerator === 'frac') {
            $this->expect('{'); $numerator = $this->take(); $this->expect('}');
            $this->expect('{'); $value = $this->take(); $this->expect('}');
            if (!preg_match('/^[1-9]\d?$/D', $value)) throw new DomainException('Unsupported fractional exponent.');
            $denominator = (int) $value;
        } elseif ($open && $this->peek() === '/') {
            $this->take(); $value = $this->take();
            if (!preg_match('/^[1-9]\d?$/D', $value)) throw new DomainException('Unsupported fractional exponent.');
            $denominator = (int) $value;
        }
        if (!preg_match('/^\d{1,2}$/D', $numerator)) throw new DomainException('Unsupported exponent.');
        if ($open) $this->expect($open === '(' ? ')' : '}');
        $gcd = BoundedPolynomial::gcd((int) $numerator, $denominator);
        return [$sign*intdiv((int) $numerator, $gcd), intdiv($denominator, $gcd)];
    }

    private function power(array $value, int $n, int $d): array
    {
        if (!$d || abs($n) > 24 || self::SCALE % $d !== 0) throw new DomainException('Exponent exceeds derivative bounds.');
        if ($n < 0) {
            $positive = $this->power($value, -$n, $d);
            return $this->normalise($positive[1], $positive[0]);
        }
        if ($d === 1) {
            if (!$n && !$value[0]) throw new DomainException('Undefined zero power.');
            $result = [[0 => 1], [0 => 1]];
            for ($i = 0; $i < $n; $i++) $result = $this->times($result, $value);
            return $result;
        }
        if (count($value[0]) === 1 && count($value[1]) === 1 && !(array_key_first($value[0]) & 1) && !(array_key_first($value[1]) & 1)) {
            $exponent = intdiv(array_key_first($value[0])-array_key_first($value[1]), 2);
            if ($exponent && $d % 2 === 0) {
                if ($this->reference && abs($exponent) === self::SCALE) $this->nonnegativeX = true;
                if (!$this->nonnegativeX) throw new DomainException('Even root needs a restricted domain.');
            }
            if (($exponent*$n) % $d) throw new DomainException('Fractional exponent exceeds exact bounds.');
            $top = $this->integerRoot(reset($value[0]), $d); $bottom = $this->integerRoot(reset($value[1]), $d);
            $term = intdiv($exponent*$n, $d)*2;
            $topPower = $top ** $n; $bottomPower = $bottom ** $n;
            if (!is_int($topPower) || !is_int($bottomPower)) throw new DomainException('Root coefficient exceeds derivative bounds.');
            return $this->normalise([$term => $topPower], [0 => $bottomPower]);
        }
        if ($d !== 2 || $n % 2 !== 1 || $value[1] !== [0 => 1]) throw new DomainException('Unsupported non-monomial root.');
        $poly = $value[0];
        foreach (array_keys($poly) as $term) if ($term % (2*self::SCALE) !== 0) throw new DomainException('Nested radical not supported.');
        // Extract small common perfect-square factors, so e.g. sqrt(4x+8)
        // and 2sqrt(x+2) share the same radical without approximate matching.
        $common = BoundedPolynomial::coefficientGcd($poly);
        $outside = 1;
        for ($factor = 2; $factor <= 100 && $factor*$factor <= $common; $factor++) {
            while ($common % ($factor*$factor) === 0) {
                $common = intdiv($common, $factor*$factor);
                $outside *= $factor;
            }
        }
        $poly = array_map(fn ($coefficient) => intdiv($coefficient, $outside*$outside), $poly);
        if ($this->radicand === null && $this->reference) $this->radicand = $poly;
        if ($this->radicand !== $poly) throw new DomainException('Unrecognised radical base.');
        $root = [[1 => $outside], [0 => 1]];
        return $this->times($root, $this->power($value, intdiv($n, 2), 1));
    }

    private function integerRoot(int $value, int $degree): int
    {
        if ($value === 1) return 1;
        if ($value <= 0) throw new DomainException('Unsupported root coefficient.');
        $root = (int) round($value ** (1/$degree));
        if ($root ** $degree !== $value) throw new DomainException('Inexact root coefficient.');
        return $root;
    }

    private function times(array $a, array $b): array
    {
        return $this->normalise($this->multiply($a[0], $b[0]), $this->multiply($a[1], $b[1]));
    }

    private function normalise(array $numerator, array $denominator): array
    {
        $numerator = $this->clean($numerator); $denominator = $this->clean($denominator);
        if (!$denominator) throw new DomainException('Division by zero.');
        if (!$numerator) return [[], [0 => 1]];
        $gcd = 0;
        foreach ([...array_values($numerator), ...array_values($denominator)] as $coefficient) $gcd = BoundedPolynomial::gcd($gcd, $coefficient);
        if (reset($denominator) < 0) $gcd = -$gcd;
        $shift = min(array_key_first($numerator) & ~1, array_key_first($denominator) & ~1);
        $normalise = function (array $poly) use ($gcd, $shift) {
            $result = [];
            foreach ($poly as $term => $coefficient) $result[$term-$shift] = intdiv($coefficient, $gcd);
            return $this->clean($result);
        };
        return [$normalise($numerator), $normalise($denominator)];
    }

    private function add(array $a, array $b, int $sign = 1): array
    {
        foreach ($b as $term => $coefficient) $a[$term] = ($a[$term] ?? 0) + $sign*$coefficient;
        return $this->clean($a);
    }

    private function multiply(array $a, array $b): array
    {
        $result = [];
        foreach ($a as $left => $x) foreach ($b as $right => $y) {
            $term = $left+$right;
            $coefficient = $x*$y;
            if (!is_int($coefficient) || abs($coefficient) > self::LIMIT) throw new DomainException('Coefficient exceeds derivative bounds.');
            if (($left & 1) && ($right & 1)) {
                foreach ($this->radicand ?? throw new DomainException('Unknown radical') as $power => $factor) {
                    $index = $term-2+$power;
                    $result[$index] = ($result[$index] ?? 0)+$coefficient*$factor;
                }
            } else $result[$term] = ($result[$term] ?? 0)+$coefficient;
        }
        return $this->clean($result);
    }

    private function clean(array $poly): array
    {
        $poly = array_filter($poly, fn ($value) => $value !== 0);
        if (count($poly) > 120) throw new DomainException('Derivative expression exceeds term bounds.');
        foreach ($poly as $term => $coefficient) if (!is_int($coefficient) || abs($coefficient) > self::LIMIT || abs($term) > 84000) throw new DomainException('Derivative expression exceeds exact bounds.');
        ksort($poly);
        return $poly;
    }

    private function peek(): ?string { return $this->tokens[$this->position] ?? null; }
    private function take(): string { return $this->tokens[$this->position++] ?? throw new DomainException('Incomplete derivative.'); }
    private function expect(string $token): void { if ($this->take() !== $token) throw new DomainException('Unbalanced derivative expression.'); }
}
