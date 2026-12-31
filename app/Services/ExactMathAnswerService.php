<?php

namespace App\Services;

use DomainException;

/** Bounded rational arithmetic; no eval, symbolic guessing, network or AI calls. */
class ExactMathAnswerService
{
    public const VERSION = 'local-exact-maths-v1';
    private const FACTOR_VERSION = 'local-common-factors-v1';
    private const LIMIT = 1000000000;
    private const SUPERSCRIPT = ['0' => '⁰', '1' => '¹', '2' => '²', '3' => '³', '4' => '⁴', '5' => '⁵', '6' => '⁶', '7' => '⁷', '8' => '⁸', '9' => '⁹'];
    private int $nodes = 0;
    private array $steps = [];

    public function suggest(array $content): array
    {
        if (!empty($content['diagrams']) && ($reviewed = (new VerifiedDiagramAnswerRules($this))->suggest($content))) return $reviewed;
        if (!empty($content['diagrams']) && ($draft = $this->geometryDraft($content))) return $draft;
        if ($choice = (new VerifiedChoiceAnswerRules())->suggest($content)) return $choice;
        if ($shortAnswer = (new ReviewedShortAnswerRules())->suggest($content)) return $shortAnswer;
        if ($accounting = (new AccountingAnswerRules())->suggest($content)) return $accounting;
        if ($derivative = (new DerivativeAnswerRules())->suggest($content)) return $derivative;
        if ($multipart = (new MultipartAnswerRules($this))->suggest($content)) return $multipart;
        if ($remaining = (new RemainingWorksheetAnswerRules($this))->suggest($content)) return $remaining;
        if ($progressionProof = (new ProgressionProofRules())->suggest($content)) return $progressionProof;
        if ($graphSketch = (new GraphSketchAnswerRules())->suggest($content)) return $graphSketch;
        if ($logarithmic = (new LogarithmicAnswerRules($this))->suggest($content)) return $logarithmic;
        if ($structured = (new StructuredNumericAnswerRules($this))->suggest($content)) return $structured;
        if ($exactForm = (new ExactFormAnswerRules($this))->suggest($content)) return $exactForm;
        $source = $content;
        $this->nodes = 0; $this->steps = [];
        try {
            $instruction = $content['instructions'] ?? '';
            if (empty($content['diagrams']) && empty($content['text'])
                && preg_match('/^Fractions to Percentages\s+Convert each fraction into a percentage:\s*$/iD', $instruction)
                && ($content['math']['type'] ?? null) === 'expression' && count($content['math']['children'] ?? []) === 1
                && ($content['math']['children'][0]['type'] ?? null) === 'fraction') {
                $value = $this->multiply($this->node($content['math'], 0), [100, 1]);
                $answer = 1000000 % $value[1] === 0
                    ? rtrim(rtrim(number_format($value[0] / $value[1], 6, '.', ''), '0'), '.') : $this->format($value);
                return ['supported' => true, 'generator' => self::VERSION, 'answer' => [
                    'final_answer' => $answer, 'accepted_answers' => [$answer], 'working' => ['Multiply the fraction by 100 to express it as a percentage: '.$answer.'%.'],
                    'marks' => null, 'marking_method' => 'exact_numeric', 'answer_form' => 'equivalent_numeric', 'unit' => '%', 'unit_optional' => true, 'rubric' => [],
                ], 'exact_value' => ['numerator' => $value[0], 'denominator' => $value[1]]];
            }
            if (empty($content['diagrams']) && !isset($content['math']) && is_string($content['text'] ?? null)
                && preg_match('/^\s*(?:Evaluate|Calculate|Simplify|Work out)(?: the following)?\s*[:.]?\s*$/iu', $instruction)) {
                $content['math'] = $this->arithmeticNodes($content['text']);
                unset($content['text']);
            }
            if (empty($content['diagrams']) && !isset($content['math']) && is_string($content['text'] ?? null) && $content['text'] !== ''
                && preg_match('/\A\s*Find\s+(?:the\s+)?(HCF|LCM|highest common factor|lowest common multiple|least common multiple)\s+of(?:\s+the\s+following)?\s*[:.]?\s*\z/i', $instruction, $match)) {
                $highestFactor = in_array(strtolower($match[1]), ['hcf', 'highest common factor'], true);
                return $this->commonFactorAnswer($content['text'], $highestFactor);
            }
            if (!empty($content['diagrams']) || !empty($content['text']) || !isset($content['math'])) {
                throw new DomainException('This question needs tutor or reviewed AI interpretation.');
            }
            if (!preg_match('/^\s*(?:Evaluate|Calculate|Simplify|Work out)(?: the following)?\s*[:.]?\s*$/iu', $instruction)) {
                throw new DomainException('The instruction requires interpretation or a particular answer form.');
            }
            $value = $this->node($content['math'], 0);
            $answer = $this->format($value);
            $steps = $this->steps ?: ['The given value is '.$answer.'.'];
            return ['supported' => true, 'generator' => self::VERSION, 'answer' => ['final_answer' => $answer,
                'accepted_answers' => [$answer], 'working' => $steps, 'marks' => null, 'marking_method' => 'exact_numeric',
                'answer_form' => preg_match('/^\s*Simplify/i', $content['instructions']) ? 'lowest_terms_fraction' : 'equivalent_numeric',
                'unit' => null, 'rubric' => []], 'exact_value' => ['numerator' => $value[0], 'denominator' => $value[1]]];
        } catch (DomainException $e) {
            $extended = (new SourceMathAnswerRules($this))->suggest($source);
            if ($extended !== null) return $extended;
            return ['supported' => false, 'generator' => self::VERSION, 'reason' => $e->getMessage()];
        }
    }

