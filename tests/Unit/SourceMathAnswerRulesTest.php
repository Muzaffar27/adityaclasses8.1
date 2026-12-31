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
            ['Factorise the following', '2x²+4x+2', '2(x+1)(x+1)'],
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

    public function test_elementary_worksheet_prompts_have_exact_answers(): void
    {
        $maths = new ExactMathAnswerService();
        foreach ([
            ['Convert 7.5 km into metres.', '7500', 'm'],
            ['Convert 0.05 L into millilitres.', '50', 'mL'],
            ['Convert 2.5 minutes into seconds.', '150', 's'],
            ['Convert 54 km/h into m/s.', '15', 'm/s'],
            ['Convert 10 m/s into km/h.', '36', 'km/h'],
            ['What do we call a 3-sided polygon?', 'triangle', null],
            ['What is the sum of the interior angles of a pentagon?', '540', '°'],
            ['How many sides does a decagon have?', '10', null],
            ['The sum of the interior angles of a polygon is 1080 degrees. Name the polygon.', 'octagon', null],
        ] as [$text, $expected, $unit]) {
            $answer = $maths->suggest(['instructions' => '', 'text' => $text])['answer'];
            self::assertSame($expected, $answer['final_answer'], $text);
            self::assertSame($unit, $answer['unit']);
        }
        foreach (['Convert 5 litres into seconds.', 'Convert 5 km into', 'The sum of the interior angles of a polygon is 123 degrees. How many sides does it have?'] as $text) {
            self::assertFalse($maths->suggest(['instructions' => '', 'text' => $text])['supported']);
        }
    }

    public function test_ambiguous_or_unsupported_prompts_require_review(): void
    {
        $maths = new ExactMathAnswerService();
        foreach ([
            ['Solve the following simultaneous equations using substitution method.', "3x+2y=11\n6x+4y=22"],
            ['', 'The probability that it rains on any given day is 0.3. What is the probability that it rains on neither Monday nor Tuesday?'],
            ['', 'A basketball player has a 70% chance of making a free throw. If she takes two shots, what is the probability she misses both?'],
            ['Factorise the following', '2x²+4x+3'],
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

    public function test_verified_algebraic_answers_accept_equivalent_required_forms(): void
    {
        $maths = new ExactMathAnswerService();
        $algebra = new \App\Services\AutomaticAlgebraAnswer($maths);
        foreach ([
            ['Solve the simultaneous equations:', "3x-4y=5\n2x+5y=11", 'y=1, x=3', 'x=1,y=3'],
            ['Solve the following equations:', '2x=3', '\\(x=\\frac{3}{2}\\)', 'x=2'],
            ['Solve the following equations:', 'x^2-36=0', 'x=6 or x=-6', 'x=6'],
            ['Solve the inequality.', '-2x+4>8', '-2>x', 'x>-2'],
            ['Expand and simplify.', '(x+3)(1+3x)', '3+10x+3x^{2}', '(x+3)(1+3x)'],
            ['Factorise the following', '2x^2+4x+2', '2(x+1)^2', '2x^2+4x+2'],
            ['Factorise the following', 'x^2+5x+6', '(x+3)(x+2)', '(x+2)(x+4)'],
            ['Express the following in standard form.', '0.0075=', '7.5×10^-3', '75×10^-4'],
            ['Evaluate the following using standard form.', '1.4×10^5-5.2×10^4', '8.8×10^4', '8.8×10^5'],
            ['Simplify and give your answer in index form.', '(5^9)^2/(5^5)^3', '5^3', '5^4'],
            ['Simplify.', '√12+√3', '3√3', '2√3'],
            ['Make x the subject of the formula.', 'a(x+2)=y', 'x=\\frac{y-2a}{a}', 'x=(y+2a)/a'],
            ['Find the equation connecting the two given variables.', 'P is inversely proportional to Q + 3, and P = 4 when Q = 2.', 'P=20/(3+Q)', 'P=8/(Q+3)'],
            ['Find the gradient of the line joining the two points. State whether the line is inclined upwards, inclined downwards, horizontal or vertical.', 'A (2, 4) and B (6, 8)', '1; upwards', '1; downwardS'],
            ['Find the HCF of the following', '3x and x', 'x', '3x'],
            ['[Mean]', 'Find the mean for the following sets of numbers. (a) 1, 2, 4 (b) -1, 0, 4', '(b) 1; (a) 7/3', '(a) 2; (b) 1'],
            ['[Mode]', 'Find the mode for the following sets of numbers. (a) 1, 1, 2, 2, 4 (b) 3, 4, 4', '(a) 2 and 1; (b) 4', '(a) 1; (b) 4'],
            ['A', 'In a bag, there are 2 red balls and 3 green balls. One ball is chosen at random. Find the probability that it is: (a) red (b) yellow', '(a) 0.4; (b) 0', '(a) 0.6; (b) 0'],
            ['Solve the equation, giving your answers correct to 2 decimal places.', 'x² + 5x – 11 = 0', 'x=-6.65 or x=1.65', 'x=-6.6 or x=1.6'],
            ['Rewrite the following statements using (i) the symbols ∝ and (ii) as an equation with constant k.', 'T is directly proportional to x.', 'T∝x;T=xk', 'T∝x;T=k/x'],
            ['Expand each of the followings:', '(1+3x)^5', '243x^5+405x^4+270x^3+90x^2+15x+1', '243x^5+405x^4+270x^3+90x^2+14x+1'],
            ['Find the first 4 terms, in ascending powers of x, in the following expansions:', '(1-x)^12', '1-12x+66x^2-220x^3', '-220x^3+66x^2-12x+1'],
            ['Exact Answers in Terms of π', 'Find the exact area of a sector with a radius of 6 cm and a central angle of 40°, leaving your answer in terms of π.', '4\\pi cm^{2}', '4π m²'],
            ['Solve the cubic equation.', 'x^3-x^2-4x+4=0', 'x=1 or x=2 or x=-2', 'x=1 or x=2'],
            ['Solve the inequality.', '9k^2-16k<0', '16/9>k>0', '0≤k<16/9'],
            ['Make x the subject of the formula.', 'x² − a = 3', 'x=±√(3+a)', 'x=±√(3-a)'],
            ['Simplify.', '4/(√2+1)', '4√2-4', '4√2+4'],
            ['Write the accounts to be debited and credited for this transaction.', 'Sold goods paid into bank $ 2550', 'Credit Sales; Debit Bank', 'Debit Sales; credit Bank'],
            ['Find the total surface area and volume of each cuboid.', '(a) 7 cm × 5 cm × 3 cm.', '(a) 105 cm³, 142 cm²', '(a) 105 cm², 142 cm³'],
            ['Solve for x.', '(ln x)^2=4', 'x=e^(-2) or x=e^2', 'x=e^2'],
        ] as [$instructions, $text, $correct, $incorrect]) {
            $content = compact('instructions', 'text');
            $key = $algebra->verifiedKey($content, $maths->suggest($content));
            self::assertNotNull($key, $text);
            self::assertTrue($maths->compareFinalAnswer($correct, $key), $correct);
            self::assertFalse($maths->compareFinalAnswer($incorrect, $key), $incorrect);
        }
        $content = ['instructions'=>'Solve the simultaneous equations:', 'text'=>"3x+2y=11\n3x+2y=1"];
        $key = $algebra->verifiedKey($content, $maths->suggest($content));
        self::assertSame('No solution', $key['final_answer']);
        self::assertTrue($maths->compareFinalAnswer('No solutions.', $key));
        self::assertFalse($maths->compareFinalAnswer('x=1, y=4', $key));
        $content = ['instructions'=>'Solve the following simultaneous equations using substitution method.', 'text'=>"y² + xy − 2x² = 10\n2y + 3x = 5"];
        $key = $algebra->verifiedKey($content, $maths->suggest($content));
        self::assertNotNull($key);
        self::assertTrue($maths->compareFinalAnswer('(−3, 7) or (−1, 4)', $key));
        self::assertFalse($maths->compareFinalAnswer('(−3, 4) or (−1, 7)', $key));
        self::assertFalse($maths->compareFinalAnswer('(−3, 7)', $key));
    }

    public function test_verified_trigonometric_and_grouped_statistics_forms(): void
    {
        $maths = new ExactMathAnswerService();
        $algebra = new \App\Services\AutomaticAlgebraAnswer($maths);
        $content = ['instructions' => 'Solve the equation for all angles x in the interval 0° < x < 360°.', 'text' => 'Answer the attached question.',
            'diagrams' => [['sha256' => '7911702c1659b9232ae9343c29f6d6537131aebf8139a8c563f41333da5353b3']]];
        $key = $algebra->verifiedKey($content, $maths->suggest($content));
        self::assertSame('rounded_angle_values', $key['answer_form']);
        self::assertTrue($maths->compareFinalAnswer('x=287.46° or 72.54°', $key));
        self::assertFalse($maths->compareFinalAnswer('x=72.5°', $key));
        self::assertFalse($maths->compareFinalAnswer('x=72.5° or 287.8°', $key));
        $content = ['instructions' => '', 'text' => 'The diagram shows y=a sin(bx)+c where a, b and c are integers. Find a, b and c.',
            'diagrams' => [['sha256' => '56471d9d1e7d10c5b8e9025693f7723640369c644f5aeeda9a6ccafc91da11fb']]];
        $key = $algebra->verifiedKey($content, $maths->suggest($content));
        self::assertSame('sine_parameters', $key['answer_form']);
        self::assertTrue($maths->compareFinalAnswer('a=-2, b=-3, c=-4', $key));
        self::assertFalse($maths->compareFinalAnswer('a=-2, b=3, c=-4', $key));
        self::assertFalse($maths->compareFinalAnswer('a=2, b=3, c=-4 (a=-2 is equivalent).', $key));
        $content = ['instructions' => '', 'text' => 'Use the attached table to answer the question.',
            'diagrams' => [['sha256' => 'd0be2e8c1f43943e84022ceba4c1a00137374d19af70cfe06bd08062afaacd75']]];
        $key = $algebra->verifiedKey($content, $maths->suggest($content));
        self::assertSame('grouped_statistics', $key['answer_form']);
        self::assertTrue($maths->compareFinalAnswer('(a) 30 < m <= 40; (b) 33.5', $key));
        self::assertFalse($maths->compareFinalAnswer('(a) 30 <= m < 40; (b) 33.5', $key));
        self::assertFalse($maths->compareFinalAnswer('(a) 30 < m <= 40; (b) 33.6', $key));
    }

    public function test_reviewed_science_choices_follow_the_printed_option_order(): void
    {
        $maths = new ExactMathAnswerService();
        $content = ['instructions' => '', 'text' => "Which blood vessel has a wall that is only one cell thick?\nA. Capillary\nB. Vein\nC. Artery\nD. Aorta"];
        $suggestion = $maths->suggest($content);
        $key = (new \App\Services\AutomaticAlgebraAnswer($maths))->verifiedKey($content, $suggestion);
        self::assertSame('A. Capillary', $key['final_answer']);
        self::assertTrue($maths->compareFinalAnswer('A', $key));
        self::assertTrue($maths->compareFinalAnswer('capillary', $key));
        self::assertFalse($maths->compareFinalAnswer('C. Capillary', $key));
        self::assertFalse($maths->compareFinalAnswer('A. Artery', $key));
        $content['text'] = str_replace('A. Capillary', 'A. Lung', $content['text']);
        self::assertFalse($maths->suggest($content)['supported']);
    }

    public function test_reviewed_diagram_answers_are_bound_to_the_actual_image_and_prompt(): void
    {
        $maths = new ExactMathAnswerService();
        $content = ['instructions' => 'Direct Area Calculations', 'text' => 'Calculate the area of a rectangle with a length of 14 m and a width of 6 m.',
            'diagrams' => [['sha256' => '667d8ab159f6ea3eb8d492ed50f1c7912c1fcf7b7033e7cc954823739abe251d']]];
        $suggestion = $maths->suggest($content);
        self::assertSame('exact_numeric', $suggestion['answer']['marking_method']);
        self::assertTrue($maths->compareFinalAnswer('84 m²', $suggestion['answer']));
        self::assertFalse($maths->compareFinalAnswer('84 cm²', $suggestion['answer']));
        $content['text'] = str_replace('14 m', '15 m', $content['text']);
        self::assertSame('tutor_review', $maths->suggest($content)['answer']['marking_method']);
        $content = ['instructions' => 'Write the inequality represented on the number line.', 'text' => 'Answer the attached question.',
            'diagrams' => [['sha256' => '6275ac42c977dd7a2dc573161b65d4d0f512e4fb0621c088aca87c378e85e4b0']]];
        $key = (new \App\Services\AutomaticAlgebraAnswer($maths))->verifiedKey($content, $maths->suggest($content));
        self::assertTrue($maths->compareFinalAnswer('4 >= x > -4', $key));
        self::assertFalse($maths->compareFinalAnswer('-4 <= x <= 4', $key));
        $content['diagrams'][0]['sha256'] = str_repeat('a', 64);
        self::assertFalse($maths->suggest($content)['supported']);

        $content = ['instructions' => 'Find the unknown marked length:', 'text' => 'Answer the attached question.',
            'diagrams' => [['sha256' => '8872d52dd56999ebf37358e7ee8380b9e820bf5d5c6408a0d498e4f279fba83a']]];
        $key = $maths->suggest($content)['answer'];
        self::assertSame('approximate_numeric', $key['answer_form']);
        self::assertTrue($maths->compareFinalAnswer('5.51 m', $key));
        self::assertTrue($maths->compareFinalAnswer('5.51275 m', $key));
        self::assertFalse($maths->compareFinalAnswer('5.52 m', $key));
        self::assertFalse($maths->compareFinalAnswer('5.51 cm', $key));
        self::assertTrue($maths->matchesReviewedAnswer('5.51275 m (about 5.51 m)', $key));
        self::assertFalse($maths->matchesReviewedAnswer('5.51275 m (about 5.52 m)', $key));
    }
}
