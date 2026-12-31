<?php

namespace App\Services;

use DomainException;

/** Independently solves supported elementary source-question formats from their actual content. */
class SourceMathAnswerRules
{
    public const VERSION = 'local-source-maths-rules-v1';

    private BoundedPolynomial $polynomial;

    public function __construct(private ExactMathAnswerService $maths)
    {
        $this->polynomial = new BoundedPolynomial();
    }

    public function suggest(array $content): ?array
    {
        if (!empty($content['diagrams'])) return null;
        $instructions = trim(preg_replace('/\s+/u', ' ', $content['instructions'] ?? ''));
        $text = trim($content['text'] ?? '');
        if (isset($content['math']) && $text !== '') return null;
        try {
            if (isset($content['math'])) $text = $this->expressionText($content['math']);
            if ($text === '' || strlen($text) > 1000) return null;
            return $this->algebra($instructions, $text)
                ?? $this->wordProblem($instructions, $text);
        } catch (DomainException|\ArithmeticError|\ValueError|\TypeError) {
            return null;
        }
    }

    private function expressionText(array $node, int $depth = 0): string
    {
        if ($depth > 12) throw new DomainException('Expression exceeds solver bounds.');
        return match ($node['type'] ?? '') {
            'number', 'variable', 'operator' => (string) $node['value'],
            'expression' => implode('', array_map(fn ($child) => $this->expressionText($child, $depth + 1), $node['children'])),
            'power' => $this->expressionText($node['base'], $depth + 1).'^'.$this->expressionText($node['exponent'], $depth + 1),
            default => throw new DomainException('Unsupported symbolic expression.'),
        };
    }

    private function numeric(int $numerator, int $denominator, string $working, ?string $unit = null, string $form = 'equivalent_numeric'): array
    {
        if (!$denominator) throw new DomainException('Division by zero.');
        $gcd = BoundedPolynomial::gcd($numerator, $denominator);
        $n = intdiv($numerator, $gcd);
        $d = intdiv($denominator, $gcd);
        if ($d < 0) [$n, $d] = [-$n, -$d];
        if (abs($n) > 1000000000 || $d > 1000000000) throw new DomainException('Answer exceeds exact marking bounds.');
        $answer = $this->fraction($n, $d);
        return ['supported' => true, 'generator' => self::VERSION, 'exact_value' => ['numerator' => $n, 'denominator' => $d],
            'answer' => ['final_answer' => $answer, 'accepted_answers' => [$answer], 'working' => [$working],
                'marks' => null, 'marking_method' => 'exact_numeric', 'answer_form' => $form, 'unit' => $unit, 'rubric' => []]];
    }

    private function symbolic(string $answer, string|array $working, ?string $unit = null): array
    {
        return ['supported' => true, 'generator' => self::VERSION,
            'answer' => ['final_answer' => $answer, 'accepted_answers' => [$answer], 'working' => (array) $working,
                'marks' => null, 'marking_method' => 'tutor_review', 'answer_form' => 'tutor_review', 'unit' => $unit, 'rubric' => []],
            'rubric_description' => 'Gives the correct complete answer in the required form: '.$answer.($unit ? ' '.$unit : '').'.'];
    }

    private function fraction(int $n, int $d): string
    {
        if ($d === 0) throw new DomainException('Division by zero.');
        $gcd = BoundedPolynomial::gcd($n, $d);
        $n = intdiv($n, $gcd); $d = intdiv($d, $gcd);
        if ($d < 0) [$n, $d] = [-$n, -$d];
        return $d === 1 ? (string) $n : $n.'/'.$d;
    }

    private function algebra(string $instruction, string $text): ?array
    {
        $expression = BoundedPolynomial::normalize(rtrim($text, '= '));
        if (preg_match('/^Factorise(?: the following)?[.:]?$/i', $instruction)) {
            return $this->factorise($expression);
        }
        if (preg_match('/^(?:A\. Question 1: )?Expand(?: and simplify)?(?: the followings?)?[.:]?$/i', $instruction)) {
            $answer = BoundedPolynomial::format($this->polynomial->parse($expression));
            return $this->symbolic($answer, 'Expand by the distributive law and collect like terms: '.$answer.'.');
        }
        if (preg_match('/^Express the following in standard form[.:]?$/i', $instruction)) {
            return $this->standardForm($expression);
        }
        if (preg_match('/^(?:Solve the simultaneous equations:|Solve the following simultaneous equations using substitution method\.)$/i', $instruction)) {
            return $this->simultaneous($text, str_contains($instruction, 'substitution'));
        }
        if (preg_match('/^Solve the (?:following )?inequality[.:]?$/i', $instruction)) return $this->inequality($expression);
        if ($instruction === 'Simplify and evaluate where possible.' && preg_match('/^\(([1-9]\d{0,2})([a-z]{1,3})\)\^([23])$/D', $expression, $match)) {
            $variables = array_count_values(str_split($match[2]));
            ksort($variables);
            $answer = (string) ((int) $match[1] ** (int) $match[3]);
            foreach ($variables as $variable => $count) $answer .= $variable.'^'.($count * (int) $match[3]);
            return $this->symbolic($answer, 'Apply the power to the coefficient and every variable.');
        }
        if ($instruction === '' && preg_match('/^Write y\s*=\s*(.+?) in the form y\s*=\s*a\(x\s*[−-]\s*h\)²\s*\+\s*k\.$/uD', $text, $match)) {
            return $this->completedSquare($match[1]);
        }
        if (preg_match('/^Make ([a-z]) the subject of the formula\.$/i', $instruction, $match)) return $this->subject($expression, $match[1]);
        if (preg_match('/^Solve the (?:followings?|cubic) equations?[.:]?$|^Solve the equation, giving your answers correct to 2 decimal places\.$/i', $instruction)) {
            return $this->equation($expression, str_contains($instruction, '2 decimal places'));
        }
        return null;
    }

