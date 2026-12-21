<?php

namespace App\Services;

use App\Models\{Grade, Subject};

class GenerationReport
{
    private const RULES = [
        'arithmetic' => 'Order of operations and decimals',
        'mixed' => 'Mixed numbers',
        'subtract' => 'Fraction subtraction',
        'divide' => 'Fraction division',
        'factor_hcf' => 'HCF of algebraic terms',
        'factor_lcm' => 'LCM of algebraic terms',
        'like_terms' => 'Common variable in two negative terms',
        'common_factor' => 'Common integer factor in a linear expression',
        'equation' => 'Linear equation with brackets',
        'increase' => 'Percentage increase',
        'sale' => 'Original price before discount',
        'hcf' => 'HCF of two positive integers',
        'lcm' => 'LCM of two positive integers',
        'fractions' => 'Add two positive fractions',
    ];

    public function __construct(private ExactMathAnswerService $maths) {}

    public function snapshot(TestPaperReadinessService $bank, QuestionAnswerKeyService $keys): array
    {
        $questions = array_column($bank->snapshot()['approved'], null, 'id');
        $approved = $keys->approvedFor($questions);
        $grades = Grade::pluck('name', 'id');
        $subjects = Subject::pluck('name', 'id');
        $rows = [];
        foreach ($questions as $id => $q) {
            $content = $q['content'];
            $answer = $approved[$id]->answer ?? null;
            $topics = array_values(array_unique(array_column($q['origins'], 'topic')));
            $check = $this->inspect($content, $answer);
            $rows[] = $check + [
                'pools' => array_map(fn ($topic) => TopicPractice::pool($q['grade_id'], $q['subject_id'], (string) $topic), $topics),
                'course' => $grades[$q['grade_id']].' · '.$subjects[$q['subject_id']],
                'topics' => $topics,
                'pattern' => $check['rule'] ? self::RULES[$check['rule']] : $this->pattern($content),
                'content' => array_intersect_key($content, array_flip(['instructions','math','text'])),
                'answer' => $answer['final_answer'] ?? null,
            ];
        }
        return ['rules' => self::RULES, 'rows' => $rows];
    }

    // Group related formats for investigation without inferring a mathematical rule from prose.
    private function pattern(array $c): string
    {
        if (!empty($c['diagrams'])) return 'Diagram questions';
        $instruction = trim(preg_replace('/\s+/u', ' ', $c['instructions'] ?? ''));
        $hint = $instruction ?: ($c['text'] ?? 'Expression');
        $hint = preg_replace('/\d+(?:\.\d+)?/u', '□', $hint);
        $types = array_map(fn ($node) => $node['type'] === 'operator' ? $node['value'] : $node['type'], $c['math']['children'] ?? []);
        return mb_substr(trim($hint.' '.implode(' ', $types)), 0, 100);
    }

    public function inspect(array $c, ?array $key): array
    {
        $rule = $this->matchRule($c);
        if (!$key) return compact('rule') + ['status' => 'waiting', 'reason' => 'Approve the answer before testing generation.'];
        if (!$rule) return compact('rule') + ['status' => 'missing', 'reason' => 'No rule covers this question format.'];
        if ($rule === 'common_factor') {
            $nodes = $c['math']['children'];
            $a = (int) $nodes[0]['value'];
            $b = (int) $nodes[3]['value'];
            $v = $nodes[1]['value'];
            $g = $a;
            for ($r = $b; $r; [$g, $r] = [$r, $g % $r]) {}
            $expected = $g.'('.intdiv($a, $g).$v.' - '.intdiv($b, $g).')';
            return compact('rule') + ['status' => 'review', 'reason' => "Verify the approved factorisation by expanding it. Expected form: $expected. Symbolic factorisation marking is pending."];
        }
        $unit = $key['unit'] ?? null;
        if (in_array($rule, ['increase','sale','equation','like_terms'], true)) {
            $original = $this->wordOrEquation($c, $rule, 1);
            $expected = $original['source_answer'] ?? null;
            $matches = $expected !== null && $expected === preg_replace('/[\s,]+/u', '', $key['final_answer']);
            if ($original && $unit !== null && $unit === (['increase' => '%', 'sale' => 'Rs'][$rule] ?? null)) {
                $matches = $this->maths->matchesFinalAnswer($key['final_answer'], [
                    'final_answer' => $original['answer'], 'answer_form' => 'equivalent_numeric',
                ]);
                if ($matches) $unit = null; // The generated prompt asks for the numeric value only.
            }
        } else {
            $original = $this->calculate($c);
            $matches = !empty($original['supported']) && $this->maths->matchesFinalAnswer($key['final_answer'], $original['answer']);
        }
        if (!$matches || !empty($unit)) {
            return compact('rule') + ['status' => 'review', 'reason' => 'Check the approved answer, units or required form against the calculated result.'];
        }

        $samples = $this->samples($c, $rule, [2, 3, 4]);
        $failed = 3 - count($samples);
        return compact('rule', 'samples', 'failed') + ['status' => $failed ? 'review' : 'ready',
            'reason' => $failed ? 'Sample calculation failed validation.' : 'All three sample results verified.'];
    }

