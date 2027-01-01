<?php

namespace App\Services;

/** Calculated financial statements from verified source balances. */
class FinancialStatementAnswerRules
{
    public const FORMS = ['income_statement','financial_position'];

    public function suggest(string $hash, array $content): ?array
    {
        if (($content['instructions'] ?? '') !== '') return null;
        $text=$content['text']??'';
        $income=match ($hash) {
            'e19b150b2b25c41dc2a3a29ac5998f8cb4cfd25324d243e69473ea394e6be49e' => [287000,3150,15340,143800,0,0,17990,'commission income',4900,['wages'=>26500,'computer maintenance'=>12200,'rent/rates'=>10000,'interest'=>2400,'heat/light'=>7300,'advertising'=>12600,'general expenses'=>8700]],
            'e06089b7565f7769fb79053c6e62a7dc27235972e19e4bee92a416c511308721' => [419000,7800,28900,242000,6200,11500,22500,'rent received',9000,['administration'=>30000,'water/electricity'=>12400,'wages/salaries'=>51600,'advertising'=>24000,'general expenses'=>17400,'loan interest'=>60000*8/100]],
            'f64d2dd146153d6b4fe73dab6f89817372ea8f51158e83e49dcdb69bc58ff664' => [475000,0,31000,255000,7900,0,26400,'commission income',12300,['wages'=>87000,'computer repairs'=>21600,'rent/rates'=>22750,'marketing'=>12600,'loan interest'=>2100,'heat/light'=>9750,'general expenses'=>14300]],
            '3bb7e1924b5c30f037b5f7b48bf5c6047b4af5a5007f50c31794f9c50e610702' => [265000,0,26000,135000,8200,3100,19500,'rent received',8500,['wages/salaries'=>41000,'motor vehicle expenses'=>6800,'rent payable'=>15000,'interest'=>3000,'heat/light'=>5050,'advertising'=>9000,'general expenses'=>17700]],
            default=>null,
        };
        $boris='Answer the attached question. Clarifications: carriage is carriage inwards; the $60,000 loan was outstanding throughout the financial year, with interest at 8% per annum.';
        $shobi='Answer the attached question. For this exercise, prepare the income statement before depreciation because depreciation figures and rates are not supplied.';
        $prompt=match($hash){'e06089b7565f7769fb79053c6e62a7dc27235972e19e4bee92a416c511308721'=>$boris,'3bb7e1924b5c30f037b5f7b48bf5c6047b4af5a5007f50c31794f9c50e610702'=>$shobi,default=>'Answer the attached question.'};
        if ($income && $text===$prompt) {
            [$sales,$returnsIn,$opening,$purchases,$returnsOut,$carriage,$closing,$otherLabel,$other,$expenses]=$income;
            $net=$sales-$returnsIn; $cost=$opening+$purchases-$returnsOut+$carriage-$closing; $gross=$net-$cost;
            $subtotal=$gross+$other; $expenseTotal=array_sum($expenses); $profit=$subtotal-$expenseTotal;
            $profitLabel=$prompt===$shobi?'Profit before depreciation':'Profit for year';
            $answer='Revenue '.$this->money($sales).($returnsIn?' less returns inwards '.$this->money($returnsIn).' = net sales '.$this->money($net):'').'. Opening inventory '.$this->money($opening).' + purchases '.$this->money($purchases).($returnsOut?' − returns outwards '.$this->money($returnsOut):'').($carriage?' + carriage inwards '.$this->money($carriage):'').' − closing inventory '.$this->money($closing).' = cost of sales '.$this->money($cost).'. Gross profit '.$this->money($gross).'. Add '.$otherLabel.' '.$this->money($other).' = '.$this->money($subtotal).'. Expenses — '.$this->format($expenses).'; total '.$this->money($expenseTotal).'. '.$profitLabel.' $'.$this->money($profit).'.';
            return $this->result($answer,'income_statement','Calculate net sales and cost of sales, deduct cost of sales for gross profit, add the other income and deduct all expenses.');
        }
        if ($text!=='Answer the attached question.') return null;
        $position=match ($hash) {
            '932da155c675a39e8a11f2df73fc4b4f1a03ab0051c13512cb1552c871e1fc61' => [['land/buildings'=>141000,'computers'=>28000,'fixtures/fittings'=>5400],['inventory'=>26400,'receivables'=>38300],80000,64200,25000,60000,['payables'=>33150,'overdraft'=>6750,'June 2019 loan'=>20000]],
            'd09fcb6dcaaf5f8b47fdceef148979cec67cd07bac36333006ac060f587d25cb' => [['premises'=>100000,'computers'=>40000,'fixtures/fittings'=>10000],['inventory'=>22500,'receivables'=>37400,'bank'=>4000],129300,26300,20700,60000,['payables'=>19000]],
            '245c6cb1d517637dc91fca52c992956aeafd275460e4225ac1ee9133409cae6c' => [['leasehold property'=>50000,'equipment'=>54000],['inventory'=>3870,'receivables'=>6750,'bank'=>5150],51400,21560,8500,52000,['payables'=>3310]],
            'ec981501a083645f8969b109d4031a77d6b93d032fe44c6ff759107f76d2aa13' => [['leasehold premises'=>73500,'computers'=>44000,'furniture'=>15500],['inventory'=>17000,'cash/bank'=>520,'receivables'=>16990],80680,56230,28000,0,['payables'=>18600,'bank loan'=>40000]],
            '73158fde6ed8e994938c9df81cca1a14ad537d7b26f734471bebc2aed44a9e9e' => [['motor vehicles'=>20000,'premises'=>48000],['inventory'=>12600,'receivables'=>17940,'cash'=>270],50000,18690,11310,30000,['overdraft'=>1680,'payables'=>9750]],
            default=>null,
        };
        if (!$position) return null;
        [$nonCurrent,$current,$capital,$profit,$drawings,$longLoan,$liabilities]=$position;
        $assets=array_sum($nonCurrent)+array_sum($current); $equity=$capital+$profit-$drawings; $shortTotal=array_sum($liabilities);
        if ($assets!==$equity+$longLoan+$shortTotal) return null;
        $answer='Non-current assets — '.$this->format($nonCurrent).'; total '.$this->money(array_sum($nonCurrent)).'. Current assets — '.$this->format($current).'; total '.$this->money(array_sum($current)).'. Total assets '.$this->money($assets).'. Capital '.$this->money($capital).' + profit '.$this->money($profit).' − drawings '.$this->money($drawings).' = closing equity '.$this->money($equity).'. '.($longLoan?'Non-current loan '.$this->money($longLoan).'. ':'').'Current liabilities — '.$this->format($liabilities).'; total '.$this->money($shortTotal).'. Total equity and liabilities $'.$this->money($assets).'.';
        return $this->result($answer,'financial_position','Classify assets and liabilities by maturity, calculate closing equity and verify that assets equal equity plus liabilities.');
    }

