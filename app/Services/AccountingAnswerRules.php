<?php

namespace App\Services;

/** Exact bookkeeping rules for simple, complete source transactions. */
class AccountingAnswerRules
{
    public function suggest(array $content): ?array
    {
        if (!empty($content['diagrams']) || !empty($content['math'])) return null;
        $instruction = $content['instructions'] ?? '';
        $ledger = match ($instruction) {
            'Write the accounts to be debited and credited for this transaction.' => null,
            'Record this transaction in the cash account.' => 'Cash',
            'Record this transaction in the bank account.' => 'Bank',
            default => false,
        };
        if ($ledger === false) return null;
        $text = trim(preg_replace('/^[A-Z][a-z]{2} \d{4} \d{2}\s+/', '', $content['text'] ?? ''));
        $amount = '\$\s*([\d,]{1,12})';
        $rules = [
            ['^Started business with cash at bank '.$amount.'\.?$', 'Bank', 'Capital'],
            ['^Started business with cash '.$amount.'\.?$', 'Cash', 'Capital'],
            ['^Sold goods paid into bank '.$amount.'\.?$', 'Bank', 'Sales'],
            ['^Purchased goods (?:and paid by cash|for cash) '.$amount.'\.?$', 'Purchases', 'Cash'],
            ['^Purchased goods and paid by cheque '.$amount.'\.?$', 'Purchases', 'Bank'],
            ['^Purchased equipment by cheque '.$amount.'\.?$', 'Equipment', 'Bank'],
            ['^Purchased furniture by cheque '.$amount.'\.?$', 'Furniture', 'Bank'],
            ['^Paid rent by cheque '.$amount.'\.?$', 'Rent', 'Bank'],
            ['^Bought goods '.$amount.' and paid by cheque\.?$', 'Purchases', 'Bank'],
            ['^Received rent in cash '.$amount.'\.?$', 'Cash', 'Rent received'],
            ['^Purchased goods on credit '.$amount.' from AP Ltd\.?$', 'Purchases', 'AP Ltd'],
            ['^Sold goods on credit to Rahim '.$amount.'\.?$', 'Rahim', 'Sales'],
            ['^Purchased Van on credit from KB Ltd '.$amount.'\.?$', 'Motor Vehicles', 'KB Ltd'],
        ];
        foreach ($rules as [$pattern, $debit, $credit]) {
            if (!preg_match('/'.$pattern.'/iD', $text, $match)) continue;
            $value = $this->amount($match[1]);
            if ($value === null) return null;
            $money = '$'.number_format($value, 0, '.', ',');
            if ($ledger === null) {
                $final = 'Debit '.$debit.' '.$money.'; credit '.$credit.' '.$money.'.';
                $form = 'double_entry';
            } elseif ($ledger === $debit || $ledger === $credit) {
                $side = $ledger === $debit ? 'Debit' : 'Credit';
                $counterpart = $ledger === $debit ? $credit : $debit;
                $final = $side.' '.$ledger.' '.$money.' ('.$counterpart.').';
                $form = 'ledger_entry';
            } else return null;
            return ['supported' => true, 'generator' => 'local-bookkeeping-v1', 'answer' => [
                'final_answer' => $final, 'accepted_answers' => [$final], 'working' => ['Debit '.$debit.' and credit '.$credit.' with equal amounts of '.$money.'.'],
                'marks' => null, 'marking_method' => 'exact_symbolic', 'answer_form' => $form, 'unit' => null, 'rubric' => [],
            ]];
        }
        return null;
    }

    public function compare(string $response, string $expected, string $form): ?bool
    {
        $target = $this->canonical($expected, $form);
        $actual = $this->canonical($response, $form);
        if (!$target || !$actual) return null;
        if ($form === 'double_entry') {
            foreach ($actual as $side => &$entry) {
                if ($entry[1] === null) $entry[1] = $target[$side][1];
            }
            unset($entry);
        }
        return $actual === $target;
    }

    private function canonical(string $text, string $form): ?array
    {
        $text = str_replace('\\$', '$', trim($text));
        $text = preg_replace('/\\\\text\{([^{}]+)\}/', '$1', $text);
        $text = rtrim($text, '. ');
        $side = '(debit|credit|dr\.?|cr\.?)';
        if ($form === 'ledger_entry') {
            if (!preg_match('/^'.$side.'\s+(.+?)\s+\$\s*([\d,]+)(?:\s*\(([^()]+)\)|,\s*with (.+?) as the counterpart)$/iD', $text, $match)) return null;
            $money = $this->amount($match[3]);
            if ($money === null) return null;
            return [$this->side($match[1]), $this->account($match[2]), $money, $this->account($match[4] !== '' ? $match[4] : $match[5])];
        }
        $parts = preg_split('/\s*;\s*|\s+(?=(?:debit|credit|dr\.?|cr\.?)\s)/i', $text);
        if (count($parts) !== 2) return null;
        $entries = [];
        foreach ($parts as $part) {
            if (!preg_match('/^'.$side.'\s+([a-zA-Z][a-zA-Z .]*?)(?:\s*\(([a-zA-Z ]+)\))?(?:\s+\$\s*([\d,]+))?$/iD', trim($part), $match, PREG_UNMATCHED_AS_NULL)) return null;
            $direction = $this->side($match[1]);
            if (isset($entries[$direction])) return null;
            $account = $this->account($match[2]);
            if ($match[3] !== null) {
                $allowed = ['rahim' => ['accounts receivable', 'debtor'], 'kb ltd' => ['payable', 'creditor', 'accounts payable'], 'motor vehicles' => ['van', 'asset']];
                if (!in_array(strtolower(trim($match[3])), $allowed[$account] ?? [], true)) return null;
            }
            $money = $match[4] !== null ? $this->amount($match[4]) : null;
            if ($match[4] !== null && $money === null) return null;
            $entries[$direction] = [$account, $money];
        }
        ksort($entries);
        return $entries;
    }

    private function side(string $text): string
    {
        return str_starts_with(strtolower($text), 'd') ? 'debit' : 'credit';
    }

    private function account(string $text): string
    {
        $account = preg_replace('/^the\s+|\s+account$/', '', strtolower(trim(preg_replace('/\s+/u', ' ', $text))));
        return in_array($account, ['van', 'motor vehicle', 'motor vehicles'], true) ? 'motor vehicles' : $account;
    }

    private function amount(string $text): ?int
    {
        if (!preg_match('/^(?:\d{1,9}|\d{1,3}(?:,\d{3}){1,2})$/D', $text)) return null;
        $amount = (int) str_replace(',', '', $text);
        return $amount > 0 ? $amount : null;
    }
}