    private function calculate(array $c): array
    {
        if (trim($c['instructions'] ?? '') === '') $c['instructions'] = 'Evaluate';
        return $this->maths->suggest($c);
    }

    /** Recheck the final variation itself with the same source rule and exact solver. */
    public function verifyVariation(array $snapshot): ?bool
    {
        $rule = $snapshot['rule'];
        $content = $snapshot['content'];
        if (!isset(self::RULES[$rule])) return null;
        if (in_array($rule, ['increase', 'sale', 'equation', 'like_terms'], true)) {
            $sample = $this->wordOrEquation($content, $rule, 1);
            if (!$sample) return null;
            return $this->maths->matchesFinalAnswer($snapshot['answer'], [
                'final_answer' => $sample['answer'], 'answer_form' => $sample['form'],
            ]);
        }
        $expected = $this->calculate($content);
        if (!$expected['supported']) return null;
        return $this->maths->matchesFinalAnswer($snapshot['answer'], $expected['answer']);
    }

    public function samples(array $c, string $rule, array $scales): array
    {
        $samples = [];
        if (in_array($rule, ['increase','sale','equation','like_terms'], true)) {
            foreach ($scales as $scale) {
                $sample = $this->wordOrEquation($c, $rule, $scale);
                if (!$sample) continue;
                unset($sample['source_answer']);
                $samples[] = $sample;
            }
            return $samples;
        }
        $original = $this->calculate($c);
        if (empty($original['supported'])) return [];
        $linear = in_array($rule, ['mixed','arithmetic'], true);
        if ($linear) {
            $probe = $this->calculate($this->shiftFirst($c, 1))['exact_value'] ?? null;
            if (!$probe) return [];
        }
        foreach ($scales as $scale) {
            $sample = $c;
            $n = $original['exact_value']['numerator'] ?? 0;
            $d = $original['exact_value']['denominator'] ?? 1;
            if ($linear) {
                // The first operand is never a divisor or exponent in these flat expressions.
                // At step k the result must equal f(0) + k * (f(1) - f(0)).
                $sample = $this->shiftFirst($c, $scale);
                $n = (1 - $scale) * $n * $probe['denominator'] + $scale * $probe['numerator'] * $d;
                $d *= $probe['denominator'];
            } elseif (str_starts_with($rule, 'factor_')) {
                $terms = preg_split('/\s+and\s+|\s*,\s*/i', trim($c['text']));
                $sample['text'] = implode(' and ', array_map(fn ($t) => $this->scaleTerm($t, $scale), $terms));
                $expected = $this->scaleTerm($original['answer']['final_answer'], $scale);
            } elseif (in_array($rule, ['fractions','subtract','divide'], true)) {
                // Scale both denominators for sums/differences, just the dividend for division.
                foreach ($rule === 'divide' ? [0] : [0, 2] as $index) {
                    $value = $c['math']['children'][$index]['denominator']['value'];
                    $sample['math']['children'][$index]['denominator']['value'] = (string) ($value * $scale);
                }
                $d *= $scale;
            } else {
                $sample['text'] = preg_replace_callback('/\d+/', fn ($m) => (string) ($m[0] * $scale), $c['text']);
                $n *= $scale;
            }
            $result = $this->calculate($sample);
            $value = $result['exact_value'] ?? null;
            if (isset($expected)
                ? ($result['answer']['final_answer'] ?? null) === $expected
                : ($value && is_int($n * $value['denominator']) && $n * $value['denominator'] === $d * $value['numerator'])) {
                $samples[] = ['working' => $result['answer']['working'], 'form' => $result['answer']['answer_form'], 'content' => $sample, 'answer' => $result['answer']['final_answer']];
            }
        }
        return $samples;
    }

