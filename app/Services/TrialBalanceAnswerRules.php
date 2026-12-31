<?php

namespace App\Services;

/** Full trial balance rows, including classification and equal column totals. */
class TrialBalanceAnswerRules
{
    public function suggest(string $hash, array $content): ?array
    {
        if (($content['instructions'] ?? '') !== '' || ($content['text'] ?? '') !== 'Answer the attached question.') return null;
        // Amounts transcribed from the original worksheets, with opening inventory only.
        $rows = match ($hash) {
            '1978db3fa917f8cd303c0285c29858bfe464d58bf63a1916234ff7ff705ed054' => [
                ['fixtures/equipment'=>10000, 'inventory'=>4000, 'receivables'=>8700, 'petty cash'=>300, 'purchases'=>17300, 'rent/rates'=>8000, 'office expenses'=>11200, 'general expenses'=>2360],
                ['depreciation provision'=>2500, 'doubtful debts provision'=>840, 'overdraft'=>5200, 'payables'=>12620, 'capital'=>25000, 'sales'=>15700],
            ],
            'c639ea4d147a455bb467c72790413fe3c116f66f477325054fedbcf0ba8cf29c' => [
                ['purchases'=>67600, 'wages/salaries'=>23700, 'rent/rates'=>7350, 'insurance'=>1480, 'carriage on purchases'=>1260, 'sundry expenses'=>10760, 'receivables'=>11250, 'opening inventory'=>9650, 'fixtures/equipment'=>10000, 'drawings'=>18220],
                ['sales'=>121300, 'discount received'=>460, 'rent received'=>1750, 'payables'=>7200, 'overdraft'=>1560, 'capital'=>29000],
            ],
            '964a5e46dd571f68a3cb136449d9a52f80b9b49052463197b8ffaaf8093e7569' => [
                ['purchases'=>83500, 'wages/salaries'=>66400, 'rent/rates'=>9900, 'general expenses'=>21100, 'receivables'=>16300, 'fixtures/fittings'=>12200, 'opening inventory'=>13350, 'bank'=>970, 'drawings'=>13100],
                ['sales'=>196300, 'discount received'=>1400, 'payables'=>6800, 'depreciation provision'=>7320, 'capital'=>25000],
            ],
            '42ee8595de4037ded425edd2909deefb141aafd280cc8bdf214b8d3bf8eb7edc' => [
                ['land/buildings'=>170000, 'motor vehicles'=>30000, 'fixtures/fittings'=>7000, 'purchases'=>135000, 'returns inwards'=>4300, 'carriage'=>9000, 'wages'=>90000, 'motor expenses'=>11250, 'insurance'=>2700, 'bank interest'=>2400, 'drawings'=>25000, 'opening inventory'=>30000, 'electricity/water'=>6050, 'marketing'=>17300, 'general expenses'=>14000, 'bank'=>27450, 'receivables'=>35000],
                ['depreciation provision land/buildings'=>18600, 'depreciation provision motor vehicles'=>10000, 'depreciation provision fixtures/fittings'=>1400, 'disposal'=>8500, 'revenue'=>326000, 'rent income'=>14500, 'loan'=>40000, 'capital'=>160000, 'payables'=>36550, 'doubtful debts provision'=>900],
            ],
            '3a80900c6e56923d8591149525735a89980b2bb381d7d71c46255b781195604a' => [
                ['purchases'=>9800, 'opening inventory'=>870, 'rent payable'=>800, 'general expenses'=>230, 'non-current assets'=>18750, 'motor expenses'=>650, 'receivables'=>2990],
                ['revenue'=>19600, 'rent receivable'=>400, 'depreciation provision'=>3970, 'overdraft'=>30, 'payables'=>1090, 'capital'=>9000],
            ],
            default => null,
        };
        if (!$rows || array_sum($rows[0]) !== array_sum($rows[1])) return null;
        $format = fn (array $entries) => implode('; ', array_map(fn ($label, $value) => $label.' '.number_format($value), array_keys($entries), $entries));
        $answer = 'Debit — '.$format($rows[0]).'. Credit — '.$format($rows[1]).'. Total each $'.number_format(array_sum($rows[0])).'.';
        return ['supported'=>true, 'generator'=>VerifiedDiagramAnswerRules::VERSION, 'answer'=>[
            'final_answer'=>$answer, 'accepted_answers'=>[], 'working'=>['Classify assets, purchases, expenses and drawings as debits; liabilities, capital, income and depreciation/doubtful-debt provisions as credits. Both column totals must equal $'.number_format(array_sum($rows[0])).'.'], 'marks'=>null, 'marking_method'=>'exact_symbolic', 'answer_form'=>'trial_balance', 'unit'=>null, 'rubric'=>[],
        ]];
    }

