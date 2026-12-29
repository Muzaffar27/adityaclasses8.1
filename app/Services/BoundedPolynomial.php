<?php

namespace App\Services;

use DomainException;

/** Small exact integer polynomials for elementary algebra; no executable expression input. */
class BoundedPolynomial
{
    private array $tokens = [];
    private int $position = 0;

    public static function normalize(string $text): string
    {
        $text = preg_replace_callback('/[\x{1D434}-\x{1D44D}\x{1D44E}-\x{1D467}\x{210E}]/u', function ($match) {
            $codepoint = mb_ord($match[0]);
            if ($codepoint === 0x210E) return 'h';
            return $codepoint < 0x1D44E ? chr(65 + $codepoint - 0x1D434) : chr(97 + $codepoint - 0x1D44E);
        }, $text);
        return preg_replace('/\s+/u', '', strtr($text, ['−' => '-', '–' => '-', '×' => '*', '²' => '^2', '³' => '^3']));
    }

    public function parse(string $text): array
    {
        $text = self::normalize($text);
        if ($text === '' || strlen($text) > 200 || !preg_match('/^[a-zA-Z0-9()+*^\-]+$/D', $text)) {
            throw new DomainException('Unsupported polynomial.');
        }
        preg_match_all('/\d+|[a-zA-Z()+*^\-]/', $text, $matches);
        $this->tokens = $matches[0];
        $this->position = 0;
        $result = $this->expression();
        if ($this->position !== count($this->tokens)) throw new DomainException('Incomplete polynomial.');
        return $result;
    }

    private function expression(): array
    {
        $result = $this->product();
        while (in_array($this->peek(), ['+', '-'], true)) {
            $sign = $this->tokens[$this->position++] === '+' ? 1 : -1;
            $result = self::add($result, $this->product(), $sign);
        }
        return $result;
    }

    private function product(): array
    {
        $result = $this->factor();
        while (($next = $this->peek()) !== null && ($next === '*' || preg_match('/^[a-zA-Z(\d]/', $next))) {
            if ($next === '*') $this->position++;
            $result = self::multiply($result, $this->factor());
        }
        return $result;
    }

    private function factor(): array
    {
        $token = $this->tokens[$this->position++] ?? null;
        if ($token === '+' || $token === '-') return self::scale($this->factor(), $token === '-' ? -1 : 1);
        if ($token === '(') {
            $result = $this->expression();
            if ($this->peek() !== ')') throw new DomainException('Unbalanced polynomial.');
            $this->position++;
        } elseif ($token !== null && ctype_digit($token) && strlen($token) <= 6) {
            $result = self::clean(['' => (int) $token]);
        } elseif ($token !== null && preg_match('/^[a-zA-Z]$/D', $token)) {
            $result = [$token => 1];
        } else {
            throw new DomainException('Unexpected polynomial token.');
        }
        if ($this->peek() === '^') {
            $this->position++;
            $power = $this->tokens[$this->position++] ?? null;
            if (!in_array($power, ['1', '2', '3'], true)) throw new DomainException('Unsupported polynomial exponent.');
            $base = $result;
            for ($i = 1; $i < (int) $power; $i++) $result = self::multiply($result, $base);
        }
        return $result;
    }

    private function peek(): ?string
    {
        return $this->tokens[$this->position] ?? null;
    }

    public static function add(array $a, array $b, int $sign = 1): array
    {
        foreach ($b as $term => $coefficient) $a[$term] = ($a[$term] ?? 0) + $sign * $coefficient;
        return self::clean($a);
    }

    public static function scale(array $a, int $factor): array
    {
        return self::clean(array_map(fn ($value) => $value * $factor, $a));
    }

    public static function multiply(array $a, array $b): array
    {
        $result = [];
        foreach ($a as $left => $x) {
            foreach ($b as $right => $y) {
                $letters = str_split($left.$right);
                sort($letters);
                $term = implode('', $letters);
                $result[$term] = ($result[$term] ?? 0) + $x * $y;
            }
        }
        return self::clean($result);
    }

    private static function clean(array $terms): array
    {
        $terms = array_filter($terms, fn ($value) => $value !== 0);
        foreach ($terms as $term => $value) {
            if (strlen($term) > 3 || abs($value) > 10000000) throw new DomainException('Polynomial exceeds solver bounds.');
        }
        uksort($terms, fn ($a, $b) => strlen($b) <=> strlen($a) ?: strcmp($a, $b));
        return $terms;
    }

    public static function variables(array $terms): array
    {
        return array_values(array_unique(str_split(implode('', array_keys($terms)))));
    }

    public static function format(array $terms): string
    {
        $result = '';
        foreach ($terms as $term => $value) {
            $sign = $value < 0 ? '-' : ($result === '' ? '' : '+');
            $coefficient = abs($value);
            $letters = preg_replace_callback('/([a-zA-Z])\1+/', fn ($m) => $m[1].'^'.strlen($m[0]), $term);
            $result .= $sign.($term !== '' && $coefficient === 1 ? '' : $coefficient).$letters;
        }
        return $result === '' ? '0' : $result;
    }

    public static function gcd(int $a, int $b): int
    {
        while ($b !== 0) [$a, $b] = [$b, $a % $b];
        return abs($a);
    }

    public static function coefficientGcd(array $terms): int
    {
        return array_reduce($terms, fn ($gcd, $value) => self::gcd($gcd, $value), 0);
    }
}