    private function factorise(string $expression): ?array
    {
        $original = $this->polynomial->parse($expression);
        $gcd = BoundedPolynomial::coefficientGcd($original);
        if (!$gcd) return null;
        if (preg_match('/^(.+?)\(([^()]*)\)([+-])(.+?)\(\2\)$/D', $expression, $m)) {
            $bracket = $this->polynomial->parse($m[2]);
            $remaining = BoundedPolynomial::add($this->polynomial->parse($m[1]), $this->polynomial->parse($m[4]), $m[3] === '-' ? -1 : 1);
            if (!$remaining) return null;
            if (array_filter(array_keys($bracket + $remaining), fn ($term) => strlen($term) > 1)) return null;
            $coefficient = BoundedPolynomial::coefficientGcd($remaining);
            $remaining = array_map(fn ($value) => intdiv($value, $coefficient), $remaining);
            $left = BoundedPolynomial::format($remaining); $right = BoundedPolynomial::format($bracket);
            $answer = ($coefficient === 1 ? '' : $coefficient).($left === $right ? '('.$right.')^2' : '('.$left.')('.$right.')');
        } else {
            $variables = BoundedPolynomial::variables($original);
            if (count($variables) !== 1) return null;
            $x = $variables[0];
            if (isset($original[$x.$x.$x])) {
                $roots = $this->cubicRoots($original, $x);
                if ($roots === null) return null;
                $denominators = array_product(array_column($roots, 1));
                $leading = $original[$x.$x.$x];
                if ($leading % $denominators !== 0) return null;
                $scalar = intdiv($leading, $denominators);
                $answer = $scalar === 1 ? '' : (string) $scalar;
                foreach ($roots as [$n, $d]) $answer .= '('.BoundedPolynomial::format([$x => $d, '' => -$n]).')';
            } elseif (count($original) <= 3 && ($original[$x.$x] ?? 0) === 1) {
                $b = $original[$x] ?? 0; $c = $original[''] ?? 0;
                $discriminant = $b ** 2 - 4 * $c;
                if ($discriminant < 0) return null;
                $root = (int) sqrt($discriminant);
                if ($root ** 2 !== $discriminant || ($b + $root) % 2) return null;
                $p = intdiv($b - $root, 2); $q = intdiv($b + $root, 2);
                $answer = '('.BoundedPolynomial::format([$x => 1, '' => $p]).')('.BoundedPolynomial::format([$x => 1, '' => $q]).')';
            } elseif (count($original) <= 3 && ($original[$x.$x] ?? 0) > 1 && !empty($original[''])
                && !array_diff(array_keys($original), [$x.$x, $x, ''])) {
                // Reduce each rational root separately so no common factor stays inside a bracket.
                $a = intdiv($original[$x.$x], $gcd);
                $b = intdiv($original[$x] ?? 0, $gcd);
                $c = intdiv($original[''], $gcd);
                if (max($a, abs($b), abs($c)) > 10000) return null;
                $disc = $b ** 2 - 4 * $a * $c;
                if ($disc < 0) return null;
                $root = (int) sqrt($disc);
                if ($root ** 2 !== $disc) return null;
                $answer = $gcd === 1 ? '' : (string) $gcd;
                foreach ([$b - $root, $b + $root] as $constant) {
                    $divisor = BoundedPolynomial::gcd(2 * $a, abs($constant));
                    $answer .= '('.BoundedPolynomial::format([$x => intdiv(2 * $a, $divisor), '' => intdiv($constant, $divisor)]).')';
                }
            } elseif (count($original) === 2 && ($original[$x.$x] ?? 0) === -1 && ($original[''] ?? 0) > 0) {
                $root = (int) sqrt($original['']);
                if ($root ** 2 !== $original['']) return null;
                $answer = '('.$root.'-'.$x.')('.$root.'+'.$x.')';
            } elseif ($gcd > 1 && !array_filter(array_keys($original), fn ($term) => strlen($term) > 1)) {
                $answer = $gcd.'('.BoundedPolynomial::format(array_map(fn ($value) => intdiv($value, $gcd), $original)).')';
            } else {
                return null;
            }
        }
        if ($this->polynomial->parse($answer) !== $original) throw new DomainException('Factorisation failed expansion check.');
        return $this->symbolic($answer, 'Extract the common factor or split the quadratic into factors. Expanding '.$answer.' gives '.BoundedPolynomial::format($original).'.');
    }

    private function standardForm(string $text): ?array
    {
        if (!preg_match('/^(\d+)(?:\.(\d+))?$/D', $text, $m)) return null;
        $digits = $m[1].($m[2] ?? '');
        $significant = ltrim($digits, '0');
        if ($significant === '') return null;
        $exponent = strlen($m[1]) - (strlen($digits) - strlen($significant)) - 1;
        $significant = rtrim($significant, '0');
        $mantissa = $significant[0].(strlen($significant) > 1 ? '.'.substr($significant, 1) : '');
        $answer = $mantissa.'×10^'.$exponent;
        return $this->symbolic($answer, 'Move the decimal point to obtain '.$mantissa.' between 1 and 10, giving exponent '.$exponent.'.');
    }

    private function difference(string $equation, string $operator = '='): array
    {
        $sides = explode($operator, $equation);
        if (count($sides) !== 2) throw new DomainException('Expected two sides.');
        return BoundedPolynomial::add($this->polynomial->parse($sides[0]), $this->polynomial->parse($sides[1]), -1);
    }

