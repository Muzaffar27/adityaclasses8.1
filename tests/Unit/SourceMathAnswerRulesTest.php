<?php

namespace Tests\Unit;

use App\Services\{BoundedPolynomial, ExactMathAnswerService, GenerationReport, SourceMathAnswerRules};
use PHPUnit\Framework\TestCase;

class SourceMathAnswerRulesTest extends TestCase
{
    public function test_algebra_expands_factors_and_solves_from_the_question(): void
    {
        $maths = new ExactMathAnswerService();
        foreach ([
            ['Factorise the following', '2x(x+2)+4(x+2)', '2(x+2)^2'],
            ['Expand and simplify.', '(x+3)(1+3x)', '3x^2+10x+3'],
            ['Solve the following equations:', 'x^2-36=0', 'x=-6 or x=6'],
            ['Solve the inequality.', '-2x+4>8', 'x<-2'],
            ['Solve the simultaneous equations:', "2y−x=1\ny+x=2", 'x=1, y=1'],
            ['Make x the subject of the formula.', 'a(x+2)=y', 'x=(-2a+y)/(a)'],
            ['Express the following in standard form.', '0.0075=', '7.5×10^-3'],
        ] as [$instructions, $text, $expected]) {
            $result = $maths->suggest(compact('instructions', 'text'));
            self::assertTrue($result['supported'], $text);
            self::assertSame(SourceMathAnswerRules::VERSION, $result['generator']);
            self::assertSame($expected, $result['answer']['final_answer']);
        }
        $p = new BoundedPolynomial();
        self::assertSame($p->parse('3x^2+10x+3'), $p->parse('(x+3)(1+3x)'));
    }

    public function test_word_problems_calculate_units_and_exact_values(): void
    {
        $maths = new ExactMathAnswerService();
        $content = ['instructions' => 'Calculating sales and usual price In a sale the price of all items decreases by 20%.',
            'text' => 'If the price of a laptop is Rs 50,000 during the sale, calculate its normal price.'];
        $result = $maths->suggest($content);
        self::assertSame('62500', $result['answer']['final_answer']);
        self::assertSame('Rs', $result['answer']['unit']);
        self::assertSame(['numerator' => 62500, 'denominator' => 1], $result['exact_value']);
        self::assertSame('ready', (new GenerationReport($maths))->inspect($content, $result['answer'])['status']);
        $probability = $maths->suggest(['instructions' => 'C: Without Replacement & Dependent Events',
            'text' => 'A box contains 5 milk chocolates and 3 dark chocolates. Two chocolates are chosen at random without replacement. Find the probability that both are dark chocolates.']);
        self::assertSame('3/28', $probability['answer']['final_answer']);
        $conversion = $maths->suggest(['instructions' => '[kg to g and g to kg ]', 'text' => 'A bag of rice weighs 2.5 kg. How many grams is this?']);
        self::assertSame('2500', $conversion['answer']['final_answer']);
        self::assertSame('g', $conversion['answer']['unit']);
    }

    public function test_ambiguous_or_unsupported_prompts_require_review(): void
    {
        $maths = new ExactMathAnswerService();
        foreach ([
            ['Solve the following simultaneous equations using substitution method.', "3x+2y=11\n3x+2y=1"],
            ['', 'The probability that it rains on any given day is 0.3. What is the probability that it rains on neither Monday nor Tuesday?'],
            ['', 'A basketball player has a 70% chance of making a free throw. If she takes two shots, what is the probability she misses both?'],
            ['Factorise the following', '2x²+4x+2'],
            ['Expand and simplify.', 'x^20'],
        ] as [$instructions, $text]) {
            self::assertFalse($maths->suggest(compact('instructions', 'text'))['supported'], $text);
        }
    }

    public function test_unrecognised_symbolic_answers_are_not_marked_wrong_automatically(): void
    {
        $maths = new ExactMathAnswerService();
        $key = $maths->suggest(['instructions' => 'Factorise.', 'text' => 'x^2+5x+6'])['answer'];
        self::assertTrue($maths->compareFinalAnswer($key['final_answer'], $key));
        self::assertNull($maths->compareFinalAnswer('(x+3)(x+2)', $key));
        self::assertTrue($maths->matchesFinalAnswer('Rs 62500', [
            'final_answer' => '62500', 'unit' => 'Rs', 'answer_form' => 'equivalent_numeric',
        ]));
    }
}
