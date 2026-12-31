<?php

namespace Tests\Unit;

use App\Services\CashAccountAnswerRules;
use App\Services\FinancialStatementAnswerRules;
use App\Services\ReviewedShortAnswerRules;
use App\Services\ThreeColumnCashBookRules;
use App\Services\TrialBalanceAnswerRules;
use App\Services\VerifiedProofAnswerRules;
use PHPUnit\Framework\TestCase;

class VerifiedRemainingAccountsTest extends TestCase
{
    public function test_trial_balance_checks_every_account_and_side(): void
    {
        $rules=new TrialBalanceAnswerRules();
        $content=['instructions'=>'','text'=>'Answer the attached question.'];
        $key=$rules->suggest('1978db3fa917f8cd303c0285c29858bfe464d58bf63a1916234ff7ff705ed054',$content)['answer']['final_answer'];
        self::assertTrue($rules->compare($key,$key));
        self::assertFalse($rules->compare(str_replace('petty cash 300','petty cash 400',$key),$key));
        self::assertFalse($rules->compare(str_replace('Total each $61,860','Total each $61,850',$key),$key));
        self::assertFalse($rules->compare(str_replace('petty cash 300; ','',$key),$key));
    }

    public function test_financial_statements_are_calculated_and_source_bound(): void
    {
        $rules=new FinancialStatementAnswerRules();
        $content=['instructions'=>'','text'=>'Answer the attached question.'];
        $hash='3bb7e1924b5c30f037b5f7b48bf5c6047b4af5a5007f50c31794f9c50e610702';
        self::assertNull($rules->suggest($hash,$content));
        $content['text']='Answer the attached question. For this exercise, prepare the income statement before depreciation because depreciation figures and rates are not supplied.';
        $key=$rules->suggest($hash,$content)['answer']['final_answer'];
        self::assertStringContainsString('Profit before depreciation $39,550',$key);
        self::assertTrue($rules->compare($key,$key,'income_statement'));
        self::assertFalse($rules->compare(str_replace('39,550','39,500',$key),$key,'income_statement'));
        self::assertFalse($rules->compare(str_replace('Profit before depreciation','Profit for year',$key),$key,'income_statement'));
        $content['text']='Answer the attached question.';
        $position=$rules->suggest('932da155c675a39e8a11f2df73fc4b4f1a03ab0051c13512cb1552c871e1fc61',$content)['answer']['final_answer'];
        self::assertTrue($rules->compare($position,$position,'financial_position'));
        self::assertFalse($rules->compare(str_replace('overdraft 6,750','overdraft 6,500',$position),$position,'financial_position'));
    }

    public function test_cash_books_check_dates_and_columns(): void
    {
        $content=['instructions'=>'','text'=>'Answer the attached question.'];
        $cash=new CashAccountAnswerRules();
        $key=$cash->suggest('3d5ee0d9308f64249882f5ae3e921f318f50310f56195c7ac84fde6a8e063f06',$content)['answer']['final_answer'];
        self::assertTrue($cash->compare($key,$key));
        self::assertFalse($cash->compare(str_replace('May 17 wages','May 18 wages',$key),$key));
        $book=new ThreeColumnCashBookRules();
        $key=$book->suggest('beb5a80848f13666413acc29b1ef5360bcb14af0b9bb43f5ba1d936ed51abd3a',$content)['answer']['final_answer'];
        self::assertTrue($book->compare($key,$key));
        self::assertFalse($book->compare(str_replace('contra bank $453','contra cash $453',$key),$key));
        self::assertFalse($book->compare(str_replace('Lucia bank $819','Lucia bank $820',$key),$key));
        self::assertNull($book->compare(str_replace('discount received total $21','discount received total $20',$key),$key));
    }

    public function test_short_answers_and_proofs_defer_unrecognised_reasoning(): void
    {
        $short=new ReviewedShortAnswerRules();
        $key=$short->suggest(['instructions'=>'','text'=>'What are "purchases" in accounting?'])['answer']['final_answer'];
        self::assertTrue($short->compare('Goods bought for resale.',$key));
        self::assertNull($short->compare('Goods not bought for resale.',$key));
        self::assertNull($short->compare('Goods bought for long-term use.',$key));
        $proof=new VerifiedProofAnswerRules();
        $key=$proof->suggest('36a928d1517a41a936b89f4e31145299dbfa9a8e205f69315cc088143121b526',['instructions'=>'Prove the identity.','text'=>'Answer the attached question.'])['answer']['final_answer'];
        self::assertTrue($proof->compare('2cos² x − 1 = 2(1 − sin² x) − 1 = 1 − 2sin² x',$key));
        self::assertNull($proof->compare('1 − 2sin² x = 2cos² x − 1',$key));
        self::assertNull($proof->compare('Identity proved.',$key));
    }
}
