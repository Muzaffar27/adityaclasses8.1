<?php

namespace App\Services;

/** Bounded logarithmic equations and equivalent exact or correctly rounded solutions. */
class LogarithmicAnswerRules
{
    public function __construct(private ExactMathAnswerService $maths) {}

    public function suggest(array $content): ?array
    {
        if (($content['instructions'] ?? '') !== 'Solve for x.' || !empty($content['diagrams']) || !empty($content['math'])) return null;
        $text = preg_replace('/\s+/u', '', strtr($content['text'] ?? '', ['²' => '^2', '−' => '-']));
        if (preg_match('/^\(lnx\)\^2=(\d{1,3})$/D', $text, $match)) {
            $root = (int) sqrt((int) $match[1]);
            if ($root ** 2 !== (int) $match[1] || !$root) return null;
            $answer = 'x=e^'.$root.' or x=e^(-'.$root.')';
            $working = 'Take both square roots of the equation for ln x, then exponentiate.';
        } elseif (preg_match('/^lnx=lg([1-9]\d{0,2})$/D', $text, $match)) {
            $answer = 'x=e^(lg '.$match[1].')';
            $working = 'Exponentiate both sides using the natural exponential.';
        } elseif (preg_match('/^lg([1-9]\d{0,2})x=(\d)$/D', $text, $match)) {
            $answer = 'x='.(10 ** (int) $match[2]).'/'.$match[1];
            $working = 'Raise 10 to the given logarithm and divide by the coefficient of x.';
        } elseif (preg_match('/^lgx=([+-]?\d{1,2}(?:\.\d{1,3})?)$/D', $text, $match)) {
            $answer = 'x=10^('.$match[1].')';
            $working = 'Use the inverse of the base-ten logarithm.';
        } elseif (preg_match('/^ln([2-9])\*ln([1-9]\d?)x=(\d{1,2})$/D', $text, $match)) {
            $answer = 'x=e^('.$match[3].'/ln '.$match[1].')/'.$match[2];
            $working = 'Divide by the first natural logarithm, exponentiate, and divide by the coefficient of x.';
        } else return null;
        if ($this->solutions($answer) === null) return null;
        return ['supported' => true, 'generator' => 'local-logarithmic-solutions-v1', 'answer' => [
            'final_answer' => $answer, 'accepted_answers' => [$answer], 'working' => [$working.' '.$answer.'.'],
            'marks' => null, 'marking_method' => 'exact_symbolic', 'answer_form' => 'logarithmic_values', 'unit' => null, 'rubric' => [],
        ]];
    }

    public function compare(string $response, string $expected): ?bool
    {
        $target = $this->solutions($expected);
        $actual = $this->solutions($response);
        if ($target === null || $actual === null) return null;
        if (count($actual) !== count($target)) return false;
        foreach ($target as $index => $values) {
            foreach ($actual[$index] as $value) if (!$this->equivalent($value, $values[0])) return false;
        }
        return true;
    }

    private function solutions(string $text): ?array
    {
        if (strlen($text) > 300) return null;
        $text = strtr($text, ['\\left' => '', '\\right' => '', '\\(' => '', '\\)' => '', '\\ln' => 'ln', '\\lg' => 'lg', '\\approx' => '≈', '\\times' => '×', '−' => '-', '²' => '^2', '⁻²' => '^-2']);
        $text = preg_replace('/\^\{([^{}]+)\}/', '^($1)', $text);
        $solutions = [];
        foreach (preg_split('/\s+or\s+|[,;]/i', trim($text)) as $part) {
            $part = preg_replace('/^x\s*=\s*/i', '', trim($part));
            $values = [];
            foreach (preg_split('/\s*≈\s*/u', $part) as $expression) {
                $value = $this->value(preg_replace('/\s+/u', '', $expression));
                if ($value === null || $value <= 0 || $value > 1e10) return null;
                $values[] = $value;
            }
            if (count($values) > 2) return null;
            $solutions[] = $values;
        }
        usort($solutions, fn ($left, $right) => $left[0] <=> $right[0]);
        return $solutions ?: null;
    }

    private function value(string $text): ?float
    {
        // Keep exp(...) within the same bounded exponent grammar as e^(...).
        $text = preg_replace('/^exp\(([^()]+)\)(\/\d+)?$/D', 'e^($1)$2', $text);
        if ($rational = $this->maths->rationalResponse($text)) return $rational[0] / $rational[1];
        if (preg_match('/^([\d.]+)×10\^\(?([+-]?\d{1,2})\)?$/uD', $text, $match)) return (float) $match[1] * 10 ** (int) $match[2];
        if (!preg_match('/^(e|10)\^(?:\(([^()]+)\)|([+-]?\d+(?:\.\d+)?))(?:\/(\d+))?$/D', $text, $match)) return null;
        $exponent = $match[2] !== '' ? $match[2] : $match[3];
        if (preg_match('/^lg([1-9]\d{0,2})$/D', $exponent, $log)) $power = log10((int) $log[1]);
        elseif (preg_match('/^(\d{1,2})\/ln([2-9])$/D', $exponent, $log)) $power = (int) $log[1] / log((int) $log[2]);
        elseif (preg_match('/^[+-]?\d{1,2}(?:\.\d{1,6})?$/D', $exponent)) $power = (float) $exponent;
        else return null;
        $divisor = (int) ($match[4] ?? 1);
        if (!$divisor || abs($power) > 30) return null;
        return ($match[1] === 'e' ? exp($power) : 10 ** $power) / $divisor;
    }

    private function equivalent(float $actual, float $expected): bool
    {
        if (abs($actual - $expected) <= abs($expected) * 1e-12) return true;
        $magnitude = (int) floor(log10($expected));
        for ($digits = 3; $digits <= 6; $digits++) {
            if (abs($actual - round($expected, $digits - 1 - $magnitude)) <= abs($expected) * 1e-12) return true;
        }
        return false;
    }
}
