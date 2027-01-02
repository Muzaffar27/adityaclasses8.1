<?php

namespace App\Services;

use DomainException;

/** Bounded comparisons, with the required answer form checked as well as equivalence. */
class AutomaticAlgebraAnswer
{
    public const MULTIPART_FORMS = ['labelled_results', 'named_results', 'number_set', 'log_multiple', 'progression_power', 'pi_interval', 'asset_depreciation', 'two_year_depreciation'];
    public const FORMS = [...VideoMathAnswer::FORMS, 'circle_measurements', 'chain_cosine', 'primitive_with_constant', 'variable_values', 'inequality', 'expanded_polynomial', 'factorised_polynomial', 'index_form', 'standard_form', 'simplified_surd', 'rearranged_formula', 'gradient_direction', 'monomial', 'multiple_choice', 'labelled_numbers', 'proportionality', 'rounded_values', 'expanded_binomial', 'ascending_binomial', 'pi_multiple', 'statistics_summary', 'double_entry', 'ledger_entry', 'completed_square', 'polygon_name', 'measurement_pair', 'angle_values', 'labelled_counts', 'labelled_ratios', 'reciprocal_power', 'exact_measurement_pair', 'expanded_area', 'labelled_quantities', 'quantity_pair', 'inverse_function', 'function_parts', 'logarithmic_values', 'derivative_expression', 'rounded_angle_values', 'sine_parameters', 'cosine_parameters', 'grouped_statistics', ...self::MULTIPART_FORMS, ...RemainingWorksheetAnswerRules::FORMS, 'trial_balance', ...FinancialStatementAnswerRules::FORMS, 'cash_account', 'three_column_cash_book', 'reviewed_short_answer', 'verified_proof', 'progression_proof', 'graph_sketch'];

    public function __construct(private ExactMathAnswerService $maths) {}