    /** Only the printed prompt supplies dimensions. The tutor must compare the actual figure. */
    private function geometryDraft(array $content): ?array
    {
        if (($content['instructions'] ?? '') !== 'Direct Area Calculations' || !empty($content['math'])) return null;
        $text = trim($content['text'] ?? '');
        $length = '([1-9]\d{0,3}(?:\.\d{1,2})?)';
        $unit = '(mm|cm|m)';
        if (preg_match("~^Find the area of a square with a side length of $length {$unit}[.]?$~D", $text, $m)) {
            $value = $m[1] ** 2;
            $work = "$m[1] × $m[1]";
        } elseif (preg_match("~^(?:Find|Calculate) the area of a triangle with a base of $length $unit and a (?:perpendicular )?height of $length \\2[.]{1,2}$~D", $text, $m)) {
            $value = $m[1] * $m[3] / 2;
            $work = "$m[1] × $m[3] ÷ 2";
        } elseif (preg_match("~^Calculate the area of a rectangle with a length of $length $unit and a width of $length \\2[.]$~D", $text, $m)) {
            $value = $m[1] * $m[3];
            $work = "$m[1] × $m[3]";
        } else {
            return null;
        }
        $answer = rtrim(rtrim(number_format($value, 5, '.', ''), '0'), '.').' '.$m[2].'²';
        return ['supported' => true, 'generator' => 'geometry-prompt-draft-v1',
            'answer' => ['final_answer' => $answer, 'accepted_answers' => [], 'working' => ["$work = $answer"],
                'marks' => '1.00', 'marking_method' => 'tutor_review', 'answer_form' => 'tutor_review', 'unit' => null,
                'rubric' => [['description' => 'Check the dimensions against the diagram and award one mark for the correct area with units.', 'marks' => '1.00']]]];
    }

    /** Convert wholly numeric text to the same bounded expression tree used for PDF maths. */
    private function arithmeticNodes(string $text): array
    {
        $text = trim(strtr($text, ['−' => '-', '–' => '-', '×' => '*', '÷' => '/']));
        if (strlen($text) > 300 || !preg_match('/^[\d.()+*\/=\s-]+$/D', $text)) {
            throw new DomainException('This question needs tutor or reviewed AI interpretation.');
        }
        preg_match_all('/\d+(?:\.\d+)?|[()+*\/=\-]/', $text, $matches);
        if (preg_replace('/\s+/', '', $text) !== implode('', $matches[0])) {
            throw new DomainException('Malformed numeric expression.');
        }
        return ['type' => 'expression', 'children' => array_map(
            fn ($token) => ['type' => is_numeric($token) ? 'number' : 'operator', 'value' => $token],
            $matches[0]
        )];
    }

