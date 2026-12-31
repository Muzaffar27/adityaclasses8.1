<?php

namespace App\Services;

/** Exact labelled calculations and named numerical quantities from reviewed worksheets. */
class MultipartAnswerRules
{
    public function __construct(private ExactMathAnswerService $maths) {}

    public function suggest(array $content): ?array
    {
        if (!empty($content['diagrams']) || !empty($content['math'])) return null;
        $instruction = $content['instructions'] ?? '';
        $text = $this->prompt($content['text'] ?? '');
        if ($instruction === 'Find the mode.' && preg_match('/^[-\d, ]+$/D', str_replace('−', '-', $text))) {
            $values = preg_split('/\s*,\s*/', str_replace('−', '-', $text));
            if (count($values) < 2 || count($values) > 30) return null;
            foreach ($values as $value) if (!preg_match('/^-?\d{1,5}$/D', $value)) return null;
            $frequencies = array_count_values(array_map('intval', $values));
            $max = max($frequencies);
            if ($max <= 1) return null;
            $modes = array_keys($frequencies, $max, true); sort($modes);
            return $this->result(implode(' and ', $modes), 'number_set', 'Find all values occurring with the greatest frequency.');
        }
        if ($instruction === '' && preg_match('/^A school bus contains (\d{1,3}) students\. The ratio of boys to girls is in the ratio (\d{1,2}): (\d{1,2})\. Find the number of boys and the number of girls in the bus\. \(b\) _+$/D', $text, $m)) {
            [$total, $boys, $girls] = array_map('intval', array_slice($m, 1));
            if (!$boys || !$girls || $total % ($boys+$girls)) return null;
            $share = intdiv($total, $boys+$girls);
            return $this->result('boys='.($boys*$share).'; girls='.($girls*$share), 'named_results', 'Divide the total into the given number of ratio parts.');
        }
        if ($instruction === 'Solve the following equations.' && $text === '(a) 5^(3x) = 125 (b) 4^y = 64 (c) (√3)^(3x) = 1/81') {
            return $this->result('(a) x=1; (b) y=3; (c) x=-8/3', 'labelled_results', 'Write the two sides in the same base: 3x=3, y=3, and 3x/2=-4.');
        }
        if ($instruction !== '') return null;
        if ($text === 'Jashit is paid Rs 9 800 for 40 hours of work. Siddharth earns Rs 250 per hour. (a) What is Jashit’s hourly wage rate? (b) In a month, both Siddharth and Jashit work 120 hours. Who will earn more and by how much? (b)____________') {
            $rate=9800/40;
            return $this->result('Jashit hourly rate=Rs '.$rate.'; Siddharth more=Rs '.((250-$rate)*120), 'named_results', 'Divide the wage by 40 hours, then multiply the difference in hourly pay by 120 hours.');
        }
        if ($text === 'A geometric progression is such that the fifteenth term is equal to 1/8 of the twelfth term. The sum to infinity is 5. (a) Find the first term and common ratio. (b) Find the least number of terms needed for the sum to be greater than 4.999.') {
            return $this->result('(a) a=5/2, r=1/2; (b) 13', 'labelled_results', 'r³=1/8, and a/(1-r)=5. The partial sum exceeds 4.999 when 2ⁿ>5000; 2¹²=4096 and 2¹³=8192.');
        }
        if ($text === 'The 7th and 9th terms of a geometric progression are 27 and 243 respectively. Given that the progression has a positive common ratio, find (i) this common ratio, (ii) the 30th term, giving your answer as a power of 3.') {
            return $this->result('(i) 3; (ii) 3^26', 'labelled_results', 'The squared ratio is 243/27=9. The 30th term is 27×3²³.');
        }
        if ($text === 'Do not use a calculator. The first three terms of a geometric progression are ln 256, ln 16, ln 4. Find the sum to infinity of this progression, giving your answer in the form p ln 2.') {
            return $this->result('16 ln 2', 'log_multiple', 'Write the terms as 8 ln 2, 4 ln 2 and 2 ln 2. The ratio is 1/2 and the infinite sum is 8 ln 2/(1-1/2).');
        }
        if ($text === 'The first three terms of a geometric progression are p^(3x), p^x and p^(-x), where p is a positive integer. Find the nth term of this progression giving your answer in the form p^((a+bn)x).') {
            return $this->result('p^((5-2n)x)', 'progression_power', 'The common ratio is p^(-2x). Multiply the first term by the ratio to the power n-1.');
        }
        if ($text === 'The first three terms of a different geometric progression are (4/3)cos²(3θ), (16/9)cos⁴(3θ) and (64/27)cos⁶(3θ), for 0 < θ < π/3. Find the set of values of θ for which this progression has a sum to infinity.') {
            return $this->result('π/18 < θ < 5π/18', 'pi_interval', 'The nonnegative ratio is (4/3)cos²(3θ). It is less than one when π/6 < 3θ < 5π/6.');
        }
        if ($text === '(a) The first three terms of a geometric progression are (2y+1), 3(2y+1)² and 9(2y+1)³, where y ≠ -1/2. Given that the nth term equals 4 times the (n+2)th term, find the possible values of y, giving your answers as fractions. (b) The first three terms of a different geometric progression are sin θ, 2 sin³ θ and 4 sin⁵ θ, for 0 < θ < π/2. Find the values of θ for which the progression has a sum to infinity.') {
            return $this->result('(a) y=-5/12 or -7/12; (b) 0 < θ < π/4', 'labelled_results', 'The first ratio is 3(2y+1), and 4r²=1. The second ratio is 2sin²θ, which must be less than one.');
        }
        if (preg_match('/^(.+?) owns a manufacturing business\. The financial year ends on 31 December (\d{4})\. (Machinery|Office furniture) is depreciated at (\d{1,2})% per annum using the straight-line method\. Balances on 1 January \2: (machinery|office furniture) at cost \$([\d,]+); provision for depreciation \$([\d,]+)\. \(a\) Calculate depreciation for the year ended 31 December \2\. \(b\) Show the entries in the extracts of the income statement and statement of financial position \(cost, depreciation and net book value\)\.$/iD', $text, $m)) {
            $cost = (int) str_replace(',', '', $m[6]); $prior = (int) str_replace(',', '', $m[7]);
            $expense = $cost*(int)$m[4]/100;
            if (strtolower($m[3]) !== strtolower($m[5]) || $cost <= 0 || $prior < 0 || $prior+$expense > $cost || floor($expense) != $expense) return null;
            $accumulated = $prior+$expense;
            return $this->result('Expense=$'.$expense.'; Cost=$'.$cost.'; Accumulated depreciation=$'.$accumulated.'; Net book value=$'.($cost-$accumulated), 'named_results', 'Apply the straight-line rate to cost, add the existing depreciation provision and deduct the accumulated depreciation from cost.');
        }
        if ($text === 'A garage and car sales business was set up on 1 September 2010 with buildings costing $120,000, plant and equipment $60,000, and motor vehicles $45,000. Buildings are depreciated at 4% per annum on cost using the straight-line method. Plant and equipment is depreciated at 50% per annum on cost. Motor vehicles are depreciated at 10% per annum using the straight-line method. Calculate the depreciation for each of the years ended 31 August 2011 and 31 August 2012 for (i) buildings, (ii) plant and equipment, (iii) motor vehicles.') {
            return $this->result('In both years, Buildings=$'.(120000*4/100).'; Plant and equipment=$'.(60000*50/100).'; Motor vehicles=$'.(45000*10/100), 'two_year_depreciation', 'The annual straight-line amounts are the same in both requested years.');
        }
        return null;
    }