    public function compare(string $response, string $expected): ?bool
    {
        $target = $this->parse($expected);
        $actual = $this->parse($response);
        if (!$target || !$actual) return null;
        return $actual === $target;
    }

    private function parse(string $text): ?array
    {
        $text = preg_replace('/\\\\(?:text|mathrm)\{([^{}]+)\}/u','$1',trim($text));
        $text = strtr($text, ['—'=>'-', '–'=>'-', '−'=>'-', '\\$'=>'$', '\\quad'=>' ', '\\qquad'=>' ']);
        $text = preg_replace('/^(?:corrected )?trial balance(?:\s*\([^()]+\))?\s*:\s*/i','',$text);
        if (!preg_match('/^(?:debit|dr)\s*[-:]?\s*(.+?)\s*[.;\n]+\s*(?:credit|cr)\s*[-:]?\s*(.+?)\s*[.;\n]+\s*total(?:\s+on)?\s+each(?:\s+side)?\s*[:=]?\s*\$?\s*([\d,]+)\.?$/isD',$text,$parts)) return null;
        // Older reviewed key groups the three depreciation figures by asset order.
        $parts[2] = preg_replace('/depreciation provisions\s+([\d,]+),\s+([\d,]+)\s+and\s+([\d,]+)/i','depreciation provision land/buildings $1; depreciation provision motor vehicles $2; depreciation provision fixtures/fittings $3',$parts[2]);
        $debit = $this->entries($parts[1]); $credit = $this->entries($parts[2]);
        $total = $this->amount($parts[3]);
        if ($debit===null || $credit===null || $total===null) return null;
        return ['debit'=>$debit,'credit'=>$credit,'total'=>$total];
    }

    private function entries(string $section): ?array
    {
        $rows = preg_split('/\s*;\s*|\r?\n+/', trim($section));
        $entries = [];
        foreach ($rows as $row) {
            if (!preg_match('/^(.+?)\s*(?:[=:]\s*|\s+)\$?\s*([\d,]+)$/D',trim($row),$match)) return null;
            $label = $this->label($match[1]);
            $amount = $this->amount($match[2]);
            if ($label === '' || $amount === null || array_key_exists($label,$entries)) return null;
            $entries[$label]=$amount;
        }
        ksort($entries);
        return $entries;
    }

    private function label(string $label): string
    {
        $label = strtolower(trim(preg_replace('/\s+/u',' ',$label)));
        $label = preg_replace('/\s*\((?:at cost|expense|income)\)$/i','',$label);
        $label = preg_replace('/\s+at cost$/','',$label);
        return match ($label) {
            'fixtures and equipment','fixtures & equipment' => 'fixtures/equipment',
            'fixtures and fittings','fixtures & fittings' => 'fixtures/fittings',
            'land and buildings','land & buildings' => 'land/buildings',
            'trade receivable','trade receivables','accounts receivable','debtors' => 'receivables',
            'trade payable','trade payables','accounts payable','creditors' => 'payables',
            'bank overdraft' => 'overdraft',
            'cash at bank','bank balance' => 'bank',
            'revenue' => 'sales',
            'rent and rates','rent and rates paid' => 'rent/rates',
            'wages','wages and salaries','wages and salaries paid' => 'wages/salaries',
            'motor vehicle expenses' => 'motor expenses',
            'electricity and water' => 'electricity/water',
            'marketing expenses' => 'marketing',
            'sales returns' => 'returns inwards',
            'carriage inwards' => 'carriage on purchases',
            'discounts received' => 'discount received',
            'rent income' => 'rent receivable',
            'bank loan','6% bank loan' => 'loan',
            'bank interest paid' => 'bank interest',
            'disposal account' => 'disposal',
            'provision for depreciation','accumulated depreciation' => 'depreciation provision',
            'provision for doubtful debts','allowance for doubtful debts' => 'doubtful debts provision',
            default=>$label,
        };
    }

    private function amount(string $value): ?int
    {
        return preg_match('/^(?:\d{1,9}|\d{1,3}(?:,\d{3}){1,2})$/D',$value) ? (int)str_replace(',','',$value) : null;
    }
}
