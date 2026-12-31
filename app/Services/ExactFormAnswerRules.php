<?php

namespace App\Services;

use DomainException;

/** Independent solutions for bounded exact-form worksheet questions. */
class ExactFormAnswerRules
{
    private array $tokens = [];
    private int $position = 0;

    public function __construct(private ExactMathAnswerService $maths) {}

    public function suggest(array $content): ?array
    {
        if (!empty($content['diagrams'])) return null;
        $instruction = trim(preg_replace('/\s+/u', ' ', $content['instructions'] ?? ''));
        if ($instruction === '' && preg_match('/^Find the distance between \((-?\d{1,3}),\s*(-?\d{1,3})\) and \((-?\d{1,3}),\s*(-?\d{1,3})\)\.$/D', $content['text'] ?? '', $points)) {
            $squared = ((int) $points[3] - (int) $points[1]) ** 2 + ((int) $points[4] - (int) $points[2]) ** 2;
            $terms = $this->surdTerms('√'.$squared, false);
            if ($terms && !isset($terms[1])) return $this->result($this->formatSurds($terms), 'simplified_surd', 'Use the distance formula and simplify the square root.');
        }
        if (!preg_match('/^(?:Simplify|Evaluate the following using standard form|Write down the conjugate|Expand each of the followings|Find the first 4 terms)/i', $instruction)) return null;
        $text = trim($content['text'] ?? '');
        if ($text !== '' && isset($content['math'])) return null;
        try {
            if (isset($content['math'])) $text = $this->mathText($content['math']);
            if ($text === '' || strlen($text) > 300) return null;
            if ($instruction === 'Simplify and evaluate where possible.' && preg_match('/^([a-zA-Z])\^-([1-9]\d?)$/D', $this->normalize($text), $negative)) {
                return $this->result('1/'.$negative[1].'^'.$negative[2], 'reciprocal_power', 'A negative power is the reciprocal of the corresponding positive power.');
            }
            if (preg_match('/^Simplify (?:the following leaving your answer|and give your answer) in index form\.?$/iD', $instruction)) {
                $power = $this->indexSolution($text);
                return $power ? $this->result($power[0].'^'.$power[1], 'index_form', 'Apply the product, quotient and power laws for the same base.') : null;
            }
            if (preg_match('/^Evaluate the following using standard form\./i', $instruction)) {
                $answer = $this->maths->scientificOperation($this->normalize($text));
                return $answer ? $this->result($answer, 'standard_form', 'Combine the decimal coefficients and powers of ten, then normalize the coefficient.') : null;
            }
            if (preg_match('/^Write down the conjugate(?: of the expression in part \([a-z]\) only)?\.?$/iD', $instruction)) {
                $terms = $this->surdTerms($text, false);
                if (!$terms || count($terms) !== 2 || !isset($terms[1])) return null;
                foreach ($terms as $root => $coefficient) if ($root !== 1) $terms[$root] = -$coefficient;
                return $this->result($this->formatSurds($terms),'simplified_surd','Keep the rational term and reverse the sign of the surd.');
            }
            if (preg_match('/^Simplify[.:]?$/iD', $instruction) && str_contains($text, '√')) {
                $terms = $this->surdSolution($text);
                return $terms ? $this->result($this->formatSurds($terms),'simplified_surd','Extract perfect-square factors and combine like surds.') : null;
            }
            if (in_array($instruction, ['Expand each of the followings:', 'Find the first 4 terms, in ascending powers of x, in the following expansions:'], true)) {
                $ascending = str_starts_with($instruction, 'Find the first');
                $answer = $this->binomialSolution($this->normalize($text), $ascending);
                return $answer !== null ? $this->result($answer, $ascending ? 'ascending_binomial' : 'expanded_binomial', 'Apply the binomial theorem to obtain the requested terms.') : null;
            }
        } catch (DomainException|\ArithmeticError) {
            return null;
        }
        return null;
    }

    private function result(string $answer, string $form, string $working): array
    {
        return ['supported'=>true, 'generator'=>'local-exact-forms-v1', 'answer'=>[
            'final_answer'=>$answer, 'accepted_answers'=>[$answer], 'working'=>[$working.' '.$answer.'.'], 'marks'=>null,
            'marking_method'=>'exact_symbolic', 'answer_form'=>$form, 'unit'=>null, 'rubric'=>[],
        ]];
    }

    private function mathText(mixed $node, int $depth = 0): string
    {
        if (!is_array($node) || $depth > 12) throw new DomainException('Math expression exceeds bounds.');
        return match ($node['type'] ?? '') {
            'number', 'variable', 'operator' => (string) $node['value'],
            'expression' => is_array($node['children'] ?? null) ? implode('', array_map(fn ($child) => $this->mathText($child,$depth+1),$node['children'])) : throw new DomainException('Malformed expression.'),
            'power' => (in_array($node['base']['type'] ?? '', ['number','variable'], true)
                ? $this->mathText($node['base'] ?? null,$depth+1) : '('.$this->mathText($node['base'] ?? null,$depth+1).')').'^'.$this->mathText($node['exponent'] ?? null,$depth+1),
            default => throw new DomainException('Unsupported exact form.'),
        };
    }

