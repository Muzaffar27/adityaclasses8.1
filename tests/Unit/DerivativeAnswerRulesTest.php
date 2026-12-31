<?php

namespace Tests\Unit;

use App\Services\DerivativeAnswerRules;
use App\Services\ExactMathAnswerService;
use App\Services\AutomaticAlgebraAnswer;
use PHPUnit\Framework\TestCase;

class DerivativeAnswerRulesTest extends TestCase
{
    public function test_equivalent_derivatives_are_compared_exactly(): void
    {
        $rules = new DerivativeAnswerRules();
        foreach ([
            ['15×x^2', '15x^2', '15x'],
            ['12×x^3-18/x^4', '12x^3-\\frac{18}{x^4}', '12x^3+18/x^4'],
            ['6×x^2+1/(2×√(x))', '6x^2+\\frac{1}{2\\sqrt{x}}', '6x^2+2\\sqrt{x}'],
            ['10×x^(3/2)-15×x^4', '10x^{\\frac{3}{2}}-15x^4', '10x^{\\frac{2}{3}}-15x^4'],
            ['48×x^(1/7)/7+8', '\\frac{48}{7}\\sqrt[7]{x}+8', '\\frac{48}{7}\\sqrt[5]{x}+8'],
            ['20×(4×x-2)^4', '5120x^4-10240x^3+7680x^2-2560x+320', '20(4x-2)^3'],
            ['-2/(4×x+8)^(3/2)', '-1/(4(x+2)^(3/2))', '1/(4(x+2)^(3/2))'],
            ['7/(2×√(7×x-3))', '7\\sqrt{7x-3}/(2(7x-3))', '-7/(2\\sqrt{7x-3})'],
            ['2×x/(3×(x^2)^(2/3))', '2/(3x^(1/3))', '-2/(3x^(1/3))'],
            ['4', '\\frac{dy}{dx}=4', '5'],
        ] as [$expected, $correct, $incorrect]) {
            self::assertTrue($rules->compare($correct, $expected), $correct);
            self::assertFalse($rules->compare($incorrect, $expected), $incorrect);
        }
    }

    public function test_source_binding_and_domain_limits(): void
    {
        $maths = new ExactMathAnswerService();
        $content = ['instructions' => 'Differentiate with respect to x.', 'text' => '5×x^3'];
        $key = (new AutomaticAlgebraAnswer($maths))->verifiedKey($content, $maths->suggest($content));
        self::assertSame('derivative_expression', $key['answer_form']);
        self::assertTrue($maths->compareFinalAnswer('15x^2', $key));
        self::assertFalse($maths->compareFinalAnswer('15x', $key));
        self::assertFalse($maths->suggest(array_replace($content, ['text' => '5×x^4']))['supported']);
        $rules = new DerivativeAnswerRules();
        self::assertNull($rules->compare('sqrt(x^2)', 'x'));
        self::assertNull($rules->compare('1/0', '4'));
        self::assertNull($rules->compare('x^99', 'x'));
        self::assertNull($rules->compare('sin(x)', 'x'));
        self::assertNull($rules->compare('sqrt(x+1)', 'x'));
    }
}
