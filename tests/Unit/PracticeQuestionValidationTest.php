<?php

namespace Tests\Unit;

use App\Services\{ExactMathAnswerService, GenerationReport, IndependentTopicPractice, PracticeQuestionValidation};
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

    public function test_extended_topic_candidates_are_independently_validated(): void
    {
        $maths = new ExactMathAnswerService();
        $validator = new PracticeQuestionValidation($maths, new GenerationReport($maths));
        $practice = new IndependentTopicPractice();
        $lesson = (object) ['id' => 1, 'topic' => 'Test'];
        foreach (['matrix', 'similarity', 'quadratic_formula', 'probability', 'locus', 'statistics', 'vectors',
            'circle_angles', 'transforms', 'solids', 'polygons', 'integration', 'geometric', 'permutation',
            'combination', 'counting', 'complex', 'differential', 'iteration', 'normal_score', 'binomial_mean',
            'waiting_time', 'discrete', 'continuous', 'sampling', 'test_statistic', 'light', 'math_revision',
            'additional_revision', 'reproduction', 'chemistry_language'] as $rule) {
            $stems = [];
            foreach ($practice->rows('test', compact('lesson', 'rule')) as $row) {
                $snapshot = $row['snapshot'];
                $text = $snapshot['content']['text'];
                $stems[explode(' Enter the correct option number.', $text)[0]] = true;
                self::assertContains($validator->inspect($snapshot)['status'], ['verified', 'option_consistent'], $text);
                self::assertSame('invalid', $validator->inspect(array_replace($snapshot, ['answer' => '999999999']))['status'], $text);
            }
            self::assertGreaterThanOrEqual(30, count($stems), $rule);
        }
    }
}