    private function equation(string $equation, bool $rounded): ?array
    {
        $p = $this->difference($equation);
        $variables = BoundedPolynomial::variables($p);
        if (count($variables) !== 1) return null;
        $x = $variables[0];
        $a = $p[$x.$x] ?? 0; $b = $p[$x] ?? 0; $c = $p[''] ?? 0;
        if (isset($p[$x.$x.$x])) {
            if ($rounded) return null;
            $roots = $this->cubicRoots($p, $x);
            if ($roots === null) return null;
            $answer = implode(' or ', array_map(fn ($root) => $x.'='.$this->fraction(...$root), $roots));
            return $this->symbolic($answer, 'Use the rational root theorem and check each root in the cubic. '.$answer.'.');
        }
        if (!$a && $b) {
            $value = $this->fraction(-$c, $b);
            return $this->symbolic($x.'='.$value, 'Collect the variable terms: '.$b.$x.'='.(-$c).'. Divide by '.$b.' to obtain '.$x.'='.$value.'.');
        }
        if (!$a) return null;
        $discriminant = $b ** 2 - 4 * $a * $c;
        if ($discriminant < 0) return null;
        $sqrt = sqrt($discriminant);
        if ($rounded) {
            $roots = [(-$b - $sqrt) / (2 * $a), (-$b + $sqrt) / (2 * $a)];
            sort($roots);
            $roots = array_map(fn ($n) => number_format($n, 2, '.', ''), $roots);
        } else {
            if ((int) $sqrt * (int) $sqrt !== $discriminant) return null;
            $roots = [$this->fraction(-$b - (int) $sqrt, 2 * $a), $this->fraction(-$b + (int) $sqrt, 2 * $a)];
        }
        $answer = $x.'='.implode(' or '.$x.'=', array_unique($roots));
        return $this->symbolic($answer, ['Discriminant = ('.$b.')^2 - 4×'.$a.'×('.$c.') = '.$discriminant.'.',
            'Use '.$x.'=(-('.$b.') ± √'.$discriminant.')/('.(2 * $a).'). '.$answer.($rounded ? ' (2 decimal places).' : '.')]);
    }

    private function simultaneous(string $text, bool $substitution): ?array
    {
        $lines = preg_split('/\r?\n/', trim($text));
        if (count($lines) !== 2) return null;
        $p = $this->difference(BoundedPolynomial::normalize($lines[0]));
        $q = $this->difference(BoundedPolynomial::normalize($lines[1]));
        if (array_diff(array_keys($p + $q), ['', 'x', 'y'])) {
            if (!array_diff(array_keys($p), ['', 'x', 'y'])) return $this->quadraticSystem($q, $p);
            if (!array_diff(array_keys($q), ['', 'x', 'y'])) return $this->quadraticSystem($p, $q);
            return null;
        }
        [$a, $b, $c] = [$p['x'] ?? 0, $p['y'] ?? 0, -($p[''] ?? 0)];
        [$d, $e, $f] = [$q['x'] ?? 0, $q['y'] ?? 0, -($q[''] ?? 0)];
        $det = $a * $e - $b * $d;
        if (!$det) {
            if (($a || $b) && $a === $d && $b === $e && $c !== $f) {
                return $this->symbolic('No solution', 'The same linear expression cannot equal two different constants.');
            }
            return null;
        }
        $x = $this->fraction($c * $e - $b * $f, $det);
        $y = $this->fraction($a * $f - $c * $d, $det);
        $answer = 'x='.$x.', y='.$y;
        $working = $substitution && $a
            ? ['From the first equation, x=('.$c.'-('.$b.')y)/('.$a.').',
                'Substitute into the second equation: ('.$a.'×'.$e.'-('.$d.'×'.$b.'))y = '.$a.'×'.$f.'-('.$d.'×'.$c.'). Hence y='.$y.' and x='.$x.'.']
            : ['Eliminate y to obtain ('.$det.')x='.($c * $e - $b * $f).'.',
                'Eliminate x to obtain ('.$det.')y='.($a * $f - $c * $d).'. Divide and substitute back: '.$answer.'.'];
        return $this->symbolic($answer, $working);
    }

    private function quadraticSystem(array $quadratic, array $linear): ?array
    {
        if (array_diff(array_keys($quadratic), ['', 'x', 'y', 'xx', 'xy', 'yy'])
            || max(array_map('abs', [...array_values($quadratic), ...array_values($linear), 0])) > 1000) return null;
        [$a, $b, $c] = [$linear['x'] ?? 0, $linear['y'] ?? 0, -($linear[''] ?? 0)];
        if (!$b) return null;
        // Substitute y=(c-ax)/b and clear the denominator b².
        $xx = $quadratic['xx'] ?? 0; $xy = $quadratic['xy'] ?? 0; $yy = $quadratic['yy'] ?? 0;
        $x = $quadratic['x'] ?? 0; $y = $quadratic['y'] ?? 0; $constant = $quadratic[''] ?? 0;
        $A = $xx*$b*$b - $xy*$a*$b + $yy*$a*$a;
        $B = $xy*$c*$b - 2*$yy*$a*$c + $x*$b*$b - $y*$a*$b;
        $C = $yy*$c*$c + $y*$c*$b + $constant*$b*$b;
        if (!$A || max(abs($A), abs($B), abs($C)) > 100000000) return null;
        $discriminant = $B*$B - 4*$A*$C;
        if ($discriminant < 0) return null;
        $root = (int) sqrt($discriminant);
        if ($root*$root !== $discriminant) return null;
        $pairs = [];
        foreach (array_unique([-$B-$root, -$B+$root]) as $numerator) {
            $denominator = 2*$A;
            $pairs[] = '('.$this->fraction($numerator, $denominator).', '.$this->fraction($c*$denominator-$a*$numerator, $b*$denominator).')';
        }
        return $this->symbolic('(x, y) = '.implode(' or ', $pairs), 'Substitute the linear expression for y into the quadratic, solve the resulting equation and substitute each x into the linear equation.');
    }