    private function normalize(string $text): string
    {
        $text = strtr($text,['−'=>'-','–'=>'-','×'=>'*','÷'=>'/','\\times'=>'*','\\cdot'=>'*','\\div'=>'/','\\left'=>'','\\right'=>'','\\('=>'', '\\)'=>'']);
        $text = preg_replace('/\^\{([+-]?\d{1,3})\}/','^$1',$text);
        $text = preg_replace_callback('/[⁰¹²³⁴⁵⁶⁷⁸⁹⁻]+/u',fn($m)=>'^'.strtr($m[0],['⁰'=>'0','¹'=>'1','²'=>'2','³'=>'3','⁴'=>'4','⁵'=>'5','⁶'=>'6','⁷'=>'7','⁸'=>'8','⁹'=>'9','⁻'=>'-']),$text);
        return preg_replace('/\s+/u','',$text);
    }

    public function indexValue(string $text): ?array
    {
        if (!preg_match('/^([a-zA-Z]|[2-9]|[1-9]\d{1,5})\^([+-]?\d{1,3})$/D',$this->normalize($text),$match)) return null;
        if (abs((int)$match[2]) > 100) return null;
        return [$match[1],(int)$match[2]];
    }

    public function reciprocalValue(string $text): ?array
    {
        $text = $this->normalize($text);
        $text = preg_replace('/\\\\frac\{1\}\{([a-zA-Z]\^\d{1,2})\}/', '1/$1', $text);
        if (!preg_match('/^1\/([a-zA-Z])\^([1-9]\d?)$/D', $text, $match)) return null;
        return [$match[1], (int) $match[2]];
    }

    private function indexSolution(string $text): ?array
    {
        $text = $this->normalize($text);
        if (!preg_match('/^[a-zA-Z0-9()^*\/+\-]+$/D',$text)) return null;
        preg_match_all('/\d+|[a-zA-Z()^*\/+\-]/',$text,$matches);
        $this->tokens=$matches[0]; $this->position=0;
        $value=$this->indexProduct(0);
        return $this->position===count($this->tokens) ? $value : null;
    }

    private function indexProduct(int $depth): array
    {
        if ($depth > 12) throw new DomainException('Index expression exceeds bounds.');
        $value=$this->indexFactor($depth);
        while (in_array($this->tokens[$this->position]??null,['*','/'],true)) {
            $operator=$this->tokens[$this->position++]; $next=$this->indexFactor($depth);
            if ($next[0]!==$value[0]) throw new DomainException('Index bases differ.');
            $value[1]+=$operator==='*'?$next[1]:-$next[1];
            if (abs($value[1])>100) throw new DomainException('Index exceeds bounds.');
        }
        return $value;
    }

    private function indexFactor(int $depth): array
    {
        $token=$this->tokens[$this->position++]??null;
        if ($token==='(') {
            $value=$this->indexProduct($depth+1);
            if (($this->tokens[$this->position++]??null)!==')') throw new DomainException('Unbalanced index expression.');
        } elseif ($token!==null&&preg_match('/^(?:[a-zA-Z]|[2-9]|[1-9]\d{1,5})$/D',$token)) $value=[$token,1];
        else throw new DomainException('Unsupported index base.');
        if (($this->tokens[$this->position]??null)==='^') {
            $this->position++; $sign=1;
            if (in_array($this->tokens[$this->position]??null,['+','-'],true)) $sign=$this->tokens[$this->position++]==='-'?-1:1;
            $power=$this->tokens[$this->position++]??'';
            if (!ctype_digit($power)||strlen($power)>3) throw new DomainException('Unsupported index.');
            $value[1]*=$sign*(int)$power;
            if (abs($value[1])>100) throw new DomainException('Index exceeds bounds.');
        }
        return $value;
    }

    public function standardValue(string $text): ?array
    {
        if (!preg_match('/^([+-]?\d+(?:\.\d+)?)\*10\^([+-]?\d{1,2})$/D',$this->normalize($text),$match)) return null;
        $value=$this->maths->rationalResponse($match[1]);
        if (!$value||abs($value[0])<$value[1]||abs($value[0])>=10*$value[1]) return null;
        return [$value,(int)$match[2]];
    }

    private function binomialSolution(string $text, bool $firstFour): ?string
    {
        if (!preg_match('/^\(([1-9]\d?)([+-])([1-9]\d?)?(a?)x\)\^([2-9]|1[0-2])$/D', $text, $match)) return null;
        $constant = (int) $match[1];
        $linear = ($match[2] === '-' ? -1 : 1) * (int) ($match[3] !== '' ? $match[3] : 1);
        $parameter = $match[4];
        $power = (int) $match[5];
        if ($firstFour && $power < 3) return null;
        $answer = '';
        $choose = 1;
        for ($index = 0; $index <= ($firstFour ? 3 : $power); $index++) {
            $coefficient = $choose * $constant ** ($power - $index) * $linear ** $index;
            if (!is_int($coefficient) || abs($coefficient) > 100000000) return null;
            $answer .= ($coefficient < 0 ? '-' : ($index ? '+' : '')).($index && abs($coefficient) === 1 ? '' : abs($coefficient));
            if ($index) {
                $exponent = $index > 1 ? '^'.$index : '';
                $answer .= ($parameter !== '' ? $parameter.$exponent : '').'x'.$exponent;
            }
            $choose = intdiv($choose * ($power - $index), $index + 1);
        }
        return $answer;
    }