    private function commonFactorAnswer(string $text, bool $highestFactor): array
    {
        $terms = preg_split('/\s*,\s*(?:and\s+)?|\s+and\s+/i', trim($text));
        if (strlen($text) > 256 || count($terms) < 2 || count($terms) > 8) {
            throw new DomainException('HCF and LCM need a list of two to eight positive integers or simple algebraic terms.');
        }

        $working = [];
        $combined = null;
        foreach ($terms as $term) {
            $factors = $this->factorTerm($term);
            $product = $this->factorProduct($factors);
            if ($term !== $product) $working[] = $term.' = '.$product.'.';
            if ($combined === null) {
                $combined = $factors;
            } elseif ($highestFactor) {
                $combined = array_intersect_key($combined, $factors);
                foreach ($combined as $factor => $power) $combined[$factor] = min($power, $factors[$factor]);
            } else {
                foreach ($factors as $factor => $power) $combined[$factor] = max($power, $combined[$factor] ?? 0);
            }
        }

        $coefficient = 1;
        $variables = [];
        foreach ($combined as $factor => $power) {
            if (is_string($factor)) $variables[$factor] = $power;
            else for ($i = 0; $i < $power; $i++) $coefficient = $this->safeMultiply($coefficient, $factor);
        }
        ksort($variables);
        $answer = ($variables && $coefficient === 1 ? '' : (string) $coefficient)
            .implode('', array_map($this->formatFactor(...), array_keys($variables), $variables));
        $operation = $highestFactor ? 'HCF' : 'LCM';
        $rule = $highestFactor ? 'Use the lowest powers of factors shared by every term' : 'Use the highest power of every factor that appears';
        $product = $this->factorProduct($combined);
        $working[] = $combined
            ? $rule.'. The '.$operation.' is '.$product.($answer === $product ? '.' : ' = '.$answer.'.')
            : 'No factor other than 1 is needed. The '.$operation.' is 1.';

        return ['supported' => true, 'generator' => self::FACTOR_VERSION, 'answer' => [
            'final_answer' => $answer, 'accepted_answers' => [$answer], 'working' => $working,
            'marks' => null, 'marking_method' => $variables ? 'tutor_review' : 'exact_numeric',
            'answer_form' => $variables ? 'tutor_review' : 'equivalent_numeric', 'unit' => null, 'rubric' => [],
        ]] + ($variables
            ? ['rubric_description' => 'Gives the correct '.$operation.', '.$answer.'.']
            : ['exact_value' => ['numerator' => $coefficient, 'denominator' => 1]]);
    }