    public function verifiedKey(array $content, array $suggestion): ?array
    {
        if (!($suggestion['supported'] ?? false) || (!empty($content['diagrams']) && ($suggestion['generator'] ?? null) !== VerifiedDiagramAnswerRules::VERSION)
            || !in_array($suggestion['answer']['marking_method'] ?? null, ['tutor_review', 'exact_symbolic'], true)) return null;
        $instruction = trim(preg_replace('/\s+/u', ' ', $content['instructions'] ?? ''));
        $form = match (true) {
            $instruction === 'Exact Answers in Terms of π' && ($suggestion['answer']['unit'] ?? null) === 'cm²' => 'pi_multiple',
            ($suggestion['answer']['marking_method'] ?? null) === 'exact_symbolic' => $suggestion['answer']['answer_form'] ?? null,
            (bool) preg_match('/^Express the following in standard form\.?$/i', $instruction) => 'standard_form',
            (bool) preg_match('/^Make [a-z] the subject of the formula\.$/i', $instruction) => 'rearranged_formula',
            $instruction === 'Find the equation connecting the two given variables.' => 'rearranged_formula',
            $instruction === 'Rewrite the following statements using (i) the symbols ∝ and (ii) as an equation with constant k.' => 'proportionality',
            $instruction === 'Solve the equation, giving your answers correct to 2 decimal places.' => 'rounded_values',
            $instruction === 'Find the gradient of the line joining the two points. State whether the line is inclined upwards, inclined downwards, horizontal or vertical.' => 'gradient_direction',
            (bool) preg_match('/^Find the (?:HCF|LCM) of(?: the following)?[.:]?$/i', $instruction) => 'monomial',
            (bool) preg_match('/^Factorise(?: the following)?[.:]?$/i', $instruction) => 'factorised_polynomial',
            (bool) preg_match('/^(?:A\. Question 1: )?Expand(?: and simplify)?(?: the followings?)?[.:]?$/i', $instruction) => 'expanded_polynomial',
            (bool) preg_match('/^Solve the (?:following )?inequality[.:]?$/i', $instruction) => 'inequality',
            $instruction === 'Simplify and evaluate where possible.' => 'monomial',
            $instruction === '' && (bool) preg_match('/^Write y\s*=.+ in the form y\s*=\s*a\(x\s*[−-]\s*h\)²\s*\+\s*k\.$/uD', $content['text'] ?? '') => 'completed_square',
            $instruction === '' && (bool) preg_match('/(?:-sided polygon\?|Name the polygon\.)$/iD', $content['text'] ?? '') => 'polygon_name',
            (bool) preg_match('/^Solve (?:the simultaneous equations:|the following simultaneous equations using substitution method\.|the (?:followings?|cubic) equations?[.:]?)$/i', $instruction) => 'variable_values',
            default => null,
        };
        if ($form === null) return null;
        $answer = $suggestion['answer']['final_answer'];
        if ($form === 'pi_multiple') {
            if ($this->piValue($answer, 'cm²') === null) return null;
            return array_replace($suggestion['answer'], ['marking_method' => 'exact_symbolic', 'answer_form' => $form, 'unit_optional' => $suggestion['answer']['unit_optional'] ?? true, 'rubric' => []]);
        }
        if (!empty($suggestion['answer']['unit'])) return null;
        if (in_array($form, RemainingWorksheetAnswerRules::FORMS, true)) return (new RemainingWorksheetAnswerRules($this->maths))->compare($answer,$answer,$form) === true ? $suggestion['answer'] : null;
        if ($form === 'trial_balance') return (new TrialBalanceAnswerRules())->compare($answer,$answer) === true ? $suggestion['answer'] : null;
        if ($form === 'cash_account') return (new CashAccountAnswerRules())->compare($answer,$answer) === true ? $suggestion['answer'] : null;
        if ($form === 'reviewed_short_answer') return (new ReviewedShortAnswerRules())->compare($answer,$answer) === true ? $suggestion['answer'] : null;
        if ($form === 'verified_proof') return (new VerifiedProofAnswerRules())->compare($answer,$answer) === true ? $suggestion['answer'] : null;
        if ($form === 'progression_proof') return (new ProgressionProofRules())->compare($answer,$answer) === true ? $suggestion['answer'] : null;
        if ($form === 'graph_sketch') return (new GraphSketchAnswerRules())->matchesReference($answer,$answer) ? $suggestion['answer'] : null;
        if ($form === 'three_column_cash_book') return (new ThreeColumnCashBookRules())->compare($answer,$answer) === true ? $suggestion['answer'] : null;
        if (in_array($form, FinancialStatementAnswerRules::FORMS, true)) return (new FinancialStatementAnswerRules())->compare($answer,$answer,$form) === true ? $suggestion['answer'] : null;
        if (in_array($form, self::MULTIPART_FORMS, true)) return (new MultipartAnswerRules($this->maths))->compare($answer,$answer,$form) === true ? $suggestion['answer'] : null;
        if ($form === 'derivative_expression') return (new DerivativeAnswerRules())->compare($answer, $answer) === true ? $suggestion['answer'] : null;
        if ($form === 'rounded_angle_values') return $this->roundedAngles($answer, $answer) === true ? $suggestion['answer'] : null;
        if (in_array($form, ['sine_parameters', 'cosine_parameters'], true)) return $this->curveParameters($answer, $answer, $form) === true ? $suggestion['answer'] : null;
        if ($form === 'grouped_statistics') return $this->groupedStatistics($answer, $answer) === true ? $suggestion['answer'] : null;
        if ($form === 'logarithmic_values') return (new LogarithmicAnswerRules($this->maths))->compare($answer, $answer) === true ? $suggestion['answer'] : null;
        if (in_array($form, ['double_entry', 'ledger_entry'], true)) return (new AccountingAnswerRules())->compare($answer, $answer, $form) === true ? $suggestion['answer'] : null;
        if ($form === 'multiple_choice') return VerifiedChoiceAnswerRules::compare($answer, $answer) === true ? $suggestion['answer'] : null;
        if ($form === 'statistics_summary') return (new StructuredNumericAnswerRules($this->maths))->compareSummary($answer, $answer) === true ? $suggestion['answer'] : null;
        if ($form === 'measurement_pair') return (new StructuredNumericAnswerRules($this->maths))->compareMeasurements($answer, $answer) === true ? $suggestion['answer'] : null;
        if ($form === 'exact_measurement_pair') return (new StructuredNumericAnswerRules($this->maths))->compareMeasurements($answer, $answer, false) === true ? $suggestion['answer'] : null;
        if ($form === 'monomial' ? $this->maths->practiceTermMatches($answer, $answer) !== true : $this->canonical($answer, $form) === null) return null;
        return array_replace($suggestion['answer'], ['marking_method' => 'exact_symbolic', 'answer_form' => $form, 'rubric' => []]);
    }

