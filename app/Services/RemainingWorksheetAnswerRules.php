<?php

namespace App\Services;

/** Source-bound calculations with complete, labelled answers. */
class RemainingWorksheetAnswerRules
{
    public const FORMS = ['spinner_table', 'cosine_readings', 'cubic_readings', 'gp_divergence'];

    public function __construct(private ExactMathAnswerService $maths) {}

    public function suggest(array $content): ?array
    {
        if (!empty($content['math']) || !empty($content['diagrams'])) return null;
        if (($content['instructions'] ?? '') === '' && ($content['text'] ?? '') === 'A geometric progression is such that its sum to 4 terms is 17 times its sum to 2 terms. Its common ratio is positive and not equal to 1. (a) Find the common ratio. (b) Given that the 6th term is 64, find the first term. (c) Explain why this progression does not have a sum to infinity.') {
            return $this->result('(a) 4; (b) 1/16; (c) |r|=4>1', 'gp_divergence', 'S4/S2=1+r²=17. Thus r=4, a=64/4⁵=1/16, and the series diverges because |r|>1.');
        }
        return null;
    }

    public function suggestDiagram(string $hash, array $content): ?array
    {
        $instruction = $content['instructions'] ?? '';
        $text = trim(preg_replace('/\s+/u', ' ', $content['text'] ?? ''));
        $angle = match ($hash) {
            '82d3df7220c5d8fffae848a4fce2733332df6a4848b9c6d720b3708fa0abd869', 'b2af5d515d7fb1d272db955cd3dc844c169b8b9c7bef48113173e3d01369edcc' => ['Find the unknown marked angle.', 'The length marked 17 is 17 mm. Find both possible values of b, to one decimal place.', 'b', 17*sin(deg2rad(37.4))/10.8, 'sin b=17 sin 37.4°/10.8.'],
            'dd37457293328356871fade9fe25bb5ac9097f1303af66fb51b5af1c24db5d5c', 'd245cba9014d5850298457372cb7342858572f72200414e30be3505148bae865' => ['Find the unknown marked angle.', 'Calculate both possible values of a using the given sides and angle, to one decimal place.', 'a', 6.4*sin(deg2rad(56))/5.7, 'sin a=6.4 sin 56°/5.7.'],
            '0a6c291a0c82d75828787fb08c20f2bd4027124f25204381060c48111424b84c' => ['', 'The attached triangles KLM and KNJ are similar. JKM and NKL are straight lines, KL=6 cm, KM=10.5 cm, KN=10 cm, and area JKN=75 cm². Calculate all possible values of y; the diagram is not to scale.', 'y', 2*75/(10*(10.5*10/6)), 'Similarity gives KJ=17.5 cm. The area formula gives sin y=6/7.'],
            default => null,
        };
        if ($angle && $instruction === $angle[0] && $text === $angle[1]) {
            [, , $variable, $sine, $working] = $angle;
            $principal = rad2deg(asin($sine));
            $answer = $variable.'='.number_format($principal, 1, '.', '').'° or '.$variable.'='.number_format(180-$principal, 1, '.', '').'°';
            return $this->result($answer, 'rounded_angle_values', $working.' The acute and supplementary angles are both valid.', true);
        }
        if ($hash === '27a6e2fded6603dbebdc64dbc92ea4b196251f1b3df79d01d6741eabe193051f' && $instruction === 'A:' && $text === 'A fair five-sided spinner is numbered using the prime numbers 2, 3, 5, 7 and 11. (a) In a game, players spin it twice and add the two numbers obtained. (i) Complete the possibility diagram. (ii) Find the probability that the total of the two numbers is (a) a prime number, (b) a perfect square.') {
            $numbers = [2, 3, 5, 7, 11];
            $rows = []; $prime = $square = 0;
            foreach ($numbers as $first) {
                $row = [];
                foreach ($numbers as $second) {
                    $sum = $first+$second; $row[] = $sum;
                    if (in_array($sum, [2,3,5,7,11,13,17,19], true)) $prime++;
                    $root = (int)sqrt($sum);
                    if ($root*$root === $sum) $square++;
                }
                $rows[] = implode(' ', $row);
            }
            return $this->result('(i) Rows for 2, 3, 5, 7, 11 respectively: '.implode('; ', $rows).'. (ii)(a) '.$prime.'/25; (b) '.intdiv($square, 5).'/5.', 'spinner_table', 'There are 25 equally likely ordered outcomes. Count prime and square sums in the complete table.', true);
        }
        if ($instruction !== '') return null;
        if ($hash === 'f94e20f233f294cbdad2925dde173a677a83d621367189dfd5bdbcbe15652268' && $text === 'The curve has equation y=a cos(bx)+c, where a, b and c are integers. (a) Find a, b and c from the graph. (b) Another curve has equation y=2 sin(3x)+4. Write down (i) the amplitude and (ii) the period in radians.') {
            return $this->result('(a) a=3, b=2, c=-1; (b)(i) 2; (ii) 2π/3', 'cosine_readings', 'Maximum 2, minimum -4 and period π give a=3, b=±2, c=-1. The second curve has amplitude 2 and period 2π/3.', true);
        }
        if ($hash === 'b9afd33d49776988c1984cb62a8a267e91cf87efda5aff0c7088242f5f7e7bd7' && $text === '(a) The diagram shows y=a cos(bx)+c for -360°≤x≤360°. Find a, b and c. (b) The line y=p is tangent to y=3-2 sin(6θ). Find the possible values of p.') {
            return $this->result('(a) a=5, b=3/4, c=-4; (b) p=1 or p=5', 'cosine_readings', 'Maximum 1, minimum -9, period 480° give the parameters. The second curve has extrema 3±2.', true);
        }
        if ($hash === '6857e6d9e41d54296062913d6d73863932adf9efdfdeebf1bdb855b4e0eb93e4' && $text === 'The diagram shows the graph of a cubic curve y=f(x). (a) Find an expression for f(x). (b) Solve f(x)≤0.') {
            return $this->result('(a) f(x)=-(x+2)(x+1)(x-5)/2; (b) -2≤x≤-1 or x≥5', 'cubic_readings', 'The roots are -2, -1 and 5. f(0)=5 gives coefficient -1/2. The curve is non-positive on the two stated intervals.', true);
        }
        return null;
    }