    public function compare(string $response,string $expected,string $form): ?bool
    {
        $parse=fn($text)=>$form==='income_statement'?$this->income($this->clean($text)):$this->position($this->clean($text));
        $target=$parse($expected);$actual=$parse($response);
        return $target===null||$actual===null?null:$target===$actual;
    }

    private function income(string $text): ?array
    {
        $beforeDepreciation=str_contains(strtolower($text),'profit before depreciation');
        if($beforeDepreciation)$text=preg_replace('/profit before depreciation/i','Profit for year',$text);
        $text=preg_replace('/^income statement\s*:\s*/i','',$text);
        $pattern='/^revenue\s+([\d,]+)(?:\s+less returns inwards\s+([\d,]+)\s*=\s*net sales\s+([\d,]+))?\.\s*opening inventory\s+([\d,]+)\s*\+\s*purchases\s+([\d,]+)(?:\s*-\s*returns outwards\s+([\d,]+))?(?:\s*\+\s*carriage inwards\s+([\d,]+))?\s*-\s*closing inventory\s+([\d,]+)\s*=\s*cost of sales\s+([\d,]+)\.\s*gross profit\s+([\d,]+)[.;]\s*add\s+(commission income|commission received|commission receivable|rent received|rent income|rent receivable)\s+([\d,]+)(?:\s*=|,\s*giving)\s*([\d,]+)\.\s*expenses\s*[-:]\s*(.+?)[;. ]+\s*(?:total expenses|total)\s+([\d,]+)\.\s*profit for (?:the )?year\s+([\d,]+)\.?$/isD';
        if (!preg_match($pattern,$text,$m,PREG_UNMATCHED_AS_NULL)) return null;
        $values=[];
        foreach ([1,2,3,4,5,6,7,8,9,10,12,13,15,16] as $index) {
            $amount=$m[$index]===null?null:$this->amount($m[$index]);
            if ($m[$index]!==null && $amount===null) return null;
            $values[$index]=$amount;
        }
        $expenses=$this->entries($m[14]);
        if ($expenses===null) return null;
        $values[11]=str_starts_with(strtolower($m[11]),'commission')?'commission':'rent';
        $values[14]=$expenses;
        ksort($values);
        $values['before_depreciation']=$beforeDepreciation;
        return $values;
    }

