<?php

namespace App\Services;

/** One-column accounts: dates, counterpart accounts, amounts and carried balances. */
class CashAccountAnswerRules
{
    public function suggest(string $hash,array $content): ?array
    {
        if (($content['instructions']??'')!=='' || ($content['text']??'')!=='Answer the attached question.') return null;
        $ledger=match($hash){
            '3d5ee0d9308f64249882f5ae3e921f318f50310f56195c7ac84fde6a8e063f06'=>['May','June',31,[[1,'capital',9800],[3,'sales',2200],[15,'sales',1250]],[[2,'purchases',4750],[6,'carriage inwards',2400],[8,'sundry expenses',500],[17,'wages',4600],[17,'drawings',1600],[24,'purchases',2000],[25,'donation',1500],[27,'equipment',1900],[30,'rent',2000]]],
            'f338e9125fb7f73f1ce824e434fdb30e090f39a0b3cb8abf1a0d22a4319b18f6'=>['Mar','Apr',31,[[1,'capital',10000],[4,'sales',6200],[10,'sales',1080],[30,'interest',350]],[[2,'purchases',5000],[6,'electricity',2400],[7,'rent',400],[16,'wages',3600],[17,'drawings',1600],[20,'purchases',2000],[24,'transport',450],[28,'equipment',1900]]],
            '12c5c3fc13ec45a43c6b4ac82fb01c485c337835b2a3bb100abb22b0b09d3175'=>['Jan','Feb',31,[[1,'capital',15000],[4,'sales',3500],[10,'sales',1080],[27,'sales',3120]],[[2,'purchases',2000],[5,'electricity',2800],[7,'rent',400],[16,'wages',2500],[17,'drawings',1600],[21,'purchases',2300],[24,'wages',2000],[25,'equipment',1900]]],
            '6a8ec62aada88e93f3410e9a1b8be4c11fdbab299c2da09cb21135b9dd1ac64e'=>['Jan','Feb',31,[[2,'capital',12500],[6,'sales',3500],[11,'rent received',300],[12,'commission',980],[27,'sales',2740]],[[3,'purchases',3000],[7,'rent',2800],[16,'drawings',850],[20,'purchases',4200],[21,'travelling expenses',700],[24,'wages',2000],[25,'motor vehicle',3800]]],
            default=>null,
        };
        if (!$ledger) return null;
        [$month,$next,$end,$debits,$credits]=$ledger;
        $debitTotal=array_sum(array_column($debits,2)); $creditTotal=array_sum(array_column($credits,2));
        $balance=$debitTotal-$creditTotal;
        if ($balance>0) $credits[]=[$end,'balance c/d',$balance];
        elseif ($balance<0) $debits[]=[$end,'balance c/d',-$balance];
        $total=max($debitTotal,$creditTotal);
        $format=fn($rows)=>implode('; ',array_map(fn($row)=>$month.' '.$row[0].' '.$row[1].' '.number_format($row[2]),$rows));
        $answer='Debit — '.$format($debits).'. Credit — '.$format($credits).'. Total each $'.number_format($total).'. '.$next.' 1 balance b/d $'.number_format(abs($balance)).' '.($balance<0?'credit':'debit').'.';
        return ['supported'=>true,'generator'=>VerifiedDiagramAnswerRules::VERSION,'answer'=>['final_answer'=>$answer,'accepted_answers'=>[],'working'=>['Record all receipts on the debit side and payments on the credit side. The difference is the carried balance, brought down on the opposite side.'],'marks'=>null,'marking_method'=>'exact_symbolic','answer_form'=>'cash_account','unit'=>null,'rubric'=>[]]];
    }

    public function compare(string $response,string $expected): ?bool
    {
        $target=$this->parse($expected);$actual=$this->parse($response);
        return $target===null||$actual===null?null:$target===$actual;
    }

    private function parse(string $text): ?array
    {
        $text=preg_replace('/\\\\(?:text|mathrm)\{([^{}]+)\}/u','$1',$text);
        $text=trim(preg_replace('/\s+/u',' ',strtr($text,['—'=>'-','–'=>'-','\\$'=>'','$'=>'','\\quad'=>' '])));
        $text=preg_replace('/^(?:bank|cash) account,\s+[a-z]+\s+\d{4}:\s*/i','',$text);
        if (!preg_match('/^(?:debit|dr)\s*[-:]\s*(.+?)\.\s*(?:credit|cr)\s*[-:]\s*(.+?)\.\s*total each\s+([\d,]+)\.\s*([a-z]+)\s+(\d{1,2})\s+balance b\/d\s+([\d,]+)\s+(debit|credit)(?:\s*\(overdraft\))?\.?$/isD',$text,$m)) return null;
        $debit=$this->entries($m[1]);$credit=$this->entries($m[2]);$total=$this->amount($m[3]);$balance=$this->amount($m[6]);$month=$this->month($m[4]);
        if ($debit===null||$credit===null||$total===null||$balance===null||$month===null) return null;
        return [$debit,$credit,$total,$month,(int)$m[5],$balance,strtolower($m[7])];
    }

    private function entries(string $section): ?array
    {
        $rows=[];
        foreach (preg_split('/\s*;\s*/',$section) as $entry) {
            if (!preg_match('/^([a-z]+)\s+(\d{1,2})\s+(.+)$/iD',trim($entry),$m)) return null;
            $month=$this->month($m[1]);$day=(int)$m[2];
            if (!$month||$day<1||$day>31) return null;
            foreach (preg_split('/(?<=\d)\s+and\s+/i',$m[3]) as $part) {
                if (!preg_match('/^(.+?)\s+([\d,]+)$/D',trim($part),$item)) return null;
                $label=$this->label(strtolower(trim($item[1])));$amount=$this->amount($item[2]);
                if ($amount===null) return null;
                $key=$month.' '.$day.' '.$label;
                if (isset($rows[$key])) return null;
                $rows[$key]=$amount;
            }
        }
        ksort($rows);return $rows;
    }

    private function month(string $name): ?string
    {
        $name=strtolower($name);$months=['jan'=>'january','feb'=>'february','mar'=>'march','apr'=>'april','may'=>'may','jun'=>'june','jul'=>'july','aug'=>'august','sep'=>'september','oct'=>'october','nov'=>'november','dec'=>'december'];
        return $months[$name]??(in_array($name,$months,true)?$name:null);
    }

    private function label(string $label): string
    {
        return match($label){'rent receivable'=>'rent received','commission received','commission receivable'=>'commission','interest received'=>'interest','motor vehicles'=>'motor vehicle','travel expenses'=>'travelling expenses','balance carried down'=>'balance c/d','donation to charity','charity donation'=>'donation',default=>$label};
    }

    private function amount(string $text): ?int { return preg_match('/^(?:\d{1,9}|\d{1,3}(?:,\d{3}){1,2})$/D',$text)?(int)str_replace(',','',$text):null; }
}
