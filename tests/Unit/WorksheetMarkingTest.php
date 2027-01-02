<?php

namespace Tests\Unit;

use App\Services\ExactMathAnswerService;
use PHPUnit\Framework\TestCase;

final class WorksheetMarkingTest extends TestCase
{
    public function test_circle_needs_both_coordinates_and_positive_exact_radius(): void
    {
        $maths = new ExactMathAnswerService();
        $key = ['marking_method'=>'exact_symbolic', 'answer_form'=>'circle_measurements', 'final_answer'=>'Centre (-4,0), radius 3 sqrt(2)'];
        foreach (['C=(-4,0); r=\sqrt{18}', '(-4,0) radius 3 sqrt(2)', 'r=√18, C=(-4,0)', 'Radius 3√2 and centre (-4,0)'] as $right) {
            self::assertTrue($maths->compareFinalAnswer($right, $key));
        }
        foreach (['(-4,0)', 'r=3', '(4,0) r=sqrt(18)', '(-4,0) r=-sqrt(18)', '(-4,0) r=18'] as $wrong) self::assertNotTrue($maths->compareFinalAnswer($wrong, $key));
    }

    public function test_calculus_needs_the_inner_derivative_and_constant(): void
    {
        $maths = new ExactMathAnswerService();
        foreach ([
            ['chain_cosine', '6 cos(4+6x)', '6 cos(6x+4)', 'cos(6x+4)', '6 cos(6x-4)'],
            ['chain_cosine', 'pi cos(pi x)', '\pi \cos(\pi x)', 'cos(pi x)', '2 cos(pi x)'],
            ['primitive_with_constant', 'x^4/2+C', 'x^4/2 + K', 'x^4/2', 'x^3/2+C'],
            ['primitive_with_constant', '8x^5/5-x^4+C', '8x^5/5-x^4+C', '8x^5/5+C', '8x^5/5+x^4+C'],
        ] as [$form, $target, $right, $partial, $wrong]) {
            $key = ['marking_method'=>'exact_symbolic', 'answer_form'=>$form, 'final_answer'=>$target];
            self::assertTrue($maths->compareFinalAnswer($right, $key));
            self::assertNotTrue($maths->compareFinalAnswer($partial, $key));
            self::assertNotTrue($maths->compareFinalAnswer($wrong, $key));
        }
    }

    public function test_exponential_notation_and_missing_logarithm_solution(): void
    {
        $maths = new ExactMathAnswerService();
        $key = ['marking_method' => 'exact_symbolic', 'answer_form' => 'logarithmic_values'];
        foreach ([['e^(lg 3)', 'exp(lg 3)', 'exp(lg 2)'], ['e^(3/ln 2)/4', 'exp(3/ln 2)/4', 'exp(3/ln 2)'],
            ['e^2 or e^(-2)', 'exp(-2) or exp(2)', 'exp(2)']] as [$expected, $right, $wrong]) {
            $key['final_answer'] = $expected;
            self::assertTrue($maths->compareFinalAnswer($right, $key));
            self::assertFalse($maths->compareFinalAnswer($wrong, $key));
            self::assertNull($maths->compareFinalAnswer('exp(2)/0', $key));
        }
    }
}