    public function compare(string $response, string $expected, string $form): ?bool
    {
        $clean = fn ($text) => trim(strtr($text, ['−'=>'-', '\\left'=>'', '\\right'=>'', '\\quad'=>' ', '\\qquad'=>' ', '\\text{or}'=>' or ', '\\text{and}'=>' and ']));
        $response = $clean($response); $expected = $clean($expected);
        return match ($form) {
            'spinner_table' => $this->compareSpinner($response, $expected),
            'cosine_readings' => $this->compareCosine($response, $expected),
            'cubic_readings' => $this->compareCubic($response, $expected),
            'gp_divergence' => $this->compareGp($response, $expected),
            default => null,
        };
    }

    private function compareSpinner(string $response, string $expected): ?bool
    {
        $parse = function (string $text): ?array {
            if (!preg_match('/^\(i\)\s*(?:Rows for 2, 3, 5, 7, 11 respectively:\s*)?(.+?)\s*\(ii\)\s*\(a\)\s*(.+?)\s*[;,.]?\s*\(b\)\s*(.+)$/isD', $text, $parts)) return null;
            $rows = preg_split('/\s*(?:;|\n)\s*/', trim($parts[1], " .;\n\r"));
            if (count($rows) !== 5) return null;
            $matrix = [];
            foreach ($rows as $row) {
                $row = trim($row, ' []()');
                if (!preg_match('/^\d{1,2}(?:[ ,]+\d{1,2}){4}$/D', $row)) return null;
                $matrix[] = array_map('intval', preg_split('/[ ,]+/', $row));
            }
            $prime=$this->maths->rationalResponse(rtrim($parts[2], ' .;,'));
            $square=$this->maths->rationalResponse(rtrim($parts[3], ' .;,'));
            return $prime===null||$square===null ? null : [$matrix,$prime,$square];
        };
        $target=$parse($expected); $actual=$parse($response);
        return $target===null||$actual===null ? null : $target===$actual;
    }

    private function labelledPair(string $text): ?array
    {
        return preg_match('/^\(a\)\s*(.+?)\s*[.;]?\s*\(b\)\s*(.+)$/sD', $text, $match) ? [rtrim($match[1], ' .;'),rtrim($match[2], ' .;')] : null;
    }