    public function compare(string $response, array $key): ?bool
    {
        $form = $key['answer_form'] ?? '';
        if (in_array($form, ['chain_cosine', 'primitive_with_constant'], true)) return WorksheetCalculusAnswer::compare($response, $key['final_answer'], $form);
        if ($form === 'circle_measurements') return CircleMeasurementAnswer::compare($response, $key['final_answer']);
        if (in_array($form, VideoMathAnswer::FORMS, true)) return VideoMathAnswer::compare($response, $key['final_answer'], $form);
        if (in_array($form, RemainingWorksheetAnswerRules::FORMS, true)) return (new RemainingWorksheetAnswerRules($this->maths))->compare($response,$key['final_answer'] ?? '',$form);
        if ($form === 'trial_balance') return (new TrialBalanceAnswerRules())->compare($response,$key['final_answer'] ?? '');
        if ($form === 'cash_account') return (new CashAccountAnswerRules())->compare($response,$key['final_answer'] ?? '');
        if ($form === 'reviewed_short_answer') return (new ReviewedShortAnswerRules())->compare($response,$key['final_answer'] ?? '');
        if ($form === 'verified_proof') return (new VerifiedProofAnswerRules())->compare($response,$key['final_answer'] ?? '');
        if ($form === 'progression_proof') return (new ProgressionProofRules())->compare($response,$key['final_answer'] ?? '');
        if ($form === 'graph_sketch') return (new GraphSketchAnswerRules())->compare($response,$key['final_answer'] ?? '');
        if ($form === 'three_column_cash_book') return (new ThreeColumnCashBookRules())->compare($response,$key['final_answer'] ?? '');
        if (in_array($form, FinancialStatementAnswerRules::FORMS, true)) return (new FinancialStatementAnswerRules())->compare($response,$key['final_answer'] ?? '',$form);
        if (in_array($form, self::MULTIPART_FORMS, true)) return (new MultipartAnswerRules($this->maths))->compare($response,$key['final_answer'] ?? '',$form);
        if ($form === 'derivative_expression') return (new DerivativeAnswerRules())->compare($response, $key['final_answer'] ?? '');
        if ($form === 'rounded_angle_values') return $this->roundedAngles($response, $key['final_answer'] ?? '');
        if (in_array($form, ['sine_parameters', 'cosine_parameters'], true)) return $this->curveParameters($response, $key['final_answer'] ?? '', $form);
        if ($form === 'grouped_statistics') return $this->groupedStatistics($response, $key['final_answer'] ?? '');
        if ($form === 'logarithmic_values') return (new LogarithmicAnswerRules($this->maths))->compare($response, $key['final_answer'] ?? '');
        if (in_array($form, ['double_entry', 'ledger_entry'], true)) return (new AccountingAnswerRules())->compare($response, $key['final_answer'] ?? '', $form);
        if ($form === 'pi_multiple') {
            $expected = $this->piValue($key['final_answer'] ?? '', $key['unit'] ?? '');
            return $expected === null ? null : $this->piValue($response, $key['unit'] ?? '', !($key['unit_optional'] ?? false)) === $expected;
        }
        if ($form === 'multiple_choice') return VerifiedChoiceAnswerRules::compare($response, $key['final_answer'] ?? '');
        if ($form === 'statistics_summary') return (new StructuredNumericAnswerRules($this->maths))->compareSummary($response, $key['final_answer'] ?? '');
        if ($form === 'measurement_pair') return (new StructuredNumericAnswerRules($this->maths))->compareMeasurements($response, $key['final_answer'] ?? '');
        if ($form === 'exact_measurement_pair') return (new StructuredNumericAnswerRules($this->maths))->compareMeasurements($response, $key['final_answer'] ?? '', false);
        if ($form === 'monomial') return $this->maths->practiceTermMatches($response, $key['final_answer'] ?? '');
        $expected = $this->canonical($key['final_answer'] ?? '', $form);
        if ($expected === null) return null;
        $actual = $this->canonical($response, $form, $expected);
        if ($actual === null && $form === 'rearranged_formula') return null;
        return $actual !== null && $actual === $expected;
    }

