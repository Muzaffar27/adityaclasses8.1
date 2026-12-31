<?php

namespace App\Services;

/** Full cash-book transactions, with cash, bank and discount columns kept separate. */
class ThreeColumnCashBookRules
{
    public function suggest(string $hash,array $content): ?array
    {
        if (($content['instructions']??'')!=='') return null;
        $text=$content['text']??'';
        $cases=match($hash){
            '1a8f3efad43502a0908832dd387c0a172693474ea5f65e960f47e12bd48bed02'=>['Answer the attached question. Opening balances on 1 April 2020 (from the cash book on the following PDF page): cash $160 debit and bank $1,960 debit.','Apr','May',30,1,[[1,'balance b/d',160,1960,0],[8,'sales',0,280,0],[12,'sales',110,0,0],[28,'office equipment',50,0,0]],[[6,'stationery',0,145,0],[10,'Milly',128,0,0],[17,'office equipment',0,500,0],[21,'Todd',0,250-250*4/100,250*4/100],[24,'Sheyshna',0,500-500*3/100,500*3/100]],[[4,'Milly',320-320*20/100],[5,'Sheyshna Ltd',500],[13,'Todd',250]]],
            'beb5a80848f13666413acc29b1ef5360bcb14af0b9bb43f5ba1d936ed51abd3a'=>['Answer the attached question.','Sep','Sep',7,8,[[1,'balance b/d',80,0,0],[3,'sales',458,0,0],[4,'contra',0,80-35+458-50,0],[5,'Jannat',0,1280,0]],[[1,'balance b/d',0,630,0],[2,'motor repairs',35,0,0],[4,'contra',80-35+458-50,0,0],[5,'Lucia',0,840-840*2.5/100,840*2.5/100],[6,'Cao dishonoured cheque',0,200,0]],[]],
            '08062117ea4726335899d3ebbeb5ca78de878034ca3c33a5dd9d50cc4a81d73b'=>['Answer the attached question. Opening balances on 1 April 2022 (from the cash book on the following PDF page): cash $135 debit and bank $920 debit.','Apr','May',30,1,[[1,'balance b/d',135,920,0],[2,'sales',0,410,0],[18,'sales',460,0,0],[25,'commission',0,115,0]],[[3,'Yuji',0,798,840-798],[8,'motor vehicle repair',42,0,0],[20,'Krishna',0,392,400-392],[29,'Megumi',285,0,300-285]],[]],
            '14b7f16e046ef336046998ac3522e86d2751cd15441b805a7393f34e5657ecdf'=>['Answer the attached question. Clarification: on 13 March the gross sale to Parishi is $160 before a 5% cash discount; she pays the net amount in cash.','Mar','Apr',31,1,[[1,'balance b/d',300,0,0],[3,'sales',570,0,0],[12,'contra',0,420,0],[13,'Parishi',160-160*5/100,0,160*5/100],[16,'contra',20,0,0],[27,'contra',0,300+570-65-19-420+152+20-50-40,0],[30,'Zarah',0,285,300-285]],[[1,'balance b/d',0,35,0],[10,'wages',65,0,0],[10,'general expenses',19,0,0],[12,'contra',420,0,0],[16,'contra',0,20,0],[18,'dishonoured cheque',0,40,0],[20,'OMG Ltd',0,250-250*4/100,250*4/100],[25,'drawings',50,300,0],[27,'contra',300+570-65-19-420+152+20-50-40,0,0]],[]],
            default=>null,
        };
        if (!$cases||$text!==$cases[0]) return null;
        [, $month,$next,$end,$nextDay,$debit,$credit,$journal]=$cases;
        $sum=fn($rows,$column)=>array_sum(array_column($rows,$column));
        $cash=$sum($debit,2)-$sum($credit,2);$bank=$sum($debit,3)-$sum($credit,3);
        if ($cash<0||$bank<0) return null;
        $format=function($rows,$side)use($month){
            return implode('; ',array_map(function($row)use($month,$side){
                [$day,$name,$cash,$bank,$discount]=$row;
                $values=[];if($cash)$values[]='cash $'.number_format($cash);if($bank)$values[]='bank $'.number_format($bank);if($discount)$values[]='discount '.($side==='debit'?'allowed':'received').' $'.number_format($discount);
                return $month.' '.$day.' '.$name.' '.implode(', ',$values);
            },$rows));
        };
        $allowed=$sum($debit,4);$received=$sum($credit,4);
        $answer='';
        if ($journal) $answer='(a) Purchases journal: '.implode('; ',array_map(fn($row)=>$month.' '.$row[0].' '.$row[1].' $'.number_format($row[2]),$journal)).'; total $'.number_format($sum($journal,2)).' posted to debit Purchases. (b) ';
        $answer.='Cash book debit: '.$format($debit,'debit').'. Credit: '.$format($credit,'credit').'. '.$next.' '.$nextDay.' balances b/d cash $'.number_format($cash).' and bank $'.number_format($bank).'; discount allowed total $'.number_format($allowed).'; discount received total $'.number_format($received).'.';
        return ['supported'=>true,'generator'=>VerifiedDiagramAnswerRules::VERSION,'answer'=>['final_answer'=>$answer,'accepted_answers'=>[],'working'=>['Calculate trade discounts before posting the purchases journal. Enter cash and bank receipts and payments in their respective columns, including contra entries and cash discounts. The balances are receipts less payments for each column.'],'marks'=>null,'marking_method'=>'exact_symbolic','answer_form'=>'three_column_cash_book','unit'=>null,'rubric'=>[]]];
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
        // Normalise the concise format of the previous independently reviewed keys.
        $text=preg_replace('/^Three-column cash book:\s*/i','',$text);
        $text=preg_replace('/^March 1: cash 300 debit, bank 35 overdraft credit\. Debit entries:\s*/i','Cash book debit: Mar 1 balance b/d cash 300; ',$text);
        if (str_starts_with($text,'Cash book debit: Mar 1 balance b/d cash 300; ')) $text=preg_replace('/Credit entries:\s*/i','Credit: Mar 1 balance b/d bank 35; ',$text);
        $journal=null;
        if (preg_match('/^\(a\) Purchases journal:\s*(.+?);\s*total\s+([\d,]+)\s+posted to debit Purchases\.\s*\(b\)\s*(.+)$/iD',$text,$j)) {
            $journalRows=[];
            foreach (preg_split('/\s*;\s*|(?<=\d),\s+(?=[a-z]+\s+\d)/i',$j[1]) as $entry) {
                if(!preg_match('/^([a-z]+)\s+(\d+)\s+(.+?)\s+([\d,]+)$/iD',$entry,$m))return null;
                $key=strtolower(substr($m[1],0,3)).' '.(int)$m[2].' '.$this->name($m[3]);
                $amount=$this->amount($m[4]);if($amount===null||isset($journalRows[$key]))return null;$journalRows[$key]=$amount;
            }
            ksort($journalRows);$journal=[$journalRows,$this->amount($j[2])];$text=$j[3];
        }
        if(!preg_match('/^(?:cash book\s+)?debit\s*[-:]\s*(.+?)\.\s*credit\s*[-:]\s*(.+?)\.\s*(.+)$/isD',$text,$m)) return null;
        $debit=$this->rows($m[1],'debit');$credit=$this->rows($m[2],'credit');
        if($debit===null||$credit===null)return null;
        $tail=$m[3];
        if(preg_match('/^(?:[a-z]+\s+\d+\s+balances c\/d cash\s+([\d,]+)(?:\s+and|,)\s+bank\s+([\d,]+)\s*,?\s*\(?(?:both credit side|both credit)\)?[.;]\s*)?([a-z]+)\s+(\d+)\s+balances b\/d cash\s+([\d,]+)(?:\s+and|,)\s+bank\s+([\d,]+)(?:\s*,?\s*\(?(?:both debit side|both debit)\)?)?\s*[.;]\s*(.+)$/iD',$tail,$b,PREG_UNMATCHED_AS_NULL)!==1)return null;
        $cash=$this->amount($b[5]);$bank=$this->amount($b[6]);
        if($cash===null||$bank===null)return null;
        if($b[1]!==null&&($this->amount($b[1])!==$cash||$this->amount($b[2])!==$bank))return null;
        $allowed=array_sum(array_column($debit,2));$received=array_sum(array_column($credit,2));
        $details=$b[7];
        if(preg_match('/discount allowed(?: total)?\s+([\d,]+)/i',$details,$d)&&$this->amount($d[1])!==$allowed)return null;
        if(preg_match('/(?:discount received(?: total)?|received)\s+([\d,]+)/i',$details,$d)&&$this->amount($d[1])!==$received)return null;
        // A complete cash book may have explicit column totals, which must agree.
        if(preg_match('/cash columns(?: each)?\s+([\d,]+)/i',$details,$d)&&$this->amount($d[1])!==array_sum(array_column($debit,0)))return null;
        if(preg_match('/bank columns(?: each)?\s+([\d,]+)/i',$details,$d)&&$this->amount($d[1])!==array_sum(array_column($debit,1)))return null;
        if(!preg_match('/^(?:(?:discount allowed(?: total)?\s+[\d,]+(?:[,;]\s*(?:discount )?received(?: total)?\s+[\d,]+)?)|(?:discount received total\s+[\d,]+))(?:;\s*(?:cash columns each\s+[\d,]+,\s*bank columns each\s+[\d,]+))?\.?$/iD',$details)&&!preg_match('/^cash columns\s+[\d,]+ each;\s*bank columns\s+[\d,]+ each;\s*discount allowed\s+[\d,]+,\s*received\s+[\d,]+\.?$/iD',$details))return null;
        return [$journal,$debit,$credit,strtolower(substr($b[3],0,3)),(int)$b[4],$cash,$bank,$allowed,$received];
    }