    private function cubicRoots(array $terms, string $variable): ?array
    {
        $a = $terms[$variable.$variable.$variable] ?? 0;
        $b = $terms[$variable.$variable] ?? 0;
        $c = $terms[$variable] ?? 0;
        $d = $terms[''] ?? 0;
        if (!$a || max(abs($a), abs($b), abs($c), abs($d)) > 1000) return null;
        $roots = [];
        for ($denominator = 1; $denominator <= abs($a); $denominator++) {
            if ($a % $denominator !== 0) continue;
            for ($numerator = -max(1, abs($d)); $numerator <= max(1, abs($d)); $numerator++) {
                if ($numerator && $d % $numerator !== 0) continue;
                if (BoundedPolynomial::gcd($numerator, $denominator) !== 1) continue;
                if ($a * $numerator ** 3 + $b * $numerator ** 2 * $denominator + $c * $numerator * $denominator ** 2 + $d * $denominator ** 3 === 0) {
                    $roots[] = [$numerator, $denominator];
                }
            }
        }
        if (count($roots) !== 3) return null;
        usort($roots, fn ($left, $right) => $left[0] * $right[1] <=> $right[0] * $left[1]);
        return $roots;
    }

    private function inequality(string $expression): ?array
    {
        if (!preg_match('/[<>≤≥]/u', $expression, $match)) return null;
        $operator = $match[0];
        $p = $this->difference($expression, $operator);
        $variables = BoundedPolynomial::variables($p);
        if (count($variables) !== 1) return null;
        $x = $variables[0];
        if (isset($p[$x.$x]) && !array_diff(array_keys($p), ['', $x, $x.$x])) {
            $a = $p[$x.$x]; $b = $p[$x] ?? 0; $c = $p[''] ?? 0;
            if (!(($a > 0 && in_array($operator, ['<', '≤'], true)) || ($a < 0 && in_array($operator, ['>', '≥'], true)))) return null;
            $discriminant = $b ** 2 - 4 * $a * $c;
            if ($discriminant <= 0) return null;
            $root = (int) sqrt($discriminant);
            if ($root ** 2 !== $discriminant) return null;
            $first = $this->fraction(-$b - $root, 2 * $a);
            $second = $this->fraction(-$b + $root, 2 * $a);
            if ($a < 0) [$first, $second] = [$second, $first];
            $comparison = in_array($operator, ['≤', '≥'], true) ? '≤' : '<';
            return $this->symbolic($first.$comparison.$x.$comparison.$second, 'Find the two roots and take the interval between them.');
        }
        if (array_diff(array_keys($p), ['', $x]) || empty($p[$x])) return null;
        $a = $p[$x]; $b = -($p[''] ?? 0);
        if ($a < 0) $operator = ['<' => '>', '>' => '<', '≤' => '≥', '≥' => '≤'][$operator];
        $answer = $x.$operator.$this->fraction($b, $a);
        return $this->symbolic($answer, 'Collect the variable terms, then divide by '.$a.($a < 0 ? ', reversing the inequality.' : '.').' Thus '.$answer.'.');
    }

    private function subject(string $expression, string $variable): ?array
    {
        $p = $this->difference($expression);
        $coefficient = $constant = [];
        $degree = null;
        foreach ($p as $term => $value) {
            $count = substr_count($term, $variable);
            if (!$count) {
                $constant[$term] = -$value;
                continue;
            }
            if ($count > 2 || ($degree !== null && $degree !== $count)) return null;
            $degree = $count;
            $coefficient[str_replace($variable, '', $term)] = $value;
        }
        if (!$coefficient || !$degree) return null;
        $gcd = BoundedPolynomial::gcd(BoundedPolynomial::coefficientGcd($coefficient), BoundedPolynomial::coefficientGcd($constant));
        if (reset($coefficient) < 0) $gcd = -$gcd;
        $coefficient = array_map(fn ($v) => intdiv($v, $gcd), $coefficient);
        $constant = array_map(fn ($v) => intdiv($v, $gcd), $constant);
        $numerator = BoundedPolynomial::format($constant); $denominator = BoundedPolynomial::format($coefficient);
        $fraction = $denominator === '1' ? $numerator : (count($constant) > 1 ? '('.$numerator.')' : $numerator).'/'.(count($coefficient) > 1 || BoundedPolynomial::variables($coefficient) ? '('.$denominator.')' : $denominator);
        $answer = $variable.'='.($degree === 2 ? '±√('.$fraction.')' : $fraction);
        $condition = BoundedPolynomial::variables($coefficient) ? ' Require '.$denominator.'≠0.' : '';
        if ($degree === 2) $condition .= ' For real solutions the radicand must be nonnegative.';
        return $this->symbolic($answer, 'Collect terms containing '.$variable.' and divide by '.$denominator.'.'.$condition.' '.$answer.'.');
    }

    private function completedSquare(string $expression): ?array
    {
        $terms = $this->polynomial->parse($expression);
        if (array_diff(array_keys($terms), ['', 'x', 'xx'])) return null;
        $a = $terms['xx'] ?? 0;
        $b = $terms['x'] ?? 0;
        $c = $terms[''] ?? 0;
        if (!$a || !$b) return null;
        $shift = $this->fraction($b, 2 * $a);
        $constant = $this->fraction(4 * $a * $c - $b * $b, 4 * $a);
        $answer = 'y='.($a === 1 ? '' : ($a === -1 ? '-' : $a)).'(x'.(str_starts_with($shift, '-') ? '' : '+').$shift.')^2'.(str_starts_with($constant, '-') ? '' : '+').$constant;
        return $this->symbolic($answer, 'Complete the square using half the coefficient of x after factoring out '.$a.'; adjust the constant to preserve the original expression.');
    }