    private function scaleTerm(string $term, int $scale): string
    {
        preg_match('/^\d*/', $term, $number);
        return (max(1, (int) $number[0]) * $scale).substr($term, strlen($number[0]));
    }

    private function shiftFirst(array $c, int $step): array
    {
        foreach ($c['math']['children'] as $i => $node) {
            if ($node['type'] !== 'number') continue;
            $parts = explode('.', $node['value']);
            $places = strlen($parts[1] ?? '');
            $digits = str_pad((string) ((int) implode('', $parts) + $step), $places + 1, '0', STR_PAD_LEFT);
            $c['math']['children'][$i]['value'] = $places ? substr($digits, 0, -$places).'.'.substr($digits, -$places) : $digits;
            break;
        }
        return $c;
    }

    // Only explicit, unambiguous prompts reach these constructors. Student answers are numeric.
    private function wordOrEquation(array $c, string $rule, int $scale): ?array
    {
        if ($rule === 'like_terms') {
            $nodes = $c['math']['children'];
            $v = $nodes[2]['value'];
            $source = '-'.($nodes[1]['value'] + 1).$v;
            $coefficient = (int) $nodes[1]['value'] + $scale - 1;
            $answer = -$coefficient - 1;
            $c['math']['children'][1]['value'] = (string) $coefficient;
            $c['instructions'] = "Factor out $v and simplify to k$v. Enter only the value of k.";
            $working = ["$v(−$coefficient − 1) = $answer$v", "k = $answer"];
        } elseif ($rule === 'equation') {
            $nodes = $c['math']['children'];
            [$a,$b,$v,$k,$rhs] = array_map(fn ($i) => $nodes[$i]['value'], [0,2,3,5,8]);
            if (($rhs - $a * $k) % ($a * $b)) return null;
            $solution = intdiv($rhs - $a * $k, $a * $b);
            $source = "$v=$solution";
            $answer = $solution + $scale - 1;
            $rhs = $a * ($b * $answer + $k);
            if ($rhs <= 0 || $rhs > 9999 || ($rhs / $a - $k) / $b != $answer) return null;
            $c['instructions'] = "Find $v. Enter only the number.";
            $c['math']['children'][8]['value'] = (string) $rhs;
            $working = ["$b$v + $k = $rhs ÷ $a = ".($rhs / $a), "$b$v = ".($b * $answer), "$v = $answer"];
        } elseif ($rule === 'increase') {
            preg_match_all('/[\d,]+/', $c['text'], $m);
            [$old,$new] = array_map(fn ($s) => (int) str_replace(',', '', $s), $m[0]);
            if (!$old || $old > 1000000 || $new <= $old || $new > 2000000 || (($new - $old) * 100) % $old) return null;
            $percent = intdiv(($new - $old) * 100, $old);
            $source = $percent.'%';
            $answer = $percent + $scale - 1;
            $old = $scale === 1 ? $old : 100 * (10 + $scale);
            $new = intdiv($old * (100 + $answer), 100);
            if (($new - $old) * 100 !== $old * $answer) return null;
            $c['text'] = "The price of a chair increases from Rs ".number_format($old)." to Rs ".number_format($new).". Calculate the percentage increase. Enter only the number.";
            $working = ["Increase = $new − $old = ".($new - $old), ($new - $old)." ÷ $old × 100 = $answer%"];
        } else {
            preg_match('/(\d+)%/', $c['instructions'], $m);
            $rate = (int) $m[1];
            preg_match('/Rs ([\d,]+)/', $c['text'], $m);
            $price = (int) str_replace(',', '', $m[1]);
            $left = 100 - $rate;
            if (!$price || $price > 1000000 || ($price * 100) % $left) return null;
            $base = intdiv($price * 100, $left);
            $source = 'Rs'.$base;
            $answer = $base + 100 * ($scale - 1);
            $price += $left * ($scale - 1);
            if ($price * 100 !== $answer * $left) return null;
            $c['text'] = 'If the price of a laptop is Rs '.number_format($price).' during the sale, calculate its normal price. Enter only the number.';
            $working = ["100% − $rate% = $left%", "Normal price = $price × 100 ÷ $left = Rs $answer"];
        }
        return ['content' => $c, 'answer' => (string) $answer, 'working' => $working,
            'form' => 'equivalent_numeric', 'source_answer' => $source];
    }

