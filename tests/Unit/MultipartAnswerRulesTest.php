<?php

namespace Tests\Unit;

use App\Services\ExactMathAnswerService;
use App\Services\MultipartAnswerRules;
use PHPUnit\Framework\TestCase;

class MultipartAnswerRulesTest extends TestCase
{
    public function test_complete_multipart_answers_are_compared(): void
    {
        $rules = new MultipartAnswerRules(new ExactMathAnswerService());
        foreach ([
            ['labelled_results', '(a) 8 wins; (b) 20 losses; (c) 9 draws', '(a) 8; (b) 20; (c) 9', '(a) 8; (b) 21; (c) 9'],
            ['labelled_results', '(a) 5/18 (lowest terms); (b) 9:7', '(a) 5/18; (b) 9:7', '(a) 10/36; (b) 9:7'],
            ['labelled_results', '(a) x=1; (b) y=3; (c) x=-8/3', '(a) 1; (b) 3; (c) -8/3', '(a) 1; (b) 4; (c) -8/3'],
            ['named_results', 'boys=35; girls=25', '25 girls; 35 boys', 'boys=25; girls=35'],
            ['number_set', '-4 and 2', '2, -4', '2, -3'],
            ['log_multiple', '16 ln 2', '16 \\ln 2', '15 ln 2'],
            ['progression_power', 'p^((5-2n)x)', 'p^(x(5-2n))', 'p^((5+2n)x)'],
            ['pi_interval', 'π/18 < θ < 5π/18', '5π/18 > θ > π/18', 'π/18 < θ < 4π/18'],
            ['two_year_depreciation', 'In both years, Buildings=$4800; Plant and equipment=$30000; Motor vehicles=$4500', '2011: Buildings=$4800; Plant and equipment=$30000; Motor vehicles=$4500; 2012: Buildings=$4800; Plant and equipment=$30000; Motor vehicles=$4500', '2011: Buildings=$4800; Plant and equipment=$30000; Motor vehicles=$4500; 2012: Buildings=$4800; Plant and equipment=$30000; Motor vehicles=$4501'],
        ] as [$form, $expected, $correct, $incorrect]) {
            self::assertTrue($rules->compare($correct, $expected, $form), $correct);
            self::assertFalse($rules->compare($incorrect, $expected, $form), $incorrect);
        }
        self::assertNotTrue($rules->compare('(a) 8', '(a) 8; (b) 20', 'labelled_results'));
    }

    public function test_diagram_calculation_requires_the_verified_image(): void
    {
        $rules = new MultipartAnswerRules(new ExactMathAnswerService());
        $content = ['instructions' => '', 'text' => 'Answer the attached question.'];
        self::assertSame('(a) d=-3, a=176; (b) 119 terms', $rules->suggestDiagram('670cf09fadd20a496794834524f9db64d4ea80fd302a08fe2e9345565da21b20', $content)['answer']['final_answer']);
        self::assertNull($rules->suggestDiagram(str_repeat('0', 64), $content));
    }
}