    private function wordProblem(string $instruction, string $text): ?array
    {
        $text = trim(preg_replace('/^\s*\d+\.\s+|^\s*\(\s*[a-z]\s*\)\s*/i', '', $text));
        return $this->percentage($instruction, $text)
            ?? $this->probability($instruction, $text)
            ?? $this->mean($instruction, $text)
            ?? $this->geometry($instruction, $text)
            ?? $this->proportion($instruction, $text)
            ?? $this->conversion($instruction, $text)
            ?? ($instruction === '' ? $this->elementaryWorksheet($text) : null);
    }

    private function elementaryWorksheet(string $text): ?array
    {
        if (preg_match('/^The shadow of a tree is ([1-9]\d{0,3}) meters long when the angle of elevation of the sun is 45°\. Find the height of the tree\.$/uD', $text, $match)) {
            return $this->numeric((int) $match[1], 1, 'Height = shadow length × tan 45°, which equals the shadow length.', 'm');
        }
        if (preg_match('/^Convert ([\d.,]+) (\S+) into (\S+)\.$/iD', $text, $m)) {
            $units = [
                'km' => ['length', 1000, 1, 'km'], 'kilometres' => ['length', 1000, 1, 'km'],
                'm' => ['length', 1, 1, 'm'], 'metres' => ['length', 1, 1, 'm'],
                'l' => ['volume', 1000, 1, 'L'], 'litres' => ['volume', 1000, 1, 'L'],
                'ml' => ['volume', 1, 1, 'mL'], 'millilitres' => ['volume', 1, 1, 'mL'],
                'hours' => ['time', 3600, 1, 'h'], 'minutes' => ['time', 60, 1, 'min'], 'seconds' => ['time', 1, 1, 's'],
                'km/h' => ['speed', 5, 18, 'km/h'], 'm/s' => ['speed', 1, 1, 'm/s'],
            ];
            $from = $units[strtolower($m[2])] ?? null;
            $to = $units[strtolower($m[3])] ?? null;
            if (!$from || !$to || $from[0] !== $to[0]) return null;
            [$n, $d] = $this->amount($m[1]);
            return $this->numeric($n * $from[1] * $to[2], $d * $from[2] * $to[1],
                'Convert '.$m[1].' '.$m[2].' to '.$m[3].' using the unit conversion factors.', $to[3]);
        }
        $names = [3 => 'triangle', 4 => 'quadrilateral', 5 => 'pentagon', 6 => 'hexagon', 7 => 'heptagon',
            8 => 'octagon', 9 => 'nonagon', 10 => 'decagon', 11 => 'hendecagon', 12 => 'dodecagon'];
        if (preg_match('/^(?:What do we call|What is the name of|How do we call) an? (\d{1,2})-sided polygon\?$/iD', $text, $m)) {
            $name = $names[(int) $m[1]] ?? null;
            return $name ? $this->symbolic($name, 'A polygon with '.$m[1].' sides is a '.$name.'.') : null;
        }
        if (preg_match('/^(?:How many sides does an? ([a-z]+) have\?|(?:Calculate|What is) the sum of the interior angles of an? ([a-z]+)[.?])$/iD', $text, $m)) {
            $sides = array_search(strtolower($m[1] ?: $m[2]), $names, true);
            if (!$sides) return null;
            return $m[1] ? $this->numeric($sides, 1, 'The polygon has '.$sides.' sides.')
                : $this->numeric(($sides - 2) * 180, 1, 'Interior angle sum = ('.$sides.' − 2) × 180°.', '°');
        }
        if (preg_match('/^The sum of the interior angles of a polygon is (\d{1,6}) degrees\. (How many sides does it have\?|Name the polygon\.)$/iD', $text, $m)) {
            $sum = (int) $m[1];
            if ($sum < 180 || $sum % 180 !== 0) return null;
            $sides = intdiv($sum, 180) + 2;
            return str_starts_with(strtolower($m[2]), 'how') ? $this->numeric($sides, 1, 'Number of sides = '.$sum.'/180 + 2.')
                : (isset($names[$sides]) ? $this->symbolic($names[$sides], 'Number of sides = '.$sides.'.') : null);
        }
        return null;
    }

    private function integer(string $value): int
    {
        [$n, $d] = $this->amount($value);
        if ($d !== 1) throw new DomainException('Expected an integer.');
        return $n;
    }

    private function amount(string $value): array
    {
        if (!preg_match('/^(?:\d+|\d{1,3}(?:,\d{3})+)(?:\.\d{1,6})?$/D', $value)) {
            throw new DomainException('Malformed quantity.');
        }
        return $this->maths->literal(str_replace(',', '', $value));
    }

