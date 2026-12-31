<?php

namespace Tests\Unit;

use App\Services\AutomaticAlgebraAnswer;
use App\Services\ExactMathAnswerService;
use App\Services\RemainingWorksheetAnswerRules;
use PHPUnit\Framework\TestCase;

class RemainingWorksheetAnswerRulesTest extends TestCase
{
    public function test_both_angles_are_required_and_order_is_flexible(): void
    {
        $maths = new ExactMathAnswerService();
        $rules = new RemainingWorksheetAnswerRules($maths);
        $content = ['instructions'=>'Find the unknown marked angle.', 'text'=>'The length marked 17 is 17 mm. Find both possible values of b, to one decimal place.'];
        $key = $rules->suggestDiagram('82d3df7220c5d8fffae848a4fce2733332df6a4848b9c6d720b3708fa0abd869',$content)['answer'];
        self::assertSame('b=73.0° or b=107.0°',$key['final_answer']);
        self::assertTrue($maths->compareFinalAnswer('107° or 73°',$key));
        self::assertFalse($maths->compareFinalAnswer('73°',$key));
        self::assertFalse($maths->compareFinalAnswer('73° or 97°',$key));
        self::assertNull($rules->suggestDiagram(str_repeat('0',64),$content));
    }

    public function test_complete_mixed_answers_are_required(): void
    {
        $rules = new RemainingWorksheetAnswerRules(new ExactMathAnswerService());
        $table='(i) 4 5 7 9 13; 5 6 8 10 14; 7 8 10 12 16; 9 10 12 14 18; 13 14 16 18 22. (ii)(a) 6/25; (b) 1/5';
        self::assertTrue($rules->compare($table,$table,'spinner_table'));
        self::assertFalse($rules->compare(str_replace('4 5 7','4 5 8',$table),$table,'spinner_table'));
        self::assertFalse($rules->compare(str_replace('6/25','7/25',$table),$table,'spinner_table'));
        self::assertNull($rules->compare('(ii)(a) 6/25; (b) 1/5',$table,'spinner_table'));
        $cosine='(a) a=3, b=2, c=-1; (b)(i) 2; (ii) 2π/3';
        self::assertTrue($rules->compare('(a) a=3, b=-2, c=-1; (b)(i) 2; (ii) 2π/3',$cosine,'cosine_readings'));
        self::assertFalse($rules->compare('(a) a=3, b=-2, c=-1; (b)(i) 3; (ii) 2π/3',$cosine,'cosine_readings'));
        $cubic='(a) f(x)=-(x+2)(x+1)(x-5)/2; (b) -2≤x≤-1 or x≥5';
        self::assertTrue($rules->compare('(a) -(x+1)(x-5)(x+2)/2; (b) x≥5 or -1≥x≥-2',$cubic,'cubic_readings'));
        self::assertFalse($rules->compare('(a) -(x+1)(x-5)(x+2)/2; (b) x≥6 or -1≥x≥-2',$cubic,'cubic_readings'));
        $gp='(a) 4; (b) 1/16; (c) |r|=4>1';
        self::assertTrue($rules->compare('(a) r=4; (b) a=1/16; (c) |r|>1',$gp,'gp_divergence'));
        self::assertNull($rules->compare('(a) 4; (b) 1/16; (c) r<1',$gp,'gp_divergence'));
        self::assertFalse($rules->compare('(a) 4; (b) 1/8; (c) |r|>1',$gp,'gp_divergence'));
        self::assertContains('spinner_table',AutomaticAlgebraAnswer::FORMS);
    }
}