    private function factorTerm(string $term): array
    {
        // Implicit products only, with an optional whole-number coefficient and powers.
        if ($term === '' || !preg_match('/\A([1-9][0-9]{0,9})?((?:[a-z](?:\^[1-9][0-9]?|[¹²³⁴⁵⁶⁷⁸⁹][⁰¹²³⁴⁵⁶⁷⁸⁹]?)?){0,3})\z/u', $term, $match)) {
            throw new DomainException('HCF and LCM support positive integers and simple products of powers, such as 6x².');
        }
        $coefficient = (int) ($match[1] !== '' ? $match[1] : 1);
        if ($coefficient > self::LIMIT) throw new DomainException('Number is beyond exact local solver limits.');
        $factors = [];
        for ($prime = 2; $prime * $prime <= $coefficient; $prime++) {
            while ($coefficient % $prime === 0) {
                $factors[$prime] = ($factors[$prime] ?? 0) + 1;
                $coefficient = intdiv($coefficient, $prime);
            }
        }
        if ($coefficient > 1) $factors[$coefficient] = 1;
        preg_match_all('/([a-z])(?:\^([1-9][0-9]?)|([¹²³⁴⁵⁶⁷⁸⁹][⁰¹²³⁴⁵⁶⁷⁸⁹]?))?/u', $match[2], $variables, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        foreach ($variables as [, $variable, $plain, $superscript]) {
            if (isset($factors[$variable])) throw new DomainException('Use one power per variable in each term.');
            $factors[$variable] = $plain ? (int) $plain : ($superscript ? (int) strtr($superscript, array_flip(self::SUPERSCRIPT)) : 1);
        }
        return $factors;
    }

    private function factorProduct(array $factors): string
    {
        ksort($factors);
        return $factors ? implode(' × ', array_map($this->formatFactor(...), array_keys($factors), $factors)) : '1';
    }

    private function formatFactor(int|string $factor, int $power): string
    {
        return $factor.($power === 1 ? '' : strtr((string) $power, self::SUPERSCRIPT));
    }

    public function literal(string $text): array
    {
        $text = trim(str_replace(['−', '–'], '-', $text));
        if (preg_match('/^(-?)(\d{1,10})\s+(\d{1,10})\/(\d{1,10})$/D', $text, $m)) {
            $fraction = $this->rational((int) $m[3], (int) $m[4]);
            if ($fraction[0] < 0 || $fraction[0] >= $fraction[1]) throw new DomainException('Use a proper fractional part in a mixed number.');
            $value = $this->add([(int) $m[2], 1], $fraction);
            return $m[1] === '-' ? [-$value[0], $value[1]] : $value;
        }
        if (preg_match('/^(-?\d{1,10})\/(-?\d{1,10})$/D', $text, $m)) return $this->rational((int) $m[1], (int) $m[2]);
        if (!preg_match('/^(-?)(\d{1,10})(?:\.(\d{1,6}))?$/D', $text, $m)) throw new DomainException('Use a bounded number, decimal, fraction or mixed number.');
        $denominator = 10 ** strlen($m[3] ?? '');
        $numerator = $this->safeMultiply((int) $m[2], $denominator) + (int) ($m[3] ?? 0);
        return $this->rational($m[1] === '-' ? -$numerator : $numerator, $denominator);
    }

    public function acceptsForm(string $text, string $form): bool
    {
        $text = trim($text);
        $value = $this->literal($text);
        if ($form === 'equivalent_numeric') return true;
        if ($form === 'approximate_numeric') return true;
        if ($form === 'decimal') return (bool) preg_match('/^-?\d+(?:\.\d+)?$/D', $text);
        if ($form !== 'lowest_terms_fraction') return false;
        if ($text === $this->format($value)) return true;
        if (preg_match('/^-?\d+\s+(\d+)\/(\d+)$/D', $text, $m)) return $this->gcd((int) $m[1], (int) $m[2]) === 1;
        return false;
    }

    /** Incomplete templates may be saved as drafts. Keep in sync with mathsKeypad.mjs. */
    public function completeFinalAnswer(string $answer): bool
    {
        $answer = trim($answer);
        if (str_starts_with($answer, 'G1|')) {
            $drawing = (new GraphSketchAnswerRules())->decode($answer);
            return $drawing !== null && !empty($drawing[0]);
        }
        if (str_starts_with($answer, '\(') && str_ends_with($answer, '\)')) {
            $answer = substr($answer, 2, -2);
        }
        $compact = preg_replace('~\\\\(?:left|right|[ ;,!])|\s~u', '', $answer);
        $unfinished = <<<'REGEX'
~\\placeholder\b|\(\)|\[\]|\\\{\\\}|\\(?:frac|dfrac|tfrac|sqrt)\{\}|\\(?:frac|dfrac|tfrac)(?:\{[^{}]+\}|\d)\{\}|[_^]\{\}|^\{\}$~
REGEX;
        return $compact !== null && $compact !== '' && preg_match($unfinished, $compact) === 0;
    }

    /** A symbolic mismatch outside the supported comparison rules needs tutor review. */
    public function compareFinalAnswer(string $response, array $key): ?bool
    {
        if (!$this->completeFinalAnswer($response)) return null;
        if (($key['marking_method'] ?? null) === 'exact_symbolic') return (new AutomaticAlgebraAnswer($this))->compare($response, $key);
        if ($this->matchesFinalAnswer($response, $key)) return true;
        // A verified symbolic key can still require a tutor to assess a different form of the answer.
        if (($key['marking_method'] ?? null) === 'tutor_review') return null;
        $advanced = <<<'REGEX'
~\\(?:sin|cos|tan|cot|sec|ln|lg|log|int|alpha|theta|operatorname|left|right)\b|\\mathrm\{[dCP]\}|\\[{}]|[αθ∫\[\]]|\b(?:sin|cos|tan|cot|sec|cosec|ln|lg|log|dy/dx|nCr|nPr)\b|(?<![a-z])e(?![a-z])~u
REGEX;
        foreach ([$response, $key['final_answer'], ...($key['accepted_answers'] ?? [])] as $value) {
            if (preg_match($advanced, $value)) return null;
        }
        return false;
    }

    public function matchesFinalAnswer(string $response, array $key): bool
    {
        if (($key['marking_method'] ?? null) === 'exact_symbolic') return (new AutomaticAlgebraAnswer($this))->compare($response, $key) === true;
        $response = $this->answerText($response);
        $unit = $this->answerText($key['unit'] ?? '');
        if (preg_match('/^(?:mm|cm|m|km)[²³]$/uD', $unit)) {
            $response = preg_replace_callback('/(mm|cm|m|km)\^([23]|\{[23]\})$/D', fn ($match) => $match[1].(trim($match[2], '{}') === '2' ? '²' : '³'), $response);
        }
        if ($unit === '°' && ($key['answer_form'] ?? null) === 'approximate_numeric') {
            $response = preg_replace('/\s*(?:degrees?|deg)$/iD', '°', $response);
        }
        if ($unit !== '') {
            if (str_ends_with($response, $unit)) $response = rtrim(substr($response, 0, -strlen($unit)));
            elseif ($unit === 'Rs' && str_starts_with($response, $unit)) $response = ltrim(substr($response, strlen($unit)));
            elseif (!($key['unit_optional'] ?? false)) return false;
        }
        if ($response === '') return false;
        if (preg_match('/^-?\d{1,3}(?:,\d{3})+(?:\.\d+)?$/D', $response)) $response = str_replace(',', '', $response);

        $form = $key['answer_form'] ?? 'tutor_review';
        if ($form === 'approximate_numeric') return $this->matchesRoundedMeasurement($response, $key['final_answer']);
        $numericForm = in_array($form, ['equivalent_numeric', 'lowest_terms_fraction', 'decimal'], true);
        foreach ([$key['final_answer'], ...($key['accepted_answers'] ?? [])] as $accepted) {
            $expected = $this->answerText($accepted);
            if ($unit !== '' && str_ends_with($expected, $unit)) {
                $expected = rtrim(substr($expected, 0, -strlen($unit)));
            }
            try {
                $value = $this->literal($expected);
                if ($value === $this->literal($response) && (!$numericForm || $this->acceptsForm($response, $form))) return true;
            } catch (DomainException) {
                if (!$numericForm && ($response === $expected || $this->equivalentMonomials($response, $expected))) return true;
            }
        }
        return false;
    }

    /** A published tutor key may include both an exact value and its rounded presentation. */
    public function matchesReviewedAnswer(string $answer, array $key, ?string $variable = null): bool
    {
        if ($this->matchesFinalAnswer($answer, $key)) return true;
        if (($key['unit'] ?? null) === 'm' && preg_match('/^The height of the tree is (\d+(?:\.\d+)?) meters\.$/iD', trim($answer), $height)) {
            return $this->matchesFinalAnswer($height[1].' m', $key);
        }
        if (($key['answer_form'] ?? null) !== 'approximate_numeric') return false;
        $answer = trim($answer);
        if ($variable !== null && preg_match('/^'.preg_quote($variable, '/').'\s*(?:=|≈)\s*(.+)$/uD', $answer, $labelled)) {
            $answer = $labelled[1];
            if (preg_match('/^([\d.]+)\s*sin\s*([\d.]+)°\s*\/\s*sin\s*([\d.]+)°\s*≈\s*(.+)$/uD', $answer, $formula)) {
                $denominator = sin(deg2rad((float) $formula[3]));
                if (!$denominator) return false;
                $calculated = (float) $formula[1] * sin(deg2rad((float) $formula[2])) / $denominator;
                if (!$this->matchesFinalAnswer(number_format($calculated, 6, '.', '').' '.$key['unit'], $key)) return false;
                $answer = $formula[4];
            }
        }
        $answer = preg_replace('/\s+using the given approximation$/iD', '', $answer);
        $parts = preg_split('/\s*≈\s*|\s+\((?:about|approximately)\s+([^()]+)\)$/u', $answer, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        return $parts && count($parts) <= 2 && !array_filter($parts, fn ($part) => !$this->matchesFinalAnswer(trim($part), $key));
    }

    private function matchesRoundedMeasurement(string $response, string $expected): bool
    {
        try {
            $actual = $this->literal($response);
            $target = $this->literal($expected);
            if ($actual === $target) return true;
            if (!$target[0]) return false;
            $value = $target[0] / $target[1];
            $magnitude = (int) floor(log10(abs($value)));
            // Accept the correctly rounded answer to at least three significant figures.
            for ($digits = 3; $digits <= 6; $digits++) {
                $places = $digits - 1 - $magnitude;
                if ($places > 6) continue;
                $rounded = number_format(round($value, $places), max(0, $places), '.', '');
                if ($actual === $this->literal($rounded)) return true;
            }
        } catch (DomainException) {
            return false;
        }
        return false;
    }

    public function practiceTermMatches(string $response, string $expected): ?bool
    {
        $term = preg_replace('/\^\{(\d{1,2})\}/', '^$1', $this->answerText($response));
        // Never concatenate two coefficients (for example, 2 × 3 must not become 23).
        $term = preg_replace('/\s*×\s*(?=[a-z])|\s+(?=[a-z])/', '', $term);
        try {
            $actual = $this->factorTerm($term);
            $target = $this->factorTerm($expected);
            ksort($actual);
            ksort($target);
            return $actual === $target;
        } catch (DomainException) {
            return null;
        }
    }

    public function numericResponse(string $response): bool
    {
        try {
            $this->literal($this->answerText($response));
            return true;
        } catch (DomainException) {
            return false;
        }
    }

    public function rationalResponse(string $response): ?array
    {
        try {
            return $this->literal($this->answerText($response));
        } catch (DomainException) {
            return null;
        }
    }

    private function answerText(string $answer): string
    {
        $answer = trim($answer);
        if (str_starts_with($answer, '\(') && str_ends_with($answer, '\)')) {
            $answer = substr($answer, 2, -2);
        }
        $answer = preg_replace('~\\\\(?:text|mathrm|operatorname)\s*\{([^{}]*)\}~', '$1', $answer);
        $answer = trim(str_replace(['\,', '\;', '\!', '\ ', '\%', '\times', '\cdot', '−'], [' ', ' ', '', ' ', '%', '×', '×', '-'], $answer));
        $fraction = <<<'REGEX'
~^(-?)(?:(\d{1,10})\s*)?\\(?:frac|dfrac|tfrac)\s*(?:\{\s*(-?\d{1,10})\s*\}|(\d))\s*(?:\{\s*(-?\d{1,10})\s*\}|(\d))$~D
REGEX;
        if (preg_match($fraction, $answer, $parts, PREG_UNMATCHED_AS_NULL)) {
            $whole = $parts[2] === null ? '' : $parts[2].' ';
            return $parts[1].$whole.($parts[3] ?? $parts[4]).'/'.($parts[5] ?? $parts[6]);
        }
        $answer = preg_replace(['~\s*/\s*~', '/\s+/u', '/^\+(?=[\d.])/'], ['/', ' ', ''], $answer) ?? '';
        if (str_starts_with($answer, '.')) return '0'.$answer;
        if (str_starts_with($answer, '-.')) return '-0'.substr($answer, 1);
        return $answer;
    }

    private function equivalentMonomials(string $response, string $expected): bool
    {
        // Limit algebraic equivalence to values that look like mathematical terms.
        if (!preg_match('/[a-z]/', $expected) || !preg_match('/[0-9^¹²³⁴⁵⁶⁷⁸⁹]|^[a-z]$/u', $expected)) return false;
        $product = static fn (string $term): string => str_replace(' ', '', preg_replace('~\^\{(\d{1,2})\}~', '^$1', $term));
        try {
            $submitted = $this->factorTerm($product($response));
            $accepted = $this->factorTerm($product($expected));
            ksort($submitted);
            ksort($accepted);
            return $submitted === $accepted;
        } catch (DomainException) {
            return false;
        }
    }

    private function node(mixed $node, int $depth): array
    {
        if (!is_array($node)) throw new DomainException('Malformed maths needs tutor review.');
        if ($depth > 16 || ++$this->nodes > 150) throw new DomainException('Expression is beyond the local solver limits.');
        switch ($node['type'] ?? '') {
            case 'number': return $this->literal((string) ($node['value'] ?? ''));
            case 'fraction':
                $numerator = $this->node($node['numerator'] ?? null, $depth + 1);
                $denominator = $this->node($node['denominator'] ?? null, $depth + 1);
                if (($node['numerator']['type'] ?? '') === 'number' && ($node['denominator']['type'] ?? '') === 'number') {
                    return $this->multiply($numerator, $this->rational($denominator[1], $denominator[0]));
                }
                return $this->record('/', $numerator, $denominator);
            case 'power':
                $base = $this->node($node['base'] ?? null, $depth + 1); $power = $this->node($node['exponent'] ?? null, $depth + 1);
                if ($power[1] !== 1 || abs($power[0]) > 12 || ($base[0] === 0 && $power[0] === 0)) throw new DomainException('Power needs tutor review.');
                $result = [1, 1];
                for ($i = 0; $i < abs($power[0]); $i++) $result = $this->multiply($result, $base);
                if ($power[0] < 0) $result = $this->rational($result[1], $result[0]);
                $this->steps[] = 'Evaluate the power: '.$this->format($base).'^'.$power[0].' = '.$this->format($result);
                return $result;
            case 'expression': return $this->expression($node['children'] ?? [], $depth + 1);
            default: throw new DomainException('Variables, roots and unsupported notation need tutor or reviewed AI input.');
        }
    }

    private function expression(mixed $children, int $depth): array
    {
        if (!is_array($children) || !array_is_list($children) || !$children || count($children) > 100
            || array_filter($children, fn ($n) => !is_array($n) || !isset($n['type']))) throw new DomainException('Expression is malformed or too large.');
        if (($children[array_key_last($children)]['type'] ?? '') === 'operator'
            && ($children[array_key_last($children)]['value'] ?? '') === '=') array_pop($children);
        $position = 0;
        $parse = function (int $minimum = 0, int $nesting = 0) use (&$parse, &$position, $children, $depth): array {
            if ($nesting > 16) throw new DomainException('Too many nested brackets.');
            $token = $children[$position++] ?? null;
            if (!$token) throw new DomainException('Incomplete expression.');
            $operator = $token['type'] === 'operator' ? $this->operator($token['value']) : null;
            if ($operator === '+' || $operator === '-') {
                $left = $parse(30, $nesting + 1);
                if ($operator === '-') $left[0] = -$left[0];
            } elseif ($operator === '(') {
                $left = $parse(0, $nesting + 1);
                if (($children[$position]['type'] ?? '') !== 'operator' || ($children[$position++]['value'] ?? '') !== ')') throw new DomainException('Unbalanced brackets.');
            } elseif ($operator !== null) throw new DomainException('Unexpected operator.');
            else {
                $left = $this->node($token, $depth);
                $next = $children[$position] ?? [];
                // Extracted mixed numbers are adjacent whole-number and fraction nodes.
                if ($token['type'] === 'number' && preg_match('/^\d+$/D', $token['value']) && ($next['type'] ?? '') === 'fraction') {
                    $fraction = $this->node($next, $depth);
                    if ($fraction[0] < 0 || $fraction[0] >= $fraction[1]) throw new DomainException('Ambiguous adjacent number/fraction.');
                    $left = $this->record('+', $left, $fraction); $position++;
                }
            }
            while (isset($children[$position])) {
                $next = $children[$position];
                if (($next['type'] ?? '') !== 'operator') throw new DomainException('Implicit multiplication or ambiguous layout needs review.');
                $operation = $this->operator($next['value']);
                $precedence = ['+' => 10, '-' => 10, '*' => 20, '/' => 20][$operation] ?? -1;
                if ($operation === ')' || $precedence < $minimum) break;
                if ($precedence < 0) throw new DomainException('Unsupported operator.');
                $position++;
                $right = $parse($precedence + 1, $nesting + 1);
                $left = $this->record($operation, $left, $right);
            }
            return $left;
        };
        $result = $parse();
        if ($position !== count($children)) throw new DomainException('The complete expression could not be interpreted.');
        return $result;
    }

    private function operator(string $value): string
    {
        return strtr($value, ['×' => '*', '÷' => '/', '−' => '-', '–' => '-']);
    }

    private function record(string $operation, array $a, array $b): array
    {
        $result = match ($operation) {
            '+' => $this->add($a, $b), '-' => $this->add($a, [-$b[0], $b[1]]),
            '*' => $this->multiply($a, $b), '/' => $this->multiply($a, $this->rational($b[1], $b[0])),
        };
        $symbol = ['+' => '+', '-' => '−', '*' => '×', '/' => '÷'][$operation];
        if (in_array($operation, ['+', '-'], true) && ($a[1] !== 1 || $b[1] !== 1)) {
            $common = $this->safeMultiply($a[1], intdiv($b[1], $this->gcd($a[1], $b[1])));
            $left = $this->safeMultiply($a[0], intdiv($common, $a[1]));
            $right = $this->safeMultiply($b[0], intdiv($common, $b[1]));
            $sameDenominator = $left.'/'.$common.' '.$symbol.' '.($right < 0 ? '('.$right.'/'.$common.')' : $right.'/'.$common);
            if ($a[1] !== $b[1]) $this->steps[] = 'Rewrite both terms with denominator '.$common.': '.$sameDenominator;
            $unreduced = ($operation === '+' ? $left + $right : $left - $right).'/'.$common;
            $simplified = $this->format($result);
            $this->steps[] = ($operation === '+' ? 'Add' : 'Subtract').' the numerators and keep the denominator: '
                .$sameDenominator.' = '.$unreduced.($unreduced === $simplified ? '' : ' → '.$simplified);
        } else {
            $action = ['+' => 'Add the values', '-' => 'Subtract the second value', '*' => 'Multiply the values', '/' => 'Divide the first value by the second'][$operation];
            $this->steps[] = $action.': ('.$this->format($a).') '.$symbol.' ('.$this->format($b).') = '.$this->format($result);
        }
        if (count($this->steps) > 40) throw new DomainException('Too many working steps.');
        return $result;
    }

    public function scientificOperation(string $expression): ?string
    {
        $operand = '([+-]?\d+(?:\.\d+)?)\*10\^([+-]?\d{1,2})';
        $expression = preg_replace('/\(('.$operand.')\)/', '$1', $expression);
        if (!preg_match('/^'.$operand.'([+\-*\/])'.$operand.'$/D', $expression, $match)) return null;
        $a = $this->rationalResponse($match[1]);
        $b = $this->rationalResponse($match[4]);
        if (!$a || !$b) return null;
        $p = (int) $match[2];
        $q = (int) $match[5];
        try {
            if ($match[3] === '*') { $value = $this->multiply($a, $b); $exponent = $p + $q; }
            elseif ($match[3] === '/') { $value = $this->multiply($a, $this->rational($b[1], $b[0])); $exponent = $p - $q; }
            else {
                $exponent = min($p, $q);
                if (abs($p - $q) > 8) return null;
                $a = $this->multiply($a, [10 ** ($p - $exponent), 1]);
                $b = $this->multiply($b, [($match[3] === '-' ? -1 : 1) * 10 ** ($q - $exponent), 1]);
                $value = $this->add($a, $b);
            }
            if (!$value[0]) return null;
            while (abs($value[0]) >= 10 * $value[1]) { $value = $this->multiply($value, [1, 10]); $exponent++; }
            while (abs($value[0]) < $value[1]) { $value = $this->multiply($value, [10, 1]); $exponent--; }
            if (abs($exponent) > 99 || 1000000 % $value[1] !== 0) return null;
            $decimal = rtrim(rtrim(number_format($value[0] / $value[1], 6, '.', ''), '0'), '.');
            return $decimal.'×10^'.$exponent;
        } catch (DomainException) {
            return null;
        }
    }

    private function add(array $a, array $b): array
    {
        $gcd = $this->gcd($a[1], $b[1]);
        return $this->rational($this->safeMultiply($a[0], intdiv($b[1], $gcd)) + $this->safeMultiply($b[0], intdiv($a[1], $gcd)),
            $this->safeMultiply($a[1], intdiv($b[1], $gcd)));
    }

    private function multiply(array $a, array $b): array
    {
        $x = $this->gcd(abs($a[0]), $b[1]); $y = $this->gcd(abs($b[0]), $a[1]);
        return $this->rational($this->safeMultiply(intdiv($a[0], $x), intdiv($b[0], $y)),
            $this->safeMultiply(intdiv($a[1], $y), intdiv($b[1], $x)));
    }

    private function safeMultiply(int $a, int $b): int
    {
        if ($b !== 0 && abs($a) > intdiv(self::LIMIT, abs($b))) throw new DomainException('Number is beyond exact local solver limits.');
        return $a * $b;
    }

    private function rational(int $n, int $d): array
    {
        if ($d === 0) throw new DomainException('Division by zero needs review.');
        if (abs($n) > self::LIMIT || abs($d) > self::LIMIT) throw new DomainException('Number is beyond exact local solver limits.');
        if ($d < 0) { $n = -$n; $d = -$d; }
        $gcd = $this->gcd(abs($n), $d);
        return [intdiv($n, $gcd), intdiv($d, $gcd)];
    }

    private function gcd(int $a, int $b): int
    {
        while ($b) { [$a, $b] = [$b, $a % $b]; }
        return $a ?: 1;
    }

    private function format(array $value): string
    {
        return $value[1] === 1 ? (string) $value[0] : $value[0].'/'.$value[1];
    }
}