    public function suggestDiagram(string $hash, array $content): ?array
    {
        $instruction = $content['instructions'] ?? '';
        $text = $this->prompt($content['text'] ?? '');
        $result = null;
        if ($hash === '25f2cb6a1378be4f51aa893fdde9dedc8675783a31f417d3377d8e8b5afe3729' && $instruction === 'Pictogram'
            && $text === 'The pictogram shows Manchester United’s result from last season. a) How many matches did they win? b) How many matches did they lose? c) How many matches did they draw? d) How many more matches did they lose than win? e) How many matches did Man Utd play in the whole season? (b)______________ (c)______________ (d)______________ (e)______________') {
            $wins=2*4; $losses=5*4; $draws=2*4+1;
            $result = $this->result('(a) '.$wins.' wins; (b) '.$losses.' losses; (c) '.$draws.' draws; (d) '.($losses-$wins).'; (e) '.($wins+$losses+$draws).' matches', 'labelled_results', 'Each full ball represents four matches, and the quarter ball represents one.');
        } elseif ($hash === 'f0a0bc7f9867f186b1ebcaecc0158d94af27535371a87a7456bbcbfe3a4f47ea' && $instruction === 'Pictogram'
            && $text === 'The pictogram shows the amount of three types of milk a shopkeeper sells in a day. (a) Calculate how many litres of each type of milk the shopkeeper sells in a day. (b) How many more litres of semi-skimmed milk compared to full cream milk does the shopkeeper sell? (c) How many litres does the shopkeeper sell altogether?') {
            $full=9*2; $semi=11*2; $skimmed=4.5*2;
            $result = $this->result('(a) Full cream '.$full.' L, semi-skimmed '.$semi.' L, skimmed '.$skimmed.' L; (b) '.($semi-$full).' L; (c) '.($full+$semi+$skimmed).' L', 'labelled_results', 'Each whole bottle represents two litres, and the half bottle represents one.');
        } elseif ($hash === '0f6a1ad8c4224625954185ca8ce4e54ce50b342f223d191d6792b102eaf7af55' && $instruction === 'Pie Chart'
            && $text === 'A school of 1080 students were asked about their favourite dish. The pie chart represents the information. (a) Express the number of students who like briyani as a fraction in its lowest terms. (b) Express, as a ratio, the number of students who like pizza to kebab. (c) Calculate the number of students who like briyani. (d) Express the number of students who like pizza as a percentage. (e) If the number of students who like noodles and lasagna are the same, calculate the angle representing noodles.') {
            $gcd=BoundedPolynomial::gcd(100,360);
            $result=$this->result('(a) '.intdiv(100,$gcd).'/'.intdiv(360,$gcd).' (lowest terms); (b) 9:7; (c) '.(1080*100/360).'; (d) '.(90*100/360).'%; (e) '.((360-100-90-70)/2).'°','labelled_results','Use the labelled sectors of 100°, 90° and 70°, with 360° representing the whole school.');
        } elseif ($hash === '96b45cbe9e269873f4bd167258b8a1dd8bf986da55d1b47c6a4fcf5b74a8109f' && $instruction === 'Pie Chart'
            && $text === 'In a match between Liverpool and Manchester United, in which Liverpool won 7–0, there were a total of 72,000 spectators. The chart represents the number of men, women and children attending the match. Use the pie chart to answer the following questions. (a) Calculate the angle x. (b) What fraction of spectators were women? (c) Calculate the number of children who attended the match.') {
            $result=$this->result('(a) '.(360-90-70).'°; (b) 1/4; (c) '.(72000*70/360).' children','labelled_results','The women sector is 90°, children 70°, and the remaining angle belongs to men.');
        } elseif ($hash === 'd6e417faeccd0c75e39924dfa090cb2b3650ebd0595170fb7328817b8afce264' && $instruction === 'Miscellaneous'
            && $text === 'Ayesha surveyed her classmates about how they travel to tuition. The Bike bar is misprinted; its correct count is 2 people. Use the other bars as printed. (a) State the counts for Walking, Bus, Bike and Car. (b) State the modal method. (c) Find the total number of students. (d) Find the fraction travelling by bus.') {
            $result=$this->result('(a) Walking 3, Bus 4, Bike 2, Car 5; (b) Car; (c) '.(3+4+2+5).'; (d) 2/7','labelled_results','Use the explicitly corrected Bike count of two with the other three printed bars.');
        } elseif ($instruction === '' && $text === 'Answer the attached question.') {
            if ($hash === '670cf09fadd20a496794834524f9db64d4ea80fd302a08fe2e9345565da21b20') {
                $d=(149-158)/3; $a=158-6*$d;
                $result=$this->result('(a) d='.$d.', a='.$a.'; (b) '.(floor((2*$a-$d)/(-$d))+1).' terms','labelled_results','Subtract the given terms to find the difference and substitute for the first term. The sum is negative when 2a+(n-1)d<0.');
            } elseif ($hash === '3e162fb337d40ffa241eb763fb22797749d13ee339c8a9004fcd6c80675977dd') {
                $r=3; $sum=2.5*($r**10-1)/($r-1);
                $result=$this->result('(a) r='.$r.'; (b) '.round($sum,-2).' (3 s.f.)','labelled_results','The fifth power of the common ratio is 607.5/2.5=243. Use the geometric sum formula and round to the required precision.');
            } elseif ($hash === '59cd346f1462f0af0878f7dffa642cf09c84c20ddbfb6ab9d1d3503f540aa9bc') {
                $d=(161-140)/7; $a=140/7-6*$d;
                $result=$this->result('Common difference='.$d.'; 14th term='.($a+13*$d),'named_results','Each of the seven even terms exceeds the preceding odd term by d. The sum of the odd terms equals 7(a+6d).');
            } elseif ($hash === '2ce9fd04ee524eaa12522a91580d989308f720417017d0fe2b3954a31f7332eb') {
                $result=$this->result('Buildings=$'.((150000-80000)*2/100).'; Computer equipment=$'.(40000*25/100),'named_results','Exclude the land cost before calculating building depreciation; apply the stated straight-line rates.');
            }
        } elseif ($hash === 'de00db0b49587df2424add22536d915a2fafc08a1ba8a1cbc1d67170572f5829' && $instruction === ''
            && $text === 'Answer the attached question. Assume zero residual value, and cap accumulated depreciation at the cost of each asset.') {
            $first=2000*60/100; $second=min($first,2000-$first); $furniture=3000*10/100;
            $result=$this->result('Computer: year 1 $'.$first.'; year 2 $'.$second.'. Office furniture: year 1 $'.$furniture.'; year 2 $'.$furniture.'.','asset_depreciation','Cap the second computer depreciation charge at its remaining carrying value.');
        }
        if ($result !== null) $result['generator'] = VerifiedDiagramAnswerRules::VERSION;
        return $result;
    }

