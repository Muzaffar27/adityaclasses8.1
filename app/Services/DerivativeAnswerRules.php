<?php

namespace App\Services;

/** Source 318 exercises, transcribed from the verified PDF and independently differentiated. */
class DerivativeAnswerRules
{
    private const SOLUTIONS = [
        '5×x^3' => '15×x^2',
        '6×x^4' => '24×x^3',
        '8×x^4-4×x^3' => '32×x^3-12×x^2',
        '3×x^4-7×x^2+6×x^(-2)-4' => '12×x^3-14×x-12/x^3',
        '2×x^3+√(x)' => '6×x^2+1/(2×√(x))',
        '4×x^2×√(x)-3×x^5' => '10×x^(3/2)-15×x^4',
        '3×x^4+6/x^3' => '12×x^3-18/x^4',
        '3×x^5-4×√(x)+8×x^(3/2)' => '15×x^4-2/√(x)+12×√(x)',
        '6×x×x^(1/7)+8×x' => '48×x^(1/7)/7+8',
        'x^4+5/x^6' => '4×x^3-30/x^7',
        '3×x^(3/2)-5×x^(3/4)-2×x^3' => '9×√(x)/2-15/(4×x^(1/4))-6×x^2',
        '7×x^3×√(x)+8×√(x)' => '49×x^(5/2)/2+4/√(x)',
        '8×x^2-2/√(x)' => '16×x+x^(-3/2)',
        'x^(1/5)' => '1/(5×x^(4/5))',
        '(x^2)^(1/3)' => '2×x/(3×(x^2)^(2/3))',
        '(16×x^3+4×x^2)/(4×x^2)' => '4',
        '(6×x^8+2×x^9)/x^4' => '24×x^3+10×x^4',
        '(9×x^7-3×x^6)/x^5' => '18×x-3',
        '(3×x^2+x-2)/√(x)' => '9×√(x)/2+1/(2×√(x))+x^(-3/2)',
        '(x^2+5)/(2×x^4)' => '-1/x^3-10/x^5',
        '(8×x^2-√(x)+4)/(4×x)' => '2+1/(8×x^(3/2))-1/x^2',
        '(x+2)×(2×x+3)' => '4×x+7',
        '2×x×(√(x)+1)' => '3×√(x)+2',
        '(3+√(x))×(3-√(x))' => '-1',
        '(3×x+1)×(x+5)/x' => '3-5/x^2',
        '(x-3)×(1-2×x)/√(x)' => '-3×√(x)+7/(2×√(x))+3/(2×x^(3/2))',
        '(5×x^3-x)×(1-2×x)' => '-40×x^3+15×x^2+4×x-1',
        '(4×x-2)^5' => '20×(4×x-2)^4',
        '(x-5)^4' => '4×(x-5)^3',
        '(6×x^2+3)^3' => '36×x×(6×x^2+3)^2',
        '(2-2×x^2)^9' => '-36×x×(2-2×x^2)^8',
        '(6×x+4)^(-5)' => '-30/(6×x+4)^6',
        '(1+x^3)^(-4)' => '-12×x^2/(1+x^3)^5',
        '√(7×x-3)' => '7/(2×√(7×x-3))',
        '√(4-x^3)' => '-3×x^2/(2×√(4-x^3))',
        '5/(6+x)' => '-5/(6+x)^2',
        '2/(8×x-3)^3' => '-48/(8×x-3)^4',
        '6/(x^3+3)^6' => '-108×x^2/(x^3+3)^7',
        '1/√(4×x+8)' => '-2/(4×x+8)^(3/2)',
        '3/√(9-5×x)' => '15/(2×(9-5×x)^(3/2))',
        '5/(4×x^3+9×x)^4' => '-20×(12×x^2+9)/(4×x^3+9×x)^5',
        '9/(5×x-x^6)^7' => '-63×(5-6×x^5)/(5×x-x^6)^8',
    ];

    public function suggest(array $content): ?array
    {
        if (!empty($content['diagrams']) || !empty($content['math']) || ($content['instructions'] ?? '') !== 'Differentiate with respect to x.') return null;
        $answer = self::SOLUTIONS[$content['text'] ?? ''] ?? null;
        if ($answer === null || $this->compare($answer, $answer) !== true) return null;
        return ['supported' => true, 'generator' => 'verified-source-derivatives-v1', 'answer' => [
            'final_answer' => $answer, 'accepted_answers' => [$answer], 'working' => ['Apply the power, product, quotient or chain rule as appropriate. The derivative is '.$answer.'.'],
            'marks' => null, 'marking_method' => 'exact_symbolic', 'answer_form' => 'derivative_expression', 'unit' => null, 'rubric' => [],
        ]];
    }

    public function compare(string $response, string $expected): ?bool
    {
        return (new DerivativeExpression())->compare($response, $expected);
    }
}