    private function matchRule(array $c): ?string
    {
        if (!empty($c['diagrams'])) return null;
        $instruction = trim($c['instructions'] ?? '');
        if (empty($c['math'])) {
            $text = trim($c['text'] ?? '');
            if ($instruction === 'Calculating percentage increase and decrease'
                && preg_match('/^The price of a chair increases from Rs [\d,]{1,10} to Rs [\d,]{1,10}\. Calculate the percentage increase\.$/D', $text)) return 'increase';
            if (preg_match('/^Calculating sales and usual price\s+In a sale the price of all items decreases by [1-9]\d?%\.$/D', $instruction)
                && preg_match('/^If the price of a laptop is Rs [\d,]{1,10} during the sale, calculate its normal price\.$/D', $text)) return 'sale';
            if (preg_match('/^Find (?:the )?(HCF|LCM) of(?: the following)?[:.]?$/iD', $instruction, $m)) {
                $terms = preg_split('/\s+and\s+|\s*,\s*/i', $text);
                if (count($terms) !== 2) return null;
                foreach ($terms as $term) {
                    if (!preg_match('/^(?:[1-9]\d{0,2})?(?:[a-z](?:\^[1-9]|[²³])?){0,2}$/uD', $term) || $term === '') return null;
                }
                return (preg_match('/[a-z]/', implode('', $terms)) ? 'factor_' : '').strtolower($m[1]);
            }
            return null;
        }
        if (!empty($c['text']) || ($c['math']['type'] ?? '') !== 'expression') return null;
        $nodes = $c['math']['children'] ?? [];
        if ($instruction === 'Factorise the following') {
            $types = array_column($nodes, 'type');
            $formula = implode('', array_column($nodes, 'value'));
            if ($types === ['operator','number','variable','operator','variable']
                && preg_match('/^-[1-9]\d?([a-z])-\1$/D', $formula) && $nodes[2]['value'] !== 'k') return 'like_terms';
            if ($types === ['number','variable','operator','number']
                && preg_match('/^[1-9]\d{0,2}[a-z]-[1-9]\d{0,2}$/D', $formula)) return 'common_factor';
        }
        if ($instruction === '' && array_column($nodes,'type') === ['number','operator','number','variable','operator','number','operator','operator','number']
            && preg_match('/^[1-9]\d?\([1-9]\d?[a-z]\+[1-9]\d?\)=[1-9]\d{0,3}$/D', implode('', array_column($nodes,'value')))) return 'equation';
        if ($instruction !== '' && !preg_match('/^(Evaluate|Calculate|Simplify|Work out)(?: the following)?[:.]?$/iD', $instruction)) return null;
        if (count($nodes) === 4 && ($nodes[3]['type'] ?? '') === 'operator' && $nodes[3]['value'] === '=') array_pop($nodes);
        $types = array_column($nodes, 'type');
        if (in_array('number', $types, true) && in_array('operator', $types, true)
            && !array_diff($types, ['operator','number','fraction'])) {
            $first = array_search('number', $types, true);
            if (in_array('fraction', array_slice($types, 0, $first), true)) return null;
            foreach ($nodes as $node) {
                if ($node['type'] === 'number' && !preg_match('/^\d{1,4}(?:\.\d{1,4})?$/D', $node['value'])) return null;
            }
            return in_array('fraction', $types, true) ? 'mixed' : 'arithmetic';
        }
        if ($types !== ['fraction','operator','fraction']) return null;
        foreach ([$nodes[0], $nodes[2]] as $fraction) {
            if ($fraction['type'] !== 'fraction') return null;
            foreach (['numerator','denominator'] as $part) {
                if ($fraction[$part]['type'] !== 'number' || !preg_match('/^[1-9]\d?$/D', $fraction[$part]['value'])) return null;
            }
        }
        return match ($nodes[1]['value']) {
            '+' => 'fractions', '-', '−' => 'subtract', '/', '÷' => 'divide', default => null,
        };
    }
}
