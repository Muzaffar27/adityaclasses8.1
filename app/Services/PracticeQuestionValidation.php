<?php

namespace App\Services;

use DomainException;

/** Recalculate independent practice answers from the actual prompt, never from the generator's seed. */
class PracticeQuestionValidation
{
    private ?array $patterns = null;

    public function __construct(private ExactMathAnswerService $maths, private GenerationReport $generation) {}

    public function inspect(array $snapshot): array
    {
        $content = $snapshot['content'] ?? [];
        $text = $content['text'] ?? '';
        $working = $snapshot['working'] ?? [];
        $answer = $snapshot['answer'] ?? '';
        if (!is_array($content) || !is_string($text) || !is_string($answer) || !is_array($working)
            || !array_is_list($working) || array_filter($working, fn ($step) => !is_string($step) || trim($step) === '')
            || ((!$text && empty($content['math'])) || !$working || trim($answer) === '')
            || preg_match('/\b(?:NaN|undefined|Infinity)\b|�/u', $text.' '.implode(' ', $working).' '.$answer)) {
            return ['status' => 'invalid', 'reason' => 'Missing content, working or answer, or invalid mathematical tokens.'];
        }
        $rule = $snapshot['rule'] ?? '';
        try {
            if ($rule === '') return ['status' => 'invalid', 'reason' => 'Missing generation rule.'];
            if (!str_starts_with($rule, 'independent_')) {
                return match ($this->generation->verifyVariation($snapshot)) {
                    true => ['status' => 'source_validated', 'reason' => 'Answer agrees with the existing source rule calculation.'],
                    false => ['status' => 'invalid', 'reason' => 'Answer disagrees with the source rule calculation.'],
                    null => ['status' => 'review_required', 'reason' => 'Source variation requires tutor verification.'],
                };
            }
            $rule = substr($rule, strlen('independent_'));
            // Keep new prompt templates in review until their calculation has been checked.
            $this->patterns ??= json_decode(file_get_contents(__DIR__.'/practice-validation-patterns.json'), true, 512, JSON_THROW_ON_ERROR);
            $stem = preg_split('/ Enter the (?:correct option number|number of the correct option)/', $text)[0];
            if (in_array($rule, ['chemistry_air', 'chemistry_states', 'chemistry_language', 'circulation', 'reproduction'], true)) {
                $choices = $this->choices($text, $rule === 'reproduction');
                $correct = rtrim(trim($working[0]), '.');
                $fact = $this->patterns['facts'][$rule][$stem] ?? null;
                if ($fact === null) return ['status' => 'review_required', 'reason' => 'New science question requires factual review.'];
                if ($fact !== $correct) return ['status' => 'invalid', 'reason' => 'The explanation disagrees with the reviewed science fact.'];
                $expected = array_search($correct, $choices, true);
                if ($expected === false || $answer !== (string) ($expected + 1)) {
                    return ['status' => 'invalid', 'reason' => 'The selected option does not match the worked explanation.'];
                }
                return ['status' => 'option_consistent', 'reason' => 'Unique choices and selected option agree with the explanation.'];
            }
            $pattern = preg_replace('/-?\d+(?:\.\d+)?/u', '#', $stem);
            if (!in_array($pattern, $this->patterns['templates'][$rule] ?? [], true)) {
                return ['status' => 'review_required', 'reason' => 'New question template needs independent validation.'];
            }
            $expected = $this->calculate($rule, $text);
            if ($expected === null || !is_finite($expected)) {
                return ['status' => 'review_required', 'reason' => 'No supported independent calculation for this prompt.'];
            }
            if (preg_match('/(?:to|rounded to)\s+(\d+|one|two|three|four)\s+decimal places?/i', $text, $rounding)) {
                $places = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4][$rounding[1]] ?? (int) $rounding[1];
                $expected = round($expected, $places);
            }
            [$numerator, $denominator] = $this->maths->literal($answer);
            if (abs($expected - $numerator / $denominator) > 1e-8 * max(1, abs($expected))) {
                return ['status' => 'invalid', 'reason' => 'Answer disagrees with independent calculation.', 'expected' => $expected];
            }
            if (!$this->numericWorkingAgrees($working, $places ?? null)) {
                return ['status' => 'invalid', 'reason' => 'A numeric equality in the worked solution is incorrect.'];
            }
            return ['status' => 'verified', 'reason' => 'Answer agrees with independent calculation.', 'expected' => $expected];
        } catch (DomainException|\ArithmeticError|\ValueError|\TypeError|\ErrorException $e) {
            return ['status' => 'invalid', 'reason' => 'Malformed or mathematically invalid question or answer.'];
        }
    }

    private function numericWorkingAgrees(array $working, ?int $places): bool
    {
        foreach ($working as $step) {
            foreach (preg_split('/(?<=\.)\s+|\n/u', $step) as $sentence) {
                $parts = explode('=', rtrim(trim($sentence), '.'));
                if (count($parts) < 2) continue;
                // Only assertions consisting entirely of arithmetic can be checked here.
                $values = array_map(fn ($part) => $this->arithmetic(trim($part)), $parts);
                for ($i = 1; $i < count($values); $i++) {
                    if ($values[$i - 1] === null || $values[$i] === null) continue;
                    $tolerance = $places === null ? 1e-8 * max(1, abs($values[$i])) : 0.5 * 10 ** -$places + 1e-8;
                    if (abs($values[$i - 1] - $values[$i]) > $tolerance) return false;
                }
            }
        }
        return true;
    }

    private function choices(string $text, bool $legacy = false): array
    {
        if ($legacy) {
            $options = explode(' Enter the correct option number. ', $text, 2)[1] ?? '';
            preg_match_all('/(?:^|\s)(\d+)\.\s+(.+?)(?=\s+\d+\.\s+|$)/u', $options, $matches);
        } else {
            preg_match_all('/(?:^|\s|\|)(\d+)\)\s*([^|]+?)(?=\s*\||$)/u', $text, $matches);
        }
        $choices = array_map(fn ($value) => rtrim(trim($value), '.'), $matches[2]);
        if (count($choices) < 2 || count(array_unique($choices)) !== count($choices)
            || array_map('intval', $matches[1]) !== range(1, count($choices))) {
            throw new DomainException('Malformed or repeated choices.');
        }
        return $choices;
    }

    private function calculate(string $rule, string $text): ?float
    {
        preg_match_all('/[−-]?\d+(?:\.\d+)?/u', $text, $numbers);
        $n = array_map(fn ($value) => (float) str_replace('−', '-', $value), $numbers[0]);
        [$a, $b, $c, $d, $e, $f] = array_pad(array_slice($n, 0, 6), 6, NAN);
        $has = fn ($pattern) => (bool) preg_match($pattern, $text);
        return match ($rule) {
            'decimal_arithmetic', 'decimal_multiply_divide', 'signed_numbers', 'bodmas' => $this->arithmetic(
                preg_replace('/^Calculate | using the order of operations\.$|\. Give your answer as a fraction\.$|\.$/u', '', $text)),
            'fraction_operations' => $this->fraction($text),
            'accounting_intro' => $has('/total assets/') ? $a + $b : $a - $b,
            'areas' => $has('/trapezium/') ? ($a + $b) * $c / 2 : ($has('/triangle/') ? $a * $b / 2
                : ($has('/rectangle/') ? $a * $b : ($has('/sector/') ? M_PI * $a ** 2 * $b / 360 : M_PI * $a ** 2))),
            'arithmetic_progression', 'progression' => $has('/geometric/') ? ($has('/sum/') ? $a * ($b ** $c - 1) / ($b - 1) : $a * $b ** ($c - 1))
                : ($has('/sum/') ? $c * (2 * $a + ($c - 1) * $b) / 2 : $a + ($c - 1) * $b),
            'binomial_expansion' => $this->combination($b, $c) * $a ** ($b - $c),
            'binomial_theorem' => $this->combination($c, $d) * $b ** $d,
            'cash_book' => $has('/discount allowed/') ? $a - $b : $a + $b - $c,
            'chemistry_atoms' => $has('/neutrons does/') ? $b - $a : ($has('/electrons does/') ? $a : $a + $b),
            'circle_equation' => $has('/x-coordinate/') ? $a : ($has('/y-coordinate/') ? -$b : sqrt($c)),
            'common_factor' => $this->gcd($a, $b),
            'completing_square' => $has('/Find p/') ? $a / 2 : $b - ($a / 2) ** 2,
            'conversion' => $this->conversion($text, $a),
            'coordinates' => $has('/gradient/') ? ($d - $b) / ($c - $a) : ($has('/x-coordinate/') ? ($a + $c) / 2 : ($b + $d) / 2),
            'cubic_equation' => $this->cubic($a, $b, $c, $d),
            'depreciation' => $has('/carrying amount/') ? $a - ($a - $b) * $d / $c : ($a - $b) / $c,
            'differentiation' => $has('/Differentiate/') ? $a * $b * $d ** ($b - 1) + $c : ($has('/gradient/') ? 2 * $a * $c + $b : 3 * $a * $c ** 2 + 2 * $b * $c),
            'double_entry' => $this->doubleEntry($text),
            'factorisation' => $a === $d && abs($a * ($c / $e) + $e - $b) < 1e-8 ? $c / $e : null,
            'financial_position' => $has('/current assets/') ? $b + $c + $d : ($has('/total assets/') ? $a + $b + $c + $d : $a + $b + $c + $d - $e - $f),
            'forces' => $has('/normal contact|limiting friction/') ? $a * $b : ($has('/Two blocks/') ? $c / ($a + $b) : abs($a - $b)),
            'functions' => $has('/inverse/') ? ($c - $b) / $a : ($has('/functions/') ? $a * $c ** 2 + $b : $a * $c + $b),
            'hcf_lcm' => $has('/LCM/') ? $a * $b / $this->gcd($a, $b) : $this->gcd($a, $b),
            'income_statement' => $has('/cost of sales/') ? $b + $c - $d : ($has('/gross profit/') ? $a - ($b + $c - $d) : $a - ($b + $c - $d) - $e),
            'indices' => $has('/×/u') ? $b + $d : ($has('/÷/u') ? $b - $d : $b * $c),
            'inequality' => ($a < 0) === $has('/x > p/') ? ($c - $b) / $a : null,
            'linear_equation' => ($d - $b) / ($a - $c),
            'logarithm' => log($b, $a) + ($has('/plus/') ? log($d, $c) : ($has('/minus/') ? -log($d, $c) : 0)),
            'nature_roots' => $has('/discriminant/') ? $b ** 2 - 4 * $a * $c : (($b ** 2 - 4 * $a * $c) > 0 ? 2 : (($b ** 2 - 4 * $a * $c) == 0 ? 1 : 0)),
            'partial_fraction' => $has('/Find A/') ? ($b - $a * $c) / ($d - $c) : $a - ($b - $a * $c) / ($d - $c),
            'percentage' => $has('/Increase/') ? $a * (1 + $b / 100) : ($has('/reduced/') ? $a * (1 - $b / 100) : ($has('/Express/') ? $a / $b * 100 : $a * $b / 100)),
            'physics_measurement' => $has('/Convert/') ? $a / 100 : ($has('/cylinder/') ? $b - $a : ($has('/pendulum/') ? $b / $a : ($has('/zero error/') ? $a - $b : $a * $b * $c))),
            'physics_motion' => $has('/accelerates/') ? ($b - $a) / $c : ($has('/speed-time graph/') ? $a * $b / 2 : ($has('/average speed/') ? $a / $b : $a * $b)),
            'poisson' => $this->poisson($a, $b, $text),
            'polynomial_division' => $a * $d ** 2 + $b * $d + $c,
            'proportion' => $has('/inversely/') ? $a * $b / $c : $b * $c / $a,
            'pythagoras' => $has('/has hypotenuse/') ? sqrt($a ** 2 - $b ** 2) : hypot($a, $b),
            'quadratics' => $has('/x-coordinate.*minimum|minimum point.*x-coordinate/') ? -$a / 2 : ($has('/y-coordinate/') ? $b - $a ** 2 / 4 : (-$a + sqrt($a ** 2 - 4 * $b)) / 2),
            'random_variables' => $has('/E\(X\)/') ? $c * $a - $d * $b : ($has('/Var\(X\)|variances/') ? $c ** 2 * $a + $d ** 2 * $b : ($has('/Poisson/') ? $a + $b : $a * $b * $c)),
            'rates' => $has('/average speed/') ? $a / $b : ($has('/minutes are needed/') ? $b / $a : $a * $b),
            'ratio' => $has('/smaller share/') ? $a * min($b, $c) / ($b + $c) : $b * $c / $a,
            'simultaneous_equations' => $has('/value of x/') ? (-$c * $e - $b * $f) / (-$a * $e - $b * $d) : ($a * $f - $c * $d) / (-$a * $e - $b * $d),
            'sine_angle' => rad2deg(asin($b * sin(deg2rad($c)) / $a)),
            'standard_form' => $has('/^Write/') ? $a / 10 ** $c : ($has('/÷/u') ? $c - $f : $c + $f),
            'straight_line_motion' => $has('/final speed/') ? $a + $b * $c : ($has('/starts at.*displacement/') ? $a * $c + $b * $c ** 2 / 2
                : ($has('/accelerates uniformly from/') ? ($b - $a) / $c : $a * $b)),
            'subject_formula' => $has('/y = \(x/') ? $b * $c - $a : ($has('/y = \d+\//') ? $a * $d / $c - $b : ($c - $b) / $a),
            'surds' => $has('/Rationalise/') ? $a / $b : ($has('/ \+ /') ? $a + $c : sqrt($a / $b)),
            'trial_balance' => $has('/Find capital/') ? $a + $b + $c - $d : ($has('/debit column/') ? $a + $b + $c : $a + $b),
            'trigonometry' => $has('/Find sin A|Find tan A/') ? $b / $a : ($has('/hypotenuse/') ? $a * sin(deg2rad($b)) : $a * tan(deg2rad($b))),
            'light' => $has('/plane mirror surface/') ? 90 - $a : 2 * $a,
            'math_revision' => $has('/price/') ? $a * (1 + $b / 100) : ($c - $b) / $a,
            'additional_revision' => $has('/gradient/') ? 2 * $a * $b : $c * $b * $a ** ($c - 1),
            'matrix' => $has('/determinant/') ? $a * $d - $b * $c : $a * $c + $b * $d,
            'similarity' => $has('/model/') ? $c * $b / $a : $c * ($b / $a) ** 2,
            'quadratic_formula' => ($a + sqrt($a ** 2 - 4 * ($b - $c))) / 2,
            'probability' => $has('/spinner/') ? ($b / $a) ** 2 : $a / ($a + $b),
            'locus' => $has('/equidistant/') ? ($a !== $c && $b === $d ? ($a + $c) / 2 : null) : 2 * $a,
            'statistics' => $has('/observations/') ? $a * $b : ($a + $b + $c) / 3,
            'vectors' => $has('/^Given/') ? $e * $a - $c : $c - $a,
            'circle_angles' => $has('/opposite arc/') ? $a / 2 : 180 - $a,
            'transforms' => $has('/^Reflect/') ? -$a : $a + $c,
            'solids' => $has('/cuboid/') ? $a * $b * $c : 6 * $a ** 2,
            'polygons' => $has('/total \d+/') ? $a / 180 + 2 : ($a - 2) * 180,
            'integration' => $has('/^Evaluate/') ? $a * ($c ** 2 - $b ** 2) / 2 : $a * ($d ** 2 - $b ** 2) / 2 + $c,
            'geometric' => $b ** 2 / $a,
            'permutation', 'combination', 'counting' => $a * ($a - 1) / ($has('/unordered/') ? 2 : 1),
            'complex' => $a * $c - $b,
            'differential' => $a * ($d ** 2 - $c ** 2) / 2 + $b,
            'iteration' => 2 * (2 * $a + $b) + $b,
            'normal_score' => ($c - $a) / $b,
            'binomial_mean' => $a * $b,
            'waiting_time' => $b / $a,
            'discrete' => $a * $c / $d + $b * $e / $f,
            'continuous' => ($a + $b) / 2,
            'sampling' => $b / sqrt($a),
            'test_statistic' => ($b - $a) / ($c / sqrt($d)),
            default => null,
        };
    }

    private function arithmetic(string $text): ?float
    {
        $text = preg_replace_callback('/(\d+)([²³])/u', fn ($matches) => (string) ((int) $matches[1] ** ($matches[2] === '²' ? 2 : 3)), $text);
        $result = $this->maths->suggest(['instructions' => 'Calculate', 'text' => $text]);
        $value = $result['exact_value'] ?? null;
        return $value ? $value['numerator'] / $value['denominator'] : null;
    }

    private function fraction(string $text): ?float
    {
        if (!preg_match('/Calculate (\d+\/\d+)\s*([+−×÷])\s*(\d+\/\d+)/u', $text, $matches)) return null;
        return $this->arithmetic('('.$matches[1].')'.$matches[2].'('.$matches[3].')');
    }

    private function gcd(int $a, int $b): int
    {
        while ($b) [$a, $b] = [$b, $a % $b];
        return abs($a);
    }

    private function combination(int $n, int $k): float
    {
        if ($k < 0 || $k > 100 || abs($n) > 100) throw new DomainException('Invalid binomial coefficients.');
        $value = 1;
        for ($i = 1; $i <= $k; $i++) $value *= ($n - $i + 1) / $i;
        return $value;
    }

    private function conversion(string $text, float $amount): ?float
    {
        if (!preg_match('/Convert [\d.]+ (.+?) to (.+?)\./u', $text, $matches)) return null;
        $factor = ['km:m' => 1000, 'kg:g' => 1000, 'L:mL' => 1000, 'h:min' => 60, 'm²:cm²' => 10000, 'm/s:km/h' => 3.6][$matches[1].':'.$matches[2]] ?? null;
        return $factor === null ? null : $amount * $factor;
    }

    private function cubic(float $root, float $sum, float $pair, float $product): ?float
    {
        $sum = abs($sum); $product = abs($product);
        if (abs($root ** 3 - $sum * $root ** 2 + $pair * $root - $product) > 1e-7) return null;
        $otherSum = $sum - $root;
        return max($root, ($otherSum + sqrt($otherSum ** 2 - 4 * $product / $root)) / 2);
    }

    private function poisson(float $mean, int $count, string $text): float
    {
        if ($mean < 0 || $count < 0 || $count > 100) throw new DomainException('Invalid Poisson parameters.');
        $term = $total = exp(-$mean);
        for ($i = 1; $i <= $count; $i++) {
            $term *= $mean / $i;
            $total += $term;
        }
        return str_contains($text, 'X =') ? $term : (str_contains($text, 'X >') ? 1 - $total : $total);
    }

    private function doubleEntry(string $text): ?float
    {
        $pairs = ['Paid rent' => ['Rent', 'Cash'], 'Bought goods' => ['Purchases', 'Cash'], 'Sold goods' => ['Cash', 'Sales'],
            'introduced' => ['Cash', 'Capital'], 'withdrew' => ['Drawings', 'Cash'], 'office equipment' => ['Office equipment', 'Bank']];
        $choices = $this->choices($text);
        foreach ($pairs as $phrase => $pair) {
            if (!str_contains($text, $phrase)) continue;
            $index = array_search($pair[str_contains($text, 'should be debited') ? 0 : 1], $choices, true);
            return $index === false ? null : $index + 1;
        }
        return null;
    }
}