    private function compareCosine(string $response, string $expected): ?bool
    {
        $target=$this->labelledPair($expected); $actual=$this->labelledPair($response);
        if (!$target || !$actual) return null;
        $actual[0]=preg_replace('/\s*\(b=(-[\d\/]+) (?:gives the same curve|is equivalent)\)$/D',' (b=$1 is equivalent)',$actual[0]);
        $algebra = new AutomaticAlgebraAnswer($this->maths);
        $parameters=$algebra->compare($actual[0],['answer_form'=>'cosine_parameters','final_answer'=>$target[0]]);
        if ($parameters!==true) return $parameters;
        if (str_starts_with($target[1], '(i)')) {
            $parse = function ($value) {
                if (!preg_match('/^\(i\)\s*(.+?)\s*[;,]?\s*\(ii\)\s*(.+)$/sD', $value, $match)) return null;
                $amplitude=$this->maths->rationalResponse(rtrim($match[1], ' ;,'));
                $period=str_replace(['\\pi',' ','\\frac{2π}{3}'],['π','','2π/3'],$match[2]);
                if ($amplitude===null || !preg_match('/^(\d*)π(?:\/(\d+))?$/uD',$period,$pi)) return null;
                return [$amplitude,$this->maths->rationalResponse(($pi[1]?:'1').'/'.($pi[2]??'1'))];
            };
            $a=$parse($actual[1]); $b=$parse($target[1]);
            return $a===null||$b===null?null:$a===$b;
        }
        return $algebra->compare($actual[1], ['answer_form'=>'variable_values','final_answer'=>$target[1]]);
    }

    private function compareCubic(string $response, string $expected): ?bool
    {
        $target=$this->labelledPair($expected); $actual=$this->labelledPair($response);
        if (!$target || !$actual) return null;
        $expression=fn($value)=>preg_replace('/^(?:f\(x\)|y)\s*=\s*/','',$value);
        $correct=(new DerivativeExpression())->compare($expression($actual[0]),$expression($target[0]));
        if ($correct!==true) return $correct;
        $parse=function($value){
            $value=strtr($value,['\\leq'=>'≤','\\le'=>'≤','\\geq'=>'≥','\\ge'=>'≥']);
            $parts=preg_split('/\s*(?:\bor\b|∪|\\\\cup)\s*/u',$value);
            if(count($parts)!==2)return null;
            $intervals=[];
            foreach($parts as $part){
                $part=preg_replace('/\s+/u','',strtr($part,['<='=>'≤','>='=>'≥']));
                if(preg_match('/^(-?\d+)≤x≤(-?\d+)$/uD',$part,$m))$intervals[]=['closed',(int)$m[1],(int)$m[2]];
                elseif(preg_match('/^(-?\d+)≥x≥(-?\d+)$/uD',$part,$m))$intervals[]=['closed',(int)$m[2],(int)$m[1]];
                elseif(preg_match('/^x≥(-?\d+)$/uD',$part,$m)||preg_match('/^(-?\d+)≤x$/uD',$part,$m))$intervals[]=['right',(int)$m[1]];
                else return null;
            }
            sort($intervals);return $intervals;
        };
        $a=$parse($actual[1]);$b=$parse($target[1]);
        return $a===null||$b===null?null:$a===$b;
    }

    private function compareGp(string $response, string $expected): ?bool
    {
        $parse=function($text){
            if(!preg_match('/^\(a\)\s*(?:r\s*=\s*)?(.+?)\s*[;,.]?\s*\(b\)\s*(?:a\s*=\s*)?(.+?)\s*[;,.]?\s*\(c\)\s*(.+)$/sD',$text,$m))return null;
            $r=$this->maths->rationalResponse(rtrim($m[1],' ;,.'));$a=$this->maths->rationalResponse(rtrim($m[2],' ;,.'));
            $reason=preg_replace('/\s+/u','',rtrim($m[3],'. '));
            if($r===null||$a===null)return null;
            if(!in_array($reason,['|r|=4>1','r=4>1','4>1','r>1','|r|>1','r=4,|r|>1'],true))return null;
            return [$r,$a];
        };
        $a=$parse($response);$b=$parse($expected);
        return $a===null||$b===null?null:$a===$b;
    }

    private function result(string $answer,string $form,string $working,bool $diagram=false): array
    {
        return ['supported'=>true,'generator'=>$diagram?VerifiedDiagramAnswerRules::VERSION:'remaining-worksheet-v1','answer'=>['final_answer'=>$answer,'accepted_answers'=>[$answer],'working'=>[$working],'marks'=>null,'marking_method'=>'exact_symbolic','answer_form'=>$form,'unit'=>null,'rubric'=>[]]];
    }
}