    private function percentage(string $instruction, string $text): ?array
    {
        if ($instruction === 'Increase:') {
            if (preg_match('/^Rs ([\d.,]+) by (\d{1,3})%$/D', $text, $m)) {
                [$n, $d] = $this->amount($m[1]);
                return $this->numeric($n * (100 + (int) $m[2]), $d * 100, 'Multiply the starting price by one plus the increase rate.', 'Rs');
            }
            if (preg_match('/^([\d.,]+) (kg|g|m|cm|L|ml) by (\d{1,3})%$/D', $text, $m)) {
                [$n, $d] = $this->amount($m[1]);
                return $this->numeric($n * (100 + (int) $m[3]), $d * 100, 'Multiply the original quantity by one plus the increase rate.', $m[2]);
            }
        }
        if (preg_match('/^Express the percentage as a fraction in its simplest form\.$/i', $instruction)
            && preg_match('/^(\d+)%$/D', $text, $m)) {
            return $this->numeric((int) $m[1], 100, $m[1].'/100; simplify the fraction.', null, 'lowest_terms_fraction');
        }
        if (preg_match('/^Calculating sales and usual price In a sale the price of all items decreases by (\d+)%\.$/i', $instruction, $rate)) {
            $percentage = (int) $rate[1];
            if ($percentage >= 100) return null;
            if (preg_match('/^If the usual price of .+? is Rs ([\d,]+), calculate its sales price\.$/D', $text, $m)) {
                $price = $this->integer($m[1]);
                return $this->numeric($price * (100 - $percentage), 100, 'Sale price = '.$price.'×'.(100 - $percentage).'/100.', 'Rs');
            }
            if (preg_match('/^If the price of .+? is Rs ([\d,]+) during the sale, calculate its (?:normal|usual) price\.$/D', $text, $m)) {
                $price = $this->integer($m[1]);
                return $this->numeric($price * 100, 100 - $percentage, 'Normal price = '.$price.'×100/'.(100 - $percentage).'.', 'Rs');
            }
        }
        if (preg_match('/^Calculating percentage increase and decrease$|^Percentage Increase & Decrease$/i', $instruction)
            && preg_match('/\bfrom (?:Rs )?([\d,]+)(?: minutes)? to (?:Rs )?([\d,]+)(?: minutes)?(?: after one year)?\. (?:Calculate the|What is the|Find the) percentage (increase|decrease)\.?\??\.?$/i', $text, $m)) {
            $before = $this->integer($m[1]); $after = $this->integer($m[2]);
            if ($before <= 0 || $after === $before || ($after > $before) !== (strtolower($m[3]) === 'increase')) return null;
            $change = abs($after - $before);
            return $this->numeric($change * 100, $before, 'Percentage change = '.$change.'/'.$before.'×100.', '%');
        }
        if ($instruction === '' && preg_match('/^Given that (\d+)\s*[−–-]\s*(\d+)\s*k\s*≥\s*(\d+)\. Find the largest possible value k if k is a factor of (\d+)\.$/uD', $text, $m)) {
            [$a, $b, $c, $n] = array_map('intval', array_slice($m, 1));
            if (!$b || $n > 10000) return null;
            for ($k = $n; $k >= 1; $k--) {
                if ($n % $k === 0 && $a - $b * $k >= $c) return $this->numeric($k, 1, 'k≤'.$this->fraction($a - $c, $b).'. The largest positive divisor of '.$n.' within this bound is '.$k.'.');
            }
        }
        return null;
    }

    private function probability(string $instruction, string $text): ?array
    {
        if (str_contains($instruction, 'Without Replacement & Dependent Events')) {
            if (preg_match('/^A box contains (\d+) milk chocolates and (\d+) dark chocolates\. Two chocolates are chosen at random without replacement\. Find the probability that both are dark chocolates\.$/D', $text, $m)) {
                $good = (int) $m[2]; $total = (int) $m[1] + $good;
            } elseif (preg_match('/^A jar holds (\d+) red, (\d+) blue, and (\d+) green sweets\. Two sweets are taken out one after another without replacement\. What is the probability that neither sweet is green\?$/D', $text, $m)) {
                $good = (int) $m[1] + (int) $m[2]; $total = $good + (int) $m[3];
            } elseif (preg_match('/^In a class of (\d+) boys and (\d+) girls, two students are randomly chosen to represent the class\. What is the probability that both chosen students are girls\?$/D', $text, $m)) {
                $good = (int) $m[2]; $total = (int) $m[1] + $good;
            } else {
                return null;
            }
            if ($total < 2 || $good < 1 || $good > $total) return null;
            return $this->numeric($good * ($good - 1), $total * ($total - 1), 'Without replacement: ('.$good.'/'.$total.')×('.($good - 1).'/'.($total - 1).').');
        }
        if ($instruction !== '') return null;
        if (preg_match('/^(?:When rolling a standard six-sided die, what is the probability of rolling a|What is the probability of rolling a) (\d+)(?: on a standard six-sided die)?\?$/iD', $text, $m)) {
            $face = (int) $m[1];
            return $this->numeric($face >= 1 && $face <= 6 ? 1 : 0, 6, 'A standard fair die has six equally likely faces; count the requested face.');
        }
        if (preg_match('/^A jar has (\d+) yellow candies and (\d+) orange candies\. What is the probability of randomly selecting a yellow candy\?$/D', $text, $m)
            || preg_match('/^A bag contains (\d+) red marbles, (\d+) blue marbles, and (\d+) green marbles\. What is the probability of picking a red marble at random\?$/D', $text, $m)) {
            $good = (int) $m[1]; $total = array_sum(array_map('intval', array_slice($m, 1)));
            return $this->numeric($good, $total, 'Favourable outcomes / total outcomes = '.$good.'/'.$total.'.');
        }
        return null;
    }