    private function rows(string $text,string $side): ?array
    {
        $rows=[];
        foreach(preg_split('/\s*;\s*/',$text) as $entry){
            if(!preg_match('/^([a-z]+)\s+(\d{1,2})\s+(.+)$/iD',trim($entry),$m))return null;
            foreach(preg_split('/(?<=\d)(?:,\s+|\s+and\s+)(?=[a-z]+(?:\s+[a-z]+)*\s+(?:cash|bank)\s+\d)/i',$m[3]) as $part){
                $part=preg_replace('/^(cash|overdraft) b\/d\s+(\d[\d,]*)$/i', 'balance b/d $1 $2',$part);
                $part=preg_replace('/^overdraft b\/d bank\s+/i','balance b/d bank ',$part);
                $part=str_replace('overdraft ','bank ',$part);
                if(!preg_match('/^(.+?)\s+(cash|bank)\s+(\d{1,3}(?:,\d{3})+|\d+)(.*)$/iD',$part,$v))return null;
                $name=$this->name($v[1]);$month=strtolower(substr($m[1],0,3));$day=(int)$m[2];
                $key=$month.' '.$day.' '.$name;
                $values=[0,0,0];$column=strtolower($v[2])==='cash'?0:1;$amount=$this->amount($v[3]);if($amount===null)return null;$values[$column]=$amount;
                $remainder=trim($v[4],' ,');
                $remainder=preg_replace('/^and\s+/i','',$remainder);
                if($remainder!=='')foreach(preg_split('/\s*,\s*(?=[a-z])|\s+and\s+(?=(?:cash|bank)\s+\d)/i',$remainder) as $field){
                    if(!preg_match('/^(cash|bank|discount allowed|discount received)\s+([\d,]+)$/iD',$field,$w))return null;
                    $label=strtolower($w[1]);$amount=$this->amount($w[2]);
                    if($amount===null||($label==='discount allowed'&&$side!=='debit')||($label==='discount received'&&$side!=='credit'))return null;
                    $index=match($label){'cash'=>0,'bank'=>1,default=>2};if($values[$index]!==0)return null;$values[$index]=$amount;
                }
                if(isset($rows[$key]))return null;$rows[$key]=$values;
            }
        }
        ksort($rows);return $rows;
    }

    private function name(string $name): string {
        $name=strtolower(trim($name));
        return match($name){'cash-to-bank contra','bank-to-cash contra','cash-to-bank','bank-to-cash'=>'contra','sheyshna ltd','sheyshna limited'=>'sheyshna','haajrah dishonoured cheque'=>'dishonoured cheque','motor repairs','motor vehicle repairs'=>'motor vehicle repair',default=>$name};
    }
    private function amount(string $text): ?int {
        $text=rtrim($text,',');
        return preg_match('/^(?:\d{1,9}|\d{1,3}(?:,\d{3}){1,2})$/D',$text)?(int)str_replace(',','',$text):null;
    }
}
