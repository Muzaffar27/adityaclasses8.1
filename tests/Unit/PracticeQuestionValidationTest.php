<?php

namespace Tests\Unit;

use App\Services\{ExactMathAnswerService, GenerationReport, PracticeQuestionValidation};
use PHPUnit\Framework\TestCase;

class PracticeQuestionValidationTest extends TestCase
{
    public function test_numeric_answers_and_working_are_checked_independently(): void
    {
        $maths = new ExactMathAnswerService();
        $validator = new PracticeQuestionValidation($maths, new GenerationReport($maths));
        $snapshot = ['content' => ['text' => 'Calculate 3 − (−2).'], 'rule' => 'independent_signed_numbers',
            'working' => ['3 − (−2) = 5.'], 'answer' => '5'];
        self::assertSame('verified', $validator->inspect($snapshot)['status']);
        self::assertSame('invalid', $validator->inspect(array_replace($snapshot, ['answer' => '1']))['status']);
        self::assertSame('invalid', $validator->inspect(array_replace($snapshot, ['working' => ['3 − (−2) = 1.']]))['status']);
        self::assertSame('review_required', $validator->inspect(array_replace($snapshot, [
            'content' => ['text' => 'Calculate 3 − (−2), then double the result.'],
        ]))['status']);
    }

    public function test_option_consistency_and_reviewed_science_fact_are_checked(): void
    {
        $maths = new ExactMathAnswerService();
        $validator = new PracticeQuestionValidation($maths, new GenerationReport($maths));
        $prompt = 'Which state has a fixed shape and volume? Enter the correct option number. ';
        $snapshot = ['content' => ['text' => $prompt.'1) Solid | 2) Liquid | 3) Gas | 4) Vapour'],
            'rule' => 'independent_chemistry_states', 'working' => ['Solid.'], 'answer' => '1'];
        self::assertSame('option_consistent', $validator->inspect($snapshot)['status']);
        self::assertSame('invalid', $validator->inspect(array_replace($snapshot, ['answer' => '2', 'working' => ['Liquid.']]))['status']);
        self::assertSame('invalid', $validator->inspect(array_replace($snapshot, [
            'content' => ['text' => $prompt.'1) Solid | 2) Solid | 3) Gas | 4) Vapour'],
        ]))['status']);
    }

    public function test_plain_text_numeric_source_uses_the_existing_exact_solver(): void
    {
        $maths = new ExactMathAnswerService();
        $result = $maths->suggest(['instructions' => 'Simplify the following:', 'text' => '-1 – (-14) =']);
        self::assertTrue($result['supported']);
        self::assertSame('13', $result['answer']['final_answer']);
        self::assertFalse($maths->suggest(['instructions' => 'Calculate', 'text' => '2 / 0'])['supported']);
        self::assertFalse($maths->suggest(['instructions' => 'Calculate', 'text' => '2 + system()'])['supported']);
    }
}