    public function binomialValue(string $text, bool $ascending): ?array
    {
        $text = $this->normalize($text);
        $terms = [];
        $last = -1;
        foreach (preg_split('/(?=[+-])/', $text, -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $parameter = false;
            if (preg_match('/^([+-]?\d{1,9})$/D', $term, $match)) {
                $power = 0; $coefficient = (int) $match[1];
            } elseif (preg_match('/^([+-]?)(\d{1,9})?\*?x(?:\^([1-9]|1[0-2]))?$/D', $term, $match)) {
                $power = (int) ($match[3] ?? 1);
                $coefficient = ($match[1] === '-' ? -1 : 1) * (int) (($match[2] ?? '') !== '' ? $match[2] : 1);
            } elseif (preg_match('/^([+-]?)(\d{1,9})?\*?(a|x)(?:\^([1-9]|1[0-2]))?\*?(a|x)(?:\^([1-9]|1[0-2]))?$/D', $term, $match, PREG_UNMATCHED_AS_NULL)) {
                $power = (int) ($match[4] ?? 1);
                if ($match[3] === $match[5] || $power !== (int) ($match[6] ?? 1)) return null;
                $parameter = true;
                $coefficient = ($match[1] === '-' ? -1 : 1) * (int) ($match[2] ?? 1);
            } else return null;
            $termKey = $parameter ? 'ax'.$power : $power;
            if (!$coefficient || isset($terms[$termKey]) || ($ascending && $power <= $last)) return null;
            $terms[$termKey] = $coefficient;
            $last = $power;
        }
        ksort($terms);
        return $terms ?: null;
    }

    public function surdTerms(string $text, bool $simplified): ?array
    {
        $text=$this->normalize($text);
        $text=preg_replace('/\\\\sqrt\{(\d{1,5})\}/','√$1',$text);
        if ($text===''||strlen($text)>200) return null;
        $terms=[];
        foreach (preg_split('/(?=[+-])/',$text,-1,PREG_SPLIT_NO_EMPTY) as $term) {
            if (preg_match('/^([+-]?\d*)\*?√(\d{1,5})$/uD',$term,$m)) {
                $coefficient=match($m[1]){'','+'=>1,'-'=>-1,default=>(int)$m[1]}; $root=(int)$m[2];
                if ($root===0||!$coefficient||abs($coefficient)>100000) return null;
                $factor=1;
                for ($i=2;$i*$i<=$root;$i++) while ($root%($i*$i)===0) { $factor*=$i; $root=intdiv($root,$i*$i); }
                if ($simplified&&($factor!==1||$root===1)) return null;
                $coefficient*=$factor;
            } elseif (preg_match('/^[+-]?\d{1,6}$/D',$term)) { $root=1; $coefficient=(int)$term; }
            else return null;
            if ($simplified&&isset($terms[$root])) return null;
            $terms[$root]=($terms[$root]??0)+$coefficient;
        }
        ksort($terms);
        return array_filter($terms,fn($value)=>$value!==0);
    }

    private function surdSolution(string $text): ?array
    {
        $text = $this->normalize($text);
        if (preg_match('/^√(\d{1,3})\*√(\d{1,3})$/uD', $text, $match)) {
            return $this->surdTerms('√'.((int) $match[1] * (int) $match[2]), false);
        }
        if (preg_match('/^(\d{1,4})\/√(\d{1,3})$/uD', $text, $match)) {
            $n = (int) $match[1]; $r = (int) $match[2];
            if (!$r || $n % $r !== 0) return null;
            return $this->surdTerms(intdiv($n, $r).'√'.$r, false);
        }
        if (preg_match('/^(\d{1,4})\/\(√(\d{1,3})([+-]\d{1,3})\)$/uD', $text, $match)) {
            $n = (int) $match[1]; $r = (int) $match[2]; $a = (int) $match[3];
            $denominator = $r - $a ** 2;
            if (!$denominator || $n % $denominator !== 0) return null;
            $coefficient = intdiv($n, $denominator);
            $constant = -$a * $coefficient;
            return $this->surdTerms($coefficient.'√'.$r.($constant >= 0 ? '+' : '').$constant, false);
        }
        return $this->surdTerms($text, false);
    }

    private function formatSurds(array $terms): string
    {
        $answer='';
        foreach ($terms as $root=>$coefficient) {
            $answer.=($coefficient<0?'-':($answer===''?'':'+'));
            $answer.=($root===1||abs($coefficient)!==1?(string)abs($coefficient):'').($root!==1?'√'.$root:'');
        }
        return $answer===''?'0':$answer;
    }
}