    private function canonical(string $text, string $form, ?array $expected = null): ?array
    {
        if (strlen($text) > 500) return null;
        $text = trim(str_replace(['\\(', '\\)', '\\left', '\\right', '\\quad', '\\qquad', '\\,', '\\;', '\\!', '−', '–'], ['', '', '', '', ' ', ' ', ' ', ' ', '', '-', '-'], $text));
        $text = preg_replace('/\\\\(?:text|mathrm)\s*\{(and|or)\}/i', ' $1 ', $text);
        $text = strtr($text, ['\\leq' => '≤', '\\le' => '≤', '\\geq' => '≥', '\\ge' => '≥', '\\lt' => '<', '\\gt' => '>']);
        try {
            return match ($form) {
                'variable_values' => $this->assignments($text, $expected),
                'inequality' => $this->inequality($text),
                'expanded_polynomial' => $this->expanded($this->polynomialText($text)),
                'factorised_polynomial' => $this->factors($this->polynomialText($text)),
                'index_form' => (new ExactFormAnswerRules($this->maths))->indexValue($text),
                'standard_form' => (new ExactFormAnswerRules($this->maths))->standardValue($text),
                'simplified_surd' => (new ExactFormAnswerRules($this->maths))->surdTerms($text, true),
                'rearranged_formula' => $this->formula($text),
                'gradient_direction' => $this->gradientDirection($text),
                'labelled_numbers' => (new StructuredNumericAnswerRules($this->maths))->canonical($text),
                'labelled_counts', 'labelled_ratios' => (new StructuredNumericAnswerRules($this->maths))->canonical($text, $form),
                'reciprocal_power' => (new ExactFormAnswerRules($this->maths))->reciprocalValue($text),
                'expanded_area' => $this->expandedArea($text),
                'labelled_quantities' => (new StructuredNumericAnswerRules($this->maths))->quantities($text, true),
                'quantity_pair' => (new StructuredNumericAnswerRules($this->maths))->quantities($text, false),
                'inverse_function' => $this->inverseFunction($text),
                'function_parts' => $this->functionParts($text, $expected),
                'proportionality' => $this->proportionality($text),
                'rounded_values' => $this->assignments($text, $expected, true),
                'angle_values' => $this->assignments($text, $expected, false, true),
                'expanded_binomial' => (new ExactFormAnswerRules($this->maths))->binomialValue($text, false),
                'ascending_binomial' => (new ExactFormAnswerRules($this->maths))->binomialValue($text, true),
                'completed_square' => $this->completedSquare($text),
                'polygon_name' => $this->polygonName($text),
                default => null,
            };
        } catch (DomainException) {
            return null;
        }
    }

    private function assignments(string $text, ?array $expected, bool $rounded = false, bool $angle = false): ?array
    {
        if (!$rounded && !$angle && preg_match('/^no (?:real )?solutions?\.?$/iD', trim($text))) return ['no_solution' => []];
        if (!$rounded && !$angle && (preg_match('/^\(\s*x\s*,\s*y\s*\)\s*=\s*/D', $text) || isset($expected['xy_pairs']))) {
            $text = preg_replace('/^\(\s*x\s*,\s*y\s*\)\s*=\s*/D', '', $text);
            $pairs = preg_split('/\s*(?:\bor\b|;|\band\b)\s*/i', $text);
            if (count($pairs) > 2) return null;
            $values = [];
            foreach ($pairs as $pair) {
                if (!preg_match('/^\(\s*([^,()]+)\s*,\s*([^,()]+)\s*\)$/D', $pair, $coordinates)) return null;
                $x = $this->maths->rationalResponse($coordinates[1]);
                $y = $this->maths->rationalResponse($coordinates[2]);
                if ($x === null || $y === null) return null;
                $values[] = [$x, $y];
            }
            sort($values);
            if (count($values) === 2 && $values[0] === $values[1]) return null;
            return ['xy_pairs' => $values];
        }
        $text = preg_replace('/(?<=[\d}])\s+(?=[a-zA-Z]\s*=)/', ',', $text);
        $parts = preg_split('/\s*(?:[,;]|\b(?:or|and)\b)\s*/i', trim($text));
        if (count($parts) > 4) return null;
        $values = [];
        $single = $expected !== null && count($expected) === 1 ? array_key_first($expected) : null;
        foreach ($parts as $part) {
            if (preg_match('/^([a-zA-Z])\s*=\s*(.+)$/D', $part, $match)) [$variable, $value] = [$match[1], $match[2]];
            elseif ($single !== null) [$variable, $value] = [$single, $part];
            else return null;
            if ($angle) $value = preg_replace('/\s*(?:°|\^\{?\\\\circ\}?|degrees?)$/iuD', '', $value);
            if ($rounded && !preg_match('/^[+-]?\d+\.\d{2}$/D', trim($value))) return null;
            $rational = $this->maths->rationalResponse($value);
            if ($rational === null) return null;
            $values[$variable][] = $rational;
        }
        ksort($values);
        foreach ($values as &$list) {
            sort($list);
            if (count($list) !== count(array_unique(array_map(fn ($pair) => implode('/', $pair), $list)))) return null;
        }
        unset($list);
        return $values;
    }