    private function position(string $text): ?array
    {
        $text=preg_replace('/^statement of financial position(?:\s*\([^()]+\))?\s*:\s*/i','',$text);
        $text=preg_replace('/[.;]\s*current payables\s+([\d,]+)\./i','. Current liabilities - payables $1.',$text);
        $text=preg_replace('/(?<=\d)\s+and\s+(?=bank loan\s+\d)/i','; ',$text);
        $text=preg_replace('/(?<=\d),\s+(?=total\s+\d)/i','; ',$text);
        $pattern='/^non-current assets\s*[-:]\s*(.+?);\s*total\s+([\d,]+)\.\s*current assets\s*[-:]\s*(.+?);\s*total\s+([\d,]+)\.\s*total assets\s+([\d,]+)\.\s*capital\s+([\d,]+)\s*\+\s*profit\s+([\d,]+)\s*-\s*drawings\s+([\d,]+)\s*=\s*closing (?:equity|capital)\s+([\d,]+)\.\s*(?:non-current loan\s+([\d,]+)\.\s*)?current liabilities\s*[-:]\s*(.+?)(?:;\s*total\s+([\d,]+))?\.\s*total equity and liabilities\s+([\d,]+)\.?$/isD';
        if (!preg_match($pattern,$text,$m,PREG_UNMATCHED_AS_NULL)) return null;
        $nonCurrent=$this->entries($m[1]);$current=$this->entries($m[3]);$liabilities=$this->entries($m[11]);
        if ($nonCurrent===null||$current===null||$liabilities===null) return null;
        $values=[];
        foreach ([2,4,5,6,7,8,9,10,12,13] as $index) {
            $amount=$m[$index]===null?null:$this->amount($m[$index]);
            if ($m[$index]!==null && $amount===null) return null;
            $values[$index]=$amount;
        }
        // The single-current-liability format does not need a repeated subtotal.
        if ($values[12]===null) $values[12]=array_sum($liabilities);
        return [$nonCurrent,$current,$liabilities,$values];
    }

    private function entries(string $text): ?array
    {
        $entries=[];
        foreach (preg_split('/\s*;\s*|(?<=\d),\s+(?=[a-z])/i',trim($text,' .;')) as $entry) {
            if (!preg_match('/^(.+?)\s+([\d,]+)$/D',trim($entry),$m)) return null;
            $label=$this->label(strtolower(trim($m[1])));$amount=$this->amount($m[2]);
            if ($amount===null||isset($entries[$label])) return null;
            $entries[$label]=$amount;
        }
        ksort($entries);return $entries;
    }

    private function label(string $label): string
    {
        return match ($label) {
            'land and buildings'=>'land/buildings','fixtures and fittings'=>'fixtures/fittings','computer equipment'=>'computers','office furniture'=>'furniture',
            'trade receivables','accounts receivable','debtors'=>'receivables','trade payables','accounts payable','creditors'=>'payables',
            'bank overdraft'=>'overdraft','cash and bank'=>'cash/bank','cash at bank'=>'bank','wages','wages and salaries'=>'wages/salaries',
            'rent and rates'=>'rent/rates','bank interest','bank loan interest','loan interest'=>'interest','heat and light','heat light and power'=>'heat/light',
            'administration expenses'=>'administration','water and electricity'=>'water/electricity','marketing expenses'=>'marketing',
            default=>$label,
        };
    }

    private function clean(string $text): string
    {
        $text=preg_replace('/\\\\(?:text|mathrm)\{([^{}]+)\}/u','$1',$text);
        return trim(preg_replace('/\s+/u',' ',strtr($text,['—'=>'-','–'=>'-','−'=>'-','\\$'=>'','$'=>'','\\quad'=>' ','\\qquad'=>' '])));
    }

    private function amount(string $value): ?int { return preg_match('/^(?:\d{1,9}|\d{1,3}(?:,\d{3}){1,2})$/D',$value)?(int)str_replace(',','',$value):null; }
    private function money(int|float $amount): string { return number_format($amount); }
    private function format(array $entries): string { return implode('; ',array_map(fn($label,$amount)=>$label.' '.$this->money($amount),array_keys($entries),$entries)); }
    private function result(string $answer,string $form,string $working): array { return ['supported'=>true,'generator'=>VerifiedDiagramAnswerRules::VERSION,'answer'=>['final_answer'=>$answer,'accepted_answers'=>[],'working'=>[$working],'marks'=>null,'marking_method'=>'exact_symbolic','answer_form'=>$form,'unit'=>null,'rubric'=>[]]]; }
}