    private function mean(string $instruction, string $text): ?array
    {
        if ($instruction === '' && preg_match('/^[A-Z][a-z]+ received Rs ([\d,]+) for a (\d+)-day work\. Calculate the mean amount of money he received per day\.$/D', $text, $m)) {
            return $this->numeric($this->integer($m[1]), (int) $m[2], 'Mean daily amount = '.$m[1].'/'.$m[2].'.', 'Rs/day');
        }
        if ($instruction === '' && preg_match('/^The mean mass of ([A-Za-z, ]+) is (\d+) kg\. The mass of another boy, [A-Za-z]+, is (\d+) kg\. Calculate the mean mass of all the boys\.$/D', $text, $m)) {
            $count = count(preg_split('/,\s*|\s+and\s+/', $m[1]));
            return $this->numeric($count * (int) $m[2] + (int) $m[3], $count + 1, 'Total mass = '.$count.'×'.$m[2].'+'.$m[3].'. Divide by '.($count + 1).'.', 'kg');
        }
        if ($instruction === 'Finding x from a Given Mean') {
            if (preg_match('/^The mean of (?:the numbers )?([\d., ]+), and x is (\d+)\. (?:Find|Calculate) the value of\s*x\.$/D', $text, $m)
                || preg_match('/^Five test scores are ([\d., ]+), and x\. If the mean score is (\d+), what is x\?$/D', $text, $m)) {
                $values = preg_split('/,\s*/', trim($m[1]));
                $mean = (int) $m[2];
            } elseif (preg_match('/^The mean of six numbers is (\d+)\. Five of the numbers are ([\d., ]+), and (\d+)\. Find the sixth number, x\.$/D', $text, $m)) {
                $values = [...preg_split('/,\s*/', trim($m[2])), $m[3]];
                $mean = (int) $m[1];
            } else {
                return null;
            }
            $numerator = 0; $denominator = 1;
            foreach ($values as $value) {
                [$n, $d] = $this->maths->literal(trim($value));
                $numerator = $numerator * $d + $n * $denominator;
                $denominator *= $d;
                if ($denominator > 1000000) return null;
            }
            $total = (count($values) + 1) * $mean;
            return $this->numeric($total * $denominator - $numerator, $denominator, 'Required total = '.$total.'. Subtract the known values, whose sum is '.$this->fraction($numerator, $denominator).'.');
        }
        if ($instruction === 'Finding x When a New Value Is Added (or Removed)' && preg_match('/^The mean of (\d+) numbers is (\d+)\. When a fifth number, x, is added, the new mean becomes (\d+)\. Find the value of x\.$/D', $text, $m)) {
            if ((int) $m[1] !== 4) return null;
            return $this->numeric(5 * (int) $m[3] - 4 * (int) $m[2], 1, 'Subtract old total 4×'.$m[2].' from new total 5×'.$m[3].'.');
        }
        return null;
    }

    private function geometry(string $instruction, string $text): ?array
    {
        if ($instruction === '') {
            if (preg_match('/^Find the volume of a triangular prism with (?:perpendicular base sides|triangle base) (\d+) (mm|cm|m)(?: and |, perpendicular triangle height )(\d+) \2 and prism length (\d+) \2\.$/D', $text, $m)) {
                return $this->numeric((int) $m[1] * (int) $m[3] * (int) $m[4], 2, 'Volume = half the triangle base times its perpendicular height times the prism length.', $m[2].'³');
            }
            if (preg_match('/^Find the total surface area of a right triangular prism with triangular sides (\d+) (mm|cm|m), (\d+) \2 and (\d+) \2, and prism length (\d+) \2\.$/D', $text, $m)) {
                $sides = [(int) $m[1], (int) $m[3], (int) $m[4]];
                sort($sides);
                if ($sides[0] <= 0 || $sides[0] ** 2 + $sides[1] ** 2 !== $sides[2] ** 2) return null;
                return $this->numeric($sides[0] * $sides[1] + array_sum($sides) * (int) $m[5], 1, 'Add the two right-triangle faces and the three rectangular faces.', $m[2].'²');
            }
            if (preg_match('/^A cuboid has volume (\d+) (mm|cm|m)³\. Its length and width are (\d+) \2 and (\d+) \2 respectively\. Find its height\.$/uD', $text, $m)) {
                return $this->numeric((int) $m[1], (int) $m[3] * (int) $m[4], 'Height = volume divided by the base area.', $m[2]);
            }
            if (preg_match('/^A square-base cuboid has volume (\d+) (mm|cm|m)³\. Its height is (\d+) \2\. Find the length of the cuboid\.$/uD', $text, $m)) {
                $volume = (int) $m[1]; $height = (int) $m[3];
                if (!$height || $volume % $height !== 0) return null;
                $side = (int) sqrt($volume / $height);
                if ($side ** 2 * $height !== $volume) return null;
                return $this->numeric($side, 1, 'Divide the volume by the height and take the square root of the square base area.', $m[2]);
            }
        }
        if ($instruction === 'Exact Answers in Terms of π' && preg_match('/^(?:Find the exact|Calculate the) area of a sector with a (radius|diameter) of (\d+) cm and a central angle of (\d+)°,(?: leaving your answer)? in terms of π\.$/uD', $text, $m)) {
            $radius = (int) $m[2]; $angle = (int) $m[3];
            if ($radius <= 0 || $angle <= 0 || $angle > 360) return null;
            $divisor = $m[1] === 'diameter' ? 4 : 1;
            $coefficient = $this->fraction($angle * $radius ** 2, 360 * $divisor);
            $radiusText = $this->fraction($radius, $divisor === 4 ? 2 : 1);
            return $this->symbolic($coefficient.'π', 'Sector area = '.$angle.'/360 × π × ('.$radiusText.')² = '.$coefficient.'π.', 'cm²');
        }
        if (str_starts_with($instruction, 'Find the gradient of the line joining the two points. State whether the line is inclined')
            && preg_match('/^[A-Z]\s*\((-?\d+),\s*(-?\d+)\) and [A-Z]\s*\((-?\d+),\s*(-?\d+)\)$/D', $text, $m)) {
            [$x, $y, $a, $b] = array_map('intval', array_slice($m, 1));
            $dx = $a - $x; $dy = $b - $y;
            if (!$dx) return $dy ? $this->symbolic('Undefined; vertical', 'The x-coordinates are equal.') : null;
            $gradient = $this->fraction($dy, $dx);
            $direction = !$dy ? 'horizontal' : ($dy * $dx > 0 ? 'inclined upwards' : 'inclined downwards');
            return $this->symbolic($gradient.'; '.$direction, 'Gradient = ('.$b.'-('.$y.'))/('.$a.'-('.$x.')) = '.$gradient.'.');
        }
        return null;
    }