    public function compare(string $response, string $expected, string $form): ?bool
    {
        $response = $this->clean($response); $expected = $this->clean($expected);
        return match ($form) {
            'number_set' => $this->numberSet($response, $expected),
            'named_results' => $this->compareNamed($response, $expected),
            'labelled_results' => $this->compareLabelled($response, $expected),
            'log_multiple' => $this->compareLogMultiple($response, $expected),
            'progression_power' => $this->progressionPower($response, $expected),
            'pi_interval' => $this->piInterval($response, $expected),
            'asset_depreciation' => $this->compareAssets($response, $expected),
            'two_year_depreciation' => $this->compareBothYears($response, $expected),
            default => null,
        };
    }

    private function compareLabelled(string $response, string $expected): ?bool
    {
        $target=$this->parts($expected); $actual=$this->parts($response);
        if (!$target || !$actual) return null;
        if (array_keys($target)!==array_keys($actual)) return false;
        foreach ($target as $label=>$value) {
            $correct=$this->comparePart($actual[$label],$value);
            if ($correct!==true) return $correct;
        }
        return true;
    }

    private function parts(string $text): ?array
    {
        $text=preg_replace('/(^|[;\n]\s*)\b([a-h]|i{1,3}|iv)\)\s*/i', '$1($2) ', $text);
        if (!preg_match('/^\((?:[a-h]|i{1,3}|iv)\)\s*/D', $text)) return null;
        $pieces=preg_split('/\(([a-h]|i{1,3}|iv)\)\s*/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        array_shift($pieces); $parts=[];
        for ($i=0;$i<count($pieces);$i+=2) {
            $label=$pieces[$i]; $value=rtrim(trim($pieces[$i+1]??''), ' ,;.');
            if ($value === '' || isset($parts[$label])) return null;
            $parts[$label]=$value;
        }
        ksort($parts);
        return $parts;
    }

    private function comparePart(string $response,string $expected): ?bool
    {
        if (str_contains($expected,'θ') && str_contains($expected,'π')) return $this->piInterval($response,$expected);
        if (preg_match('/^[a-zA-Z]\s*=/', $expected)) {
            if (preg_match('/^([a-zA-Z])\s*=\s*(.+\bor\b.+)$/iD', $expected, $set)) {
                $response=preg_replace('/^'.preg_quote($set[1], '/').'\s*=\s*/i', '', $response);
                $response=preg_replace('/\bor\s+'.preg_quote($set[1], '/').'\s*=\s*/i','or ',$response);
                return $this->numberSet($response,$set[2]);
            }
            if (preg_match('/^([a-zA-Z])\s*=\s*([^,;]+)$/D', $expected, $single) && !str_contains($response, '=')) return $this->scalar($response,$single[2]);
            return $this->compareNamed($response,$expected);
        }
        if (preg_match('/^[a-zA-Z]+$/D', $expected)) return strcasecmp(trim($response),$expected)===0;
        if (preg_match('/^\d+\s*\^\s*\d+$/D',$expected)) {
            $rules=new ExactFormAnswerRules($this->maths);
            try { $actual=$rules->indexValue($response); $target=$rules->indexValue($expected); return $actual===null?null:$actual===$target; } catch (\DomainException) {return null;}
        }
        if (preg_match('/^[a-zA-Z]/D', $expected) && $this->named($expected)!==null) return $this->compareNamed($response,$expected);
        return $this->scalar($response,$expected);
    }

    private function scalar(string $response, string $expected): ?bool
    {
        $response=trim($response); $expected=trim($expected); $form='equivalent_numeric';
        if (str_ends_with($expected,' (lowest terms)')) {
            $expected=substr($expected,0,-15); $form='lowest_terms_fraction';
            $response=preg_replace('/\s*\(lowest terms\)$/iD','',$response);
        }
        $response=preg_replace('/\s*\(3 s\.f\.\)$/iD','',$response);
        $expected=preg_replace('/\s*\(3 s\.f\.\)$/iD','',$expected);
        if (preg_match('/^(-?\d+)\s*:\s*(\d+)$/D',$expected,$target)) {
            if (!preg_match('/^(-?\d+)\s*:\s*(\d+)$/D',$response,$actual) || !(int)$actual[2] || !(int)$target[2]) return null;
            return $this->maths->rationalResponse($actual[1].'/'.$actual[2])===$this->maths->rationalResponse($target[1].'/'.$target[2]);
        }
        $unit=null;
        if (str_starts_with($expected,'$')) { $unit='$'; $expected=ltrim(substr($expected,1)); }
        elseif (preg_match('/^Rs\s+(.+)$/iD', $expected, $m)) { $unit='Rs'; $expected=$m[1]; }
        elseif (preg_match('/^(.+?)\s*(°|%|\b(?:wins|losses|draws|matches|children|terms|students|litres|liters|L))$/iuD',$expected,$m)) { $expected=trim($m[1]); $unit=strtolower($m[2]); }
        if ($unit==='$') $response=ltrim(ltrim($response,'$'));
        elseif ($unit==='Rs') $response=preg_replace('/^Rs\s+|\s*Rs$/i','',$response);
        elseif ($unit!==null) {
            $suffix=$unit==='l'||$unit==='litres'||$unit==='liters' ? '(?:L|litres|liters)' : preg_quote($unit,'/');
            $response=preg_replace('/\s*'.$suffix.'$/iuD','',$response);
        }
        $response = trim($response);
        if ($this->maths->rationalResponse(str_replace(',', '', $response)) === null) return null;
        return $this->maths->matchesFinalAnswer($response,['final_answer'=>trim($expected),'accepted_answers'=>[],'answer_form'=>$form,'unit'=>null,'marking_method'=>'exact_numeric']);
    }

    private function named(string $text): ?array
    {
        if (preg_match('/^(?:\(a\)\s*)?(?:Rs\s+)?([\d,.]+) per hour[.;]\s*(?:\(b\)\s*)?(Jashit|Siddharth) (?:earns )?(?:Rs\s+)?([\d,.]+) more\.?$/iD',$text,$wage)) {
            $text='Jashit hourly rate=Rs '.$wage[1].'; '.$wage[2].' more=Rs '.$wage[3];
        }
        $text=preg_replace('/(?<=\d),(?=\d{3}(?:\D|$))/','',$text);
        $text=preg_replace('/(?<=\d)\.\s+(?=[A-Za-z])/','; ',$text);
        $parts=preg_split('/\s*[,;]\s*|\s+and\s+(?=\$?\d)/i',rtrim($text,'. ')); $values=[];
        foreach ($parts as $part) {
            if (preg_match('/^([\w][\w -]*?)\s*[:=]\s*(.+)$/D',$part,$m)) [$name,$value]=[$m[1],$m[2]];
            elseif (preg_match('/^([a-zA-Z][a-zA-Z -]*?)\s+(\$?\s*-?\d+(?:[.\/]\d+)?(?:\s*L)?)$/iD',$part,$m)) [$name,$value]=[$m[1],$m[2]];
            elseif (preg_match('/^(\$?\s*-?\d+(?:[.\/]\d+)?(?:\s*L)?)\s+([a-zA-Z][a-zA-Z -]*)$/D',$part,$m)) [$name,$value]=[$m[2],$m[1]];
            else return null;
            $name=strtolower(trim(str_replace('-',' ',$name)));
            $name=strtr($name,['motor vehicles'=>'vehicles','office furniture'=>'furniture','walking'=>'walk','net book value'=>'nbv','depreciation expense'=>'expense','provision for depreciation'=>'accumulated depreciation']);
            if (isset($values[$name])) return null;
            $values[$name]=trim($value);
        }
        ksort($values);
        return $values?:null;
    }

    private function compareNamed(string $response,string $expected): ?bool
    {
        $target=$this->named($expected); $actual=$this->named($response);
        if (!$target||!$actual) return null;
        if (array_keys($target)!==array_keys($actual)) return null;
        foreach ($target as $name=>$value) {
            $correct = $this->scalar($actual[$name], $value);
            if ($correct !== true) return $correct;
        }
        return true;
    }

    private function compareAssets(string $response,string $expected): ?bool
    {
        $expand=function($text){
            if (!preg_match('/^Computer:\s*(.+?)\.\s*Office furniture:\s*(.+?)\.?$/iD',$text,$m)) return $text;
            return preg_replace('/year\s+([12])\s+(\$?[\d,]+)/i','computer year $1=$2',$m[1]).'; '.preg_replace('/year\s+([12])\s+(\$?[\d,]+)/i','furniture year $1=$2',$m[2]);
        };
        return $this->compareNamed($expand($response),$expand($expected));
    }

    private function compareBothYears(string $response, string $expected): ?bool
    {
        $pattern = '/^(?:In )?both years\s*[:,]?\s*/i';
        if (!preg_match($pattern, $expected)) return null;
        $target = preg_replace($pattern, '', $expected);
        if (preg_match($pattern, $response)) return $this->compareNamed(preg_replace($pattern, '', $response), $target);
        if (!preg_match('/^(?:Year\s*1|2011)\s*:\s*(.+?)\s*[.;]\s*(?:Year\s*2|2012)\s*:\s*(.+)$/isD', $response, $years)) return null;
        foreach ([$years[1], $years[2]] as $year) {
            $correct = $this->compareNamed($year, $target);
            if ($correct !== true) return $correct;
        }
        return true;
    }

    private function numberSet(string $response,string $expected): ?bool
    {
        $values=function($text){$result=[];foreach(preg_split('/\s*(?:,|\bor\b|\band\b|;)\s*/i',$text) as $part){$value=$this->maths->rationalResponse($part);if($value===null)return null;$result[]=$value;}sort($result);return $result;};
        $actual=$values($response);$target=$values($expected);
        return $actual===null||$target===null?null:$actual===$target;
    }

    private function logCoefficient(string $text): ?array
    {
        return preg_match('/^([+-]?\d+(?:\/\d+)?)\s*(?:[×*]\s*)?(?:\\\\ln|ln)\s*\(?2\)?$/D',$text,$m)?$this->maths->rationalResponse($m[1]):null;
    }

    private function compareLogMultiple(string $response, string $expected): ?bool
    {
        $actual = $this->logCoefficient($response);
        $target = $this->logCoefficient($expected);
        return $actual === null || $target === null ? null : $actual === $target;
    }

    private function progressionPower(string $response,string $expected): ?bool
    {
        $parse=function($text){if(!preg_match('/^p\^\((\([^()]+\)x|x\([^()]+\))\)$/D',str_replace(['{','}'],['(',')'],preg_replace('/\s+/u','',$text)),$m))return null;return (new BoundedPolynomial())->parse($m[1]);};
        try {$a=$parse($response);$b=$parse($expected);return $a===null||$b===null?null:$a===$b;}catch(\DomainException){return null;}
    }

    private function piInterval(string $response,string $expected): ?bool
    {
        $parse=function($text){
            $text=str_replace(['\\pi','\\theta','\\lt',' '],['π','θ','<',''],$text);
            $text=preg_replace('/\\\\(?:frac|dfrac|tfrac)\{(\d*π)\}\{(\d+)\}/u','$1/$2',$text);
            if (preg_match('/^(.+)>θ>(.+)$/uD', $text, $reverse)) $text = $reverse[2].'<θ<'.$reverse[1];
            if (!preg_match('/^(.+)<θ<(.+)$/uD',$text,$m)) return null;
            $bound=function($value){if($value==='0')return [0,1];if(!preg_match('/^(\d*)π(?:\/(\d+))?$/uD',$value,$v))return null;return $this->maths->rationalResponse(($v[1]?:'1').'/'.($v[2]??'1'));};
            $lower=$bound($m[1]);$upper=$bound($m[2]);return $lower===null||$upper===null?null:[$lower,$upper];
        };
        $a=$parse($response);$b=$parse($expected);return $a===null||$b===null?null:$a===$b;
    }

    private function clean(string $text): string
    {
        return trim(str_replace(['−','\\left','\\right','\\quad','\\qquad','\\,','\\$'],['-','','',' ',' ',' ','$'],preg_replace('/\\\\(?:text|mathrm)\{([^{}]+)\}/','$1',$text)));
    }

    private function prompt(string $text): string { return trim(preg_replace('/\s+/u',' ',$text)); }

    private function result(string $answer,string $form,string $working): array
    {
        return ['supported'=>true,'generator'=>'local-multipart-worksheet-v1','answer'=>['final_answer'=>$answer,'accepted_answers'=>[$answer],'working'=>[$working],'marks'=>null,'marking_method'=>'exact_symbolic','answer_form'=>$form,'unit'=>null,'rubric'=>[]]];
    }
}