    private function roundedAngles(string $response, string $expected): ?bool
    {
        $target = $this->assignments($expected, null, false, true);
        if ($target === null || count($target) !== 1) return null;
        $variable = array_key_first($target);
        $response = str_replace(['≈', '\\approx', '−', '\\left', '\\right', '\\quad', '\\qquad', '\\,', '\\text{or}', '\\text{and}'], ['=', '=', '-', '', '', ' ', ' ', ' ', ' or ', ' and '], $response);
        $actual = $this->assignments($response, $target, false, true);
        if ($actual === null || array_keys($actual) !== [$variable]) return null;
        if (count($actual[$variable]) !== count($target[$variable])) return false;
        $targetValues = array_map(fn ($value) => $value[0]/$value[1], $target[$variable]);
        $actualValues = array_map(fn ($value) => $value[0]/$value[1], $actual[$variable]);
        sort($targetValues); sort($actualValues);
        foreach ($targetValues as $i => $value) if ($actualValues[$i] <= 0 || $actualValues[$i] >= 360 || abs($actualValues[$i]-$value) > 0.050001) return false;
        return true;
    }

    private function groupedStatistics(string $response, string $expected): ?bool
    {
        $pattern = '/^\(a\)\s*(.+?)\s*[,;]?\s*\(b\)\s*(.+)$/sD';
        if (!preg_match($pattern, trim($expected), $target) || !preg_match($pattern, trim($response), $actual)) return null;
        if (!preg_match('/^(.+?)\s+(marks|lengths|minutes|cm)$/D', trim($target[2]), $mean)) return null;
        $unit = $mean[2];
        $class = fn ($value) => $this->inequality(trim(preg_replace('/\s*'.preg_quote($unit, '/').'$/D', '', $value)));
        $expectedClass = $class($target[1]); $actualClass = $class($actual[1]);
        if ($expectedClass === null || $actualClass === null) return null;
        if ($actualClass !== $expectedClass) return false;
        return $this->maths->matchesFinalAnswer(trim($actual[2]), ['final_answer' => $mean[1], 'accepted_answers' => [], 'marking_method' => 'exact_numeric',
            'answer_form' => 'approximate_numeric', 'unit' => $unit, 'unit_optional' => true]);
    }

    private function curveParameters(string $response, string $expected, string $form): ?bool
    {
        $response = str_replace('−', '-', trim($response));
        $alternative = null;
        if (preg_match('/^(.+?)\s*\(([^()]+) is equivalent\)\.?$/D', $response, $parts)) {
            $response = $parts[1]; $alternative = $this->assignments($parts[2], null);
            if ($alternative === null) return null;
        }
        $target = $this->assignments($expected, null);
        $actual = $this->assignments(rtrim($response, '.'), null);
        foreach ([$target, $actual] as $values) {
            if ($values === null || array_keys($values) !== ['a', 'b', 'c'] || array_filter($values, fn ($v) => count($v) !== 1)) return null;
        }
        $normalise = function (array $values) use ($form) {
            if ($values['b'][0][0] < 0) {
                $values['b'][0][0] *= -1;
                if ($form === 'sine_parameters') $values['a'][0][0] *= -1;
            }
            ksort($values);
            return $values;
        };
        $normalTarget = $normalise($target);
        if ($normalise($actual) !== $normalTarget) return false;
        if ($alternative !== null) {
            if (array_diff(array_keys($alternative), ['a', 'b', 'c']) || array_filter($alternative, fn ($v) => count($v) !== 1)) return false;
            return $normalise(array_replace($actual, $alternative)) === $normalTarget;
        }
        return true;
    }