    private function proportion(string $instruction, string $text): ?array
    {
        if ($instruction === 'Inverse Proportion' && preg_match('/^(\d+) workers take (\d+) days to build a house\. How long will it take (\d+) workers to build the same house\?$/D', $text, $m)) {
            return $this->numeric((int) $m[1] * (int) $m[2], (int) $m[3], 'Worker-days remain constant: '.$m[1].'×'.$m[2].'/'.$m[3].'.', 'days');
        }
        if (str_starts_with($instruction, 'Rewrite the following statements using (i) the symbols ∝')
            && preg_match('/^([a-zA-Z]) (?:varies directly as|is directly proportional to) ([a-zA-Z])\.$/D', $text, $m)) {
            return $this->symbolic($m[1].' ∝ '.$m[2].'; '.$m[1].'=k'.$m[2], 'The ratio '.$m[1].'/'.$m[2].' is constant k.');
        }
        if ($instruction === 'Find the constant of proportionality "k".'
            && preg_match('/^([a-zA-Z]) (?:varies directly as|is directly proportional to) ([a-zA-Z]), and \1 = (\d+) when \2 = (\d+)\.$/D', $text, $m)) {
            return $this->numeric((int) $m[3], (int) $m[4], 'k='.$m[1].'/'.$m[2].'='.$m[3].'/'.$m[4].'.');
        }
        if ($instruction === 'Find the equation connecting the two given variables.'
            && preg_match('/^([a-zA-Z]) (?:varies inversely as|is inversely proportional to) (the square of |the square root of )?([a-zA-Z])(?: \+ (\d+))?, and \1 = (\d+) when \3 = (\d+)\.$/D', $text, $m)) {
            $variable = $m[3]; $value = (int) $m[6]; $offset = (int) $m[4];
            if ($m[2] === 'the square of ' && !$offset) {
                $base = $value ** 2; $denominator = $variable.'^2';
            } elseif ($m[2] === 'the square root of ' && !$offset) {
                $base = (int) sqrt($value); $denominator = '√'.$variable;
                if ($base ** 2 !== $value) return null;
            } elseif ($m[2] === '') {
                $base = $value + $offset; $denominator = $offset ? '('.$variable.'+'.$offset.')' : $variable;
            } else {
                return null;
            }
            if ($base === 0) return null;
            $constant = (int) $m[5] * $base;
            return $this->symbolic($m[1].'='.$constant.'/'.$denominator, 'Find the inverse proportion constant: k='.$m[5].'×'.$base.'='.$constant.'.');
        }
        return null;
    }

    private function conversion(string $instruction, string $text): ?array
    {
        if (strcasecmp($instruction, 'Convert each of the following') === 0
            && preg_match('/^([\d.]+)\s+(mm|cm|m|km)\s+(?:to|into)\s+(mm|cm|m|km)\.?$/iD', $text, $match)) {
            $scale = ['mm' => 1, 'cm' => 10, 'm' => 1000, 'km' => 1000000];
            $from = strtolower($match[2]); $to = strtolower($match[3]);
            [$n, $d] = $this->amount($match[1]);
            $result = $this->numeric($n * $scale[$from], $d * $scale[$to],
                'Convert '.$match[1].' '.$from.' to '.$to.' using the length conversion factors.', $to);
            $result['answer']['unit_optional'] = true;
            return $result;
        }
        if (!str_starts_with($instruction, '[')) return null;
        $rules = [
            ['/^A bag of rice weighs ([\d.,]+) kg\. How many grams is this\?$/D', 1000, 1, 'g'],
            ['/^A parcel weighs ([\d.,]+) g\. What is its mass in kilograms\?$/D', 1, 1000, 'kg'],
            ['/^A bottle holds ([\d.,]+) L of juice\. How many millilitres is this\?$/D', 1000, 1, 'mL'],
            ['/^A cup contains ([\d.,]+) mL of milk\. Express this volume in litres\.$/D', 1, 1000, 'L'],
            ['/^A pen costs Rs ([\d.,]+)\. How many cents does it cost\?$/D', 100, 1, 'cents'],
            ['/^Sam has ([\d.,]+) cents in his coin jar\. Write this amount in rupees\.$/D', 1, 100, 'Rs'],
            ['/^A song lasts ([\d.,]+) minutes\. How many seconds long is it\?$/D', 60, 1, 's'],
            ['/^Maya holds her breath for ([\d.,]+) seconds\. Express this time in minutes\.$/D', 1, 60, 'min'],
            ['/^A bus journey takes ([\d.,]+) minutes\. Express this time in hours\.$/D', 1, 60, 'h'],
            ['/^A machine runs for ([\d.,]+) seconds\. How many hours does it run\?$/D', 1, 3600, 'h'],
        ];
        foreach ($rules as [$pattern, $multiply, $divide, $unit]) {
            if (!preg_match($pattern, $text, $m)) continue;
            [$n, $d] = $this->amount($m[1]);
            return $this->numeric($n * $multiply, $d * $divide, 'Convert units: '.$m[1].'×'.$multiply.'/'.$divide.'.', $unit);
        }
        return null;
    }
}