    private function inequality(string $text): ?array
    {
        if (preg_match('/^(.+?)\s*(<=|>=|≤|≥|<|>)\s*([a-zA-Z])\s*(<=|>=|≤|≥|<|>)\s*(.+)$/uD', $text, $chain)) {
            $operators = ['<=' => '≤', '>=' => '≥'];
            $left = $this->maths->rationalResponse(trim($chain[1]));
            $right = $this->maths->rationalResponse(trim($chain[5]));
            $first = strtr($chain[2], $operators); $second = strtr($chain[4], $operators);
            if (!$left || !$right) return null;
            if (in_array($first, ['<', '≤'], true) && in_array($second, ['<', '≤'], true)) return [$chain[3], $first, $left, $second, $right];
            if (in_array($first, ['>', '≥'], true) && in_array($second, ['>', '≥'], true)) {
                $reverse = ['>' => '<', '≥' => '≤'];
                return [$chain[3], $reverse[$second], $right, $reverse[$first], $left];
            }
            return null;
        }
        if (!preg_match('/^(.+?)\s*(<=|>=|≤|≥|<|>)\s*(.+)$/uD', $text, $match)) return null;
        [$left, $operator, $right] = [trim($match[1]), strtr($match[2], ['<=' => '≤', '>=' => '≥']), trim($match[3])];
        if (preg_match('/^[a-zA-Z]$/D', $left)) [$variable, $value] = [$left, $right];
        elseif (preg_match('/^[a-zA-Z]$/D', $right)) {
            [$variable, $value] = [$right, $left];
            $operator = ['<' => '>', '>' => '<', '≤' => '≥', '≥' => '≤'][$operator];
        } else return null;
        $rational = $this->maths->rationalResponse($value);
        return $rational === null ? null : [$variable, $operator, $rational];
    }

    private function polynomialText(string $text): string
    {
        $text = strtr($text, ['\\times' => '*', '\\cdot' => '*']);
        $text = preg_replace('/\^\{([1-3])\}/', '^$1', $text);
        return BoundedPolynomial::normalize($text);
    }

    private function gradientDirection(string $text): ?array
    {
        $text = preg_replace('/\\\\text\{([^{}]+)\}/', '$1', $text);
        if (!preg_match('/^(.+?)\s*[,;]\s*(?:inclined\s+)?(upwards|downwards|horizontal|vertical)$/iD', trim($text), $match)) return null;
        $direction = strtolower($match[2]);
        if ($direction === 'vertical' && in_array(strtolower(trim($match[1])), ['undefined', 'not defined'], true)) return [null, $direction];
        $slope = $this->maths->rationalResponse($match[1]);
        return $slope === null ? null : [$slope, $direction];
    }

    private function proportionality(string $text): ?array
    {
        $text = preg_replace('/\s+/u', '', str_replace('\\propto', '∝', $text));
        if (!preg_match('/^([a-zA-Z])∝([a-zA-Z])[,;]\1=(?:k\2|\2k)$/uD', $text, $match)) return null;
        if ($match[1] === $match[2] || in_array('k', [$match[1], $match[2]], true)) return null;
        return [$match[1], $match[2]];
    }

    private function piValue(string $text, string $unit, bool $requireUnit = false): ?array
    {
        $text = strtr($text, ['\\pi' => 'π', '\\times' => '*', '\\cdot' => '*', '×' => '*', '\\left' => '', '\\right' => '', '\\(' => '', '\\)' => '']);
        $text = preg_replace('/\\\\(?:text|mathrm)\{(cm)\}/', '$1', $text);
        $text = str_replace(['cm^{2}', 'cm^2'], 'cm²', preg_replace('/\s+/u', '', $text));
        if ($unit !== '' && str_ends_with($text, $unit)) $text = substr($text, 0, -strlen($unit));
        elseif ($requireUnit) return null;
        if ($text === 'π') return [1, 1];
        if (!preg_match('/^(.+?)\*?π$/uD', $text, $match)) return null;
        return $this->maths->rationalResponse($match[1]);
    }

    private function completedSquare(string $text): ?array
    {
        $text = $this->polynomialText($text);
        $text = preg_replace('/\\\\frac\{([+-]?\d+)\}\{(\d+)\}/', '$1/$2', $text);
        if (!preg_match('/^y=([+-]?\d*)\(x([+-].+)\)\^2([+-].+)$/D', $text, $match)) return null;
        $a = match ($match[1]) {'', '+' => 1, '-' => -1, default => (int) $match[1]};
        $shift = $this->maths->rationalResponse($match[2]);
        $constant = $this->maths->rationalResponse($match[3]);
        return $a && $shift !== null && $constant !== null ? [$a, $shift, $constant] : null;
    }

    private function polygonName(string $text): ?array
    {
        $name = preg_replace('/^an?\s+|\.$/i', '', strtolower(trim($text)));
        $name = strtr($name, ['tetragon' => 'quadrilateral', 'enneagon' => 'nonagon', 'undecagon' => 'hendecagon']);
        return in_array($name, ['triangle', 'quadrilateral', 'pentagon', 'hexagon', 'heptagon', 'octagon', 'nonagon', 'decagon', 'hendecagon', 'dodecagon'], true) ? [$name] : null;
    }

    private function expandedArea(string $text): ?array
    {
        $text = preg_replace('/\\\\(?:text|mathrm)\{cm\}/', 'cm', $text);
        $text = $this->polynomialText($text);
        if (!str_ends_with($text, 'cm^2')) return null;
        $expression = substr($text, 0, -4);
        if ($this->grouped($expression)) $expression = substr($expression, 1, -1);
        return $this->expanded($expression);
    }

    private function inverseFunction(string $text): ?array
    {
        $text = $this->polynomialText(str_replace(['⁻¹', '^{-1}', '^(-1)'], '^-1', $text));
        $text = preg_replace('/^f\^-1\(x\)=/', '', $text);
        $text = preg_replace('/\\\\frac\{([^{}]+)\}\{(\d+)\}/', '($1)/$2', $text);
        // A single grouped fraction or a sum of affine terms with constant denominators.
        $whole = $this->formula('y='.$text);
        $forms = $whole !== null ? [$whole] : array_map(fn ($part) => $this->formula('y='.$part), preg_split('/(?=[+-])/', $text, -1, PREG_SPLIT_NO_EMPTY));
        $terms = []; $denominator = 1;
        foreach ($forms as $form) {
            if (!$form || count($form) !== 3 || array_diff(array_keys($form[1]), ['', 'x']) || array_keys($form[2]) !== ['']) return null;
            $factor = $form[2][''];
            if ($factor <= 0 || $factor > 10000 || $denominator * $factor > 1000000) return null;
            $terms = BoundedPolynomial::add(BoundedPolynomial::scale($terms, $factor), BoundedPolynomial::scale($form[1], $denominator));
            $denominator *= $factor;
        }
        if (!isset($terms['x'])) return null;
        $gcd = BoundedPolynomial::gcd(BoundedPolynomial::coefficientGcd($terms), $denominator);
        return [array_map(fn ($value) => intdiv($value, $gcd), $terms), intdiv($denominator, $gcd)];
    }

    private function functionParts(string $text, ?array $expected): ?array
    {
        $parts = preg_split('/\(([a-c]|i{1,3})\)\s*/', trim($text), -1, PREG_SPLIT_DELIM_CAPTURE);
        if (trim(array_shift($parts)) !== '' || count($parts) < 2) return null;
        $result = [];
        for ($index = 0; $index < count($parts); $index += 2) {
            $label = $parts[$index];
            if (isset($result[$label])) return null;
            $value = rtrim(trim($parts[$index + 1] ?? ''), ',; ');
            $type = $expected[$label][0] ?? (str_starts_with($value, 'f') ? 'inverse' : (preg_match('/^[a-z]\s*=/', $value) ? 'assignments' : 'number'));
            $parsed = match ($type) {
                'inverse' => $this->inverseFunction($value),
                'assignments' => $this->assignments($value, $expected[$label][1] ?? null),
                'number' => $this->maths->rationalResponse($value),
                default => null,
            };
            if ($parsed === null) return null;
            $result[$label] = [$type, $parsed];
        }
        ksort($result);
        return $result;
    }

    private function formula(string $text): ?array
    {
        $text = $this->polynomialText($text);
        $text = strtr($text, ['[' => '(', ']' => ')', '\\pm' => '±']);
        $text = preg_replace('/\\\\frac\{([^{}]+)\}\{([^{}]+)\}/', '($1)/($2)', $text);
        $text = preg_replace('/\\\\sqrt\{([^{}]+)\}/', '√($1)', $text);
        if (!preg_match('/^([a-zA-Z])=(.+)$/D', $text, $match)) return null;
        $subject = $match[1];
        $expression = $match[2];
        if (str_contains($expression, $subject)) return null;
        if (preg_match('/^±√\((.+)\)$/uD', $expression, $root)) {
            $inside = $this->formula($subject.'='.$root[1]);
            return $inside === null ? null : ['both_square_roots', $inside];
        }
        if (preg_match('/^([+-]?\d+)\/√\(?([a-zA-Z])\)?$/uD', $expression, $root)) {
            return ['inverse_square_root', $subject, (int) $root[1], $root[2]];
        }
        $parts = explode('/', $expression);
        if (count($parts) > 2) return null;
        $poly = new BoundedPolynomial();
        if (count($parts) === 2) {
            // A multi-term numerator or denominator must be explicitly grouped.
            if (!$this->grouped($parts[0]) && !preg_match('/^[+-]?[a-zA-Z0-9*^]+$/D', $parts[0])) return null;
            if (!$this->grouped($parts[1]) && !preg_match('/^[+-]?(?:\d+|[a-zA-Z](?:\^[1-3])?)$/D', $parts[1])) return null;
        }
        $numerator = $poly->parse($parts[0]);
        $denominator = $poly->parse($parts[1] ?? '1');
        if (!$denominator) return null;
        $gcd = BoundedPolynomial::gcd(BoundedPolynomial::coefficientGcd($numerator), BoundedPolynomial::coefficientGcd($denominator));
        if (reset($denominator) < 0) $gcd = -$gcd;
        return [$subject, array_map(fn ($coefficient) => intdiv($coefficient, $gcd), $numerator), array_map(fn ($coefficient) => intdiv($coefficient, $gcd), $denominator)];
    }

    private function grouped(string $value): bool
    {
        $value = ltrim($value, '+-');
        if (!str_starts_with($value, '(') || !str_ends_with($value, ')')) return false;
        $depth = 0;
        for ($index = 0; $index < strlen($value); $index++) {
            if ($value[$index] === '(') $depth++;
            if ($value[$index] === ')') $depth--;
            if ($depth < 0 || ($depth === 0 && $index !== strlen($value) - 1)) return false;
        }
        return $depth === 0;
    }

    private function expanded(string $text): ?array
    {
        if ($text === '0') return [];
        if ($text === '' || str_contains($text, '(') || str_contains($text, ')')) return null;
        $polynomial = new BoundedPolynomial();
        $terms = [];
        foreach (preg_split('/(?=[+-])/', $text, -1, PREG_SPLIT_NO_EMPTY) as $part) {
            $term = $polynomial->parse($part);
            if (count($term) !== 1 || array_intersect_key($terms, $term)) return null;
            $terms += $term;
        }
        return BoundedPolynomial::add($terms, []);
    }

    private function factors(string $text): ?array
    {
        if (!preg_match('/^([+-]?\d{0,6})((?:\*?\([^()]+\)(?:\^[23])?)+)$/D', $text, $match)) return null;
        $scalar = match ($match[1]) { '', '+' => 1, '-' => -1, default => (int) $match[1] };
        if (!$scalar) return null;
        preg_match_all('/\(([^()]+)\)(?:\^([23]))?/', $match[2], $groups, PREG_SET_ORDER);
        $factors = [];
        foreach ($groups as $group) {
            $terms = $this->expanded($group[1]);
            // Each factor must be a simplified primitive linear polynomial.
            if (!$terms || !BoundedPolynomial::variables($terms) || BoundedPolynomial::coefficientGcd($terms) !== 1
                || array_filter(array_keys($terms), fn ($term) => strlen($term) > 1)) return null;
            $power = (int) ($group[2] ?? 1);
            if (reset($terms) < 0) {
                $terms = BoundedPolynomial::scale($terms, -1);
                if ($power % 2) $scalar = -$scalar;
            }
            for ($i = 0; $i < $power; $i++) $factors[] = BoundedPolynomial::format($terms);
        }
        if (count($factors) === 1 && abs($scalar) === 1) return null;
        sort($factors);
        return [$scalar, $factors];
    }
}
