<?php

namespace Tests\Unit;

use App\Services\ExactMathAnswerService;
use PHPUnit\Framework\TestCase;

class ExactMathAnswerTest extends TestCase
{
    public function test_keypad_templates_and_unrecognised_equivalences(): void
    {
        $maths = new ExactMathAnswerService();
        $cases = json_decode(file_get_contents(__DIR__.'/../Fixtures/maths-answers.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($cases['incomplete'] as $answer) $this->assertFalse($maths->completeFinalAnswer($answer), $answer);
        foreach ($cases['complete'] as $answer) $this->assertTrue($maths->completeFinalAnswer($answer), $answer);
        foreach (['\(\sin\left(30\degree\right)\)', '\(\int x\,\mathrm{d}x\)', '\(\frac{\mathrm{d}y}{\mathrm{d}x}\)', '\({}^5\mathrm{P}_2\)', '\(e^x\)'] as $answer) {
            $this->assertNull($maths->compareFinalAnswer($answer, ['final_answer' => '1/2']));
        }
        $this->assertTrue($maths->compareFinalAnswer('\(\theta\)', ['final_answer' => '\theta']));
        $this->assertFalse($maths->compareFinalAnswer('1/3', ['final_answer' => '1/2']));
        $this->assertTrue($maths->compareFinalAnswer('\(2\frac{1}{3}\)', ['final_answer' => '7/3']));
        $this->assertTrue($maths->compareFinalAnswer('\(-2\frac{1}{3}\)', ['final_answer' => '-7/3']));
    }

    public function test_generated_rule_families_validate_originals_and_variations(): void
    {
        $maths = new ExactMathAnswerService();
        $rules = new \App\Services\GenerationReport($maths);
        $expression = fn ($nodes, $instructions = 'Evaluate') => ['instructions'=>$instructions,
            'math'=>['type'=>'expression','children'=>$nodes]];
        $y = ['type'=>'variable','value'=>'y'];
        $cases = [
            [$expression([$this->n('0.2'), $this->op('÷'), $this->n('2')]), '1/10', '1/5'],
            [$expression([$this->op('-'), $this->n('4'), $this->op('+'), $this->n('2'), $this->op('÷'), $this->n('2')]), '-3', '-5'],
            [$expression([$this->n('5'),$this->f('1','3'),$this->op('+'),$this->n('3'),$this->f('1','3')]), '26/3', '32/3'],
            [$expression([$this->f('7','9'),$this->op('-'),$this->f('2','9')]),'5/9','5/18'],
            [$expression([$this->f('7','3'),$this->op('÷'),$this->f('14','9')]),'3/2','3/4'],
            [['instructions'=>'Find the HCF of the following','text'=>'3x and 6x'],'3x','6x'],
            [['instructions'=>'Find the LCM of the following','text'=>'2a and 4ab'],'4ab','8ab'],
            [$expression([$this->n('9'),$this->op('('),$this->n('2'),$y,$this->op('+'),$this->n('3'),$this->op(')'),$this->op('='),$this->n('81')],''),'y = 3','4'],
            [$expression([$this->op('-'),$this->n('2'),$y,$this->op('-'),$y],'Factorise the following'),'-3y','-4'],
            [['instructions'=>'Calculating percentage increase and decrease',
                'text'=>'The price of a chair increases from Rs 2,400 to Rs 3,000. Calculate the percentage increase.'],'25%','26'],
            [['instructions'=>"Calculating sales and usual price\nIn a sale the price of all items decreases by 20%.",
                'text'=>'If the price of a laptop is Rs 50,000 during the sale, calculate its normal price.'],'Rs 62,500','62600'],
        ];
        foreach ($cases as [$content,$key,$first]) {
            $report = $rules->inspect($content, ['final_answer'=>$key]);
            $this->assertSame('ready', $report['status'], $key);
            $this->assertSame($first, $report['samples'][0]['answer']);
            $this->assertSame('review', $rules->inspect($content, ['final_answer'=>'99999'])['status']);
            $this->assertCount(30, $rules->samples($content, $report['rule'], range(2,31)));
        }
        $issue = $rules->inspect($expression([$this->n('15'),$y,$this->op('-'),$this->n('12')],'Factorise the following'), ['final_answer'=>'3y(5-4)']);
        $this->assertSame('review',$issue['status']);
        $this->assertStringContainsString('3(5y - 4)', $issue['reason']);
        $this->assertTrue($maths->practiceTermMatches('\(8ba\)', '8ab'));
        $this->assertFalse($maths->practiceTermMatches('8a', '8ab'));
        $this->assertNull($maths->practiceTermMatches('2×3x', '23x'));
        $this->assertNull($maths->practiceTermMatches('8a+b', '8ab'));
    }

    private function n(string $value): array { return ['type' => 'number', 'value' => $value]; }

    public function test_additional_practice_formats_generate_and_validate_thirty_distinct_samples(): void
    {
        $maths = new ExactMathAnswerService();
        $report = new \App\Services\GenerationReport($maths);
        $expression = fn ($nodes) => ['instructions' => 'Simplify the following:', 'math' => ['type' => 'expression', 'children' => $nodes]];
        $power = fn ($base) => ['type' => 'power', 'base' => $this->n($base), 'exponent' => $this->n('2')];
        $cases = [
            [['instructions' => 'Simplify the following:', 'text' => '1 – (-1) ='], '2'],
            [$expression([$this->f('1', '7'), $this->op('×'), $this->n('14'), $this->op('=')]), '2'],
            [$expression([$this->f('1', '2'), $this->op('÷'), $this->n('8'), $this->op('=')]), '1/16'],
            [$expression([$power('9'), $this->op('×'), $power('2')]), '324'],
            [['instructions' => 'Express the percentage as a fraction in its simplest form.', 'text' => '12%'], '3/25'],
            [['instructions' => 'Solve the simultaneous equations:', 'text' => "3x + 7y = 8\n2x + 3y = 12"], 'x=12, y=-4'],
            [['instructions' => 'Solve the inequality.', 'text' => '9a + 20 ≥ −7'], 'a≥-3'],
        ];
        foreach ($cases as [$content, $answer]) {
            $check = $report->inspect($content, ['final_answer' => $answer]);
            self::assertSame('ready', $check['status'], json_encode($content));
            self::assertSame('review', $report->inspect($content, ['final_answer' => '99999'])['status']);
            $samples = $report->samples($content, $check['rule'], range(2, 31));
            self::assertCount(30, $samples);
            self::assertCount(30, array_unique(array_map(fn ($sample) => json_encode($sample['content']), $samples)));
            foreach ($samples as $sample) {
                self::assertTrue($report->verifyVariation($sample + ['rule' => $check['rule']]));
                self::assertFalse($report->verifyVariation(array_replace($sample, ['answer' => '99999', 'rule' => $check['rule']])));
            }
        }
    }
    private function op(string $value): array { return ['type' => 'operator', 'value' => $value]; }
    private function f(string $n, string $d): array { return ['type' => 'fraction', 'numerator' => $this->n($n), 'denominator' => $this->n($d)]; }
    private function solve(array $children, string $instruction = 'Evaluate the following:'): array
    {
        return (new ExactMathAnswerService)->suggest(['instructions' => $instruction, 'math' => ['type' => 'expression', 'children' => $children]]);
    }

    public function test_fractions_decimals_and_alternatives_are_exact(): void
    {
        $result = $this->solve([$this->f('3', '4'), $this->op('+'), $this->f('1', '2'), $this->op('=')]);
        $this->assertTrue($result['supported']);
        $this->assertSame('5/4', $result['answer']['final_answer']);
        $this->assertSame([
            'Rewrite both terms with denominator 4: 3/4 + 2/4',
            'Add the numerators and keep the denominator: 3/4 + 2/4 = 5/4',
        ], $result['answer']['working']);
        $maths = new ExactMathAnswerService;
        foreach (['1.25', '5/4', '1 1/4', '10/8'] as $answer) $this->assertSame([5, 4], $maths->literal($answer));
        $result = $this->solve([$this->n('0.3'), $this->op('÷'), $this->n('2')]);
        $this->assertSame('3/20', $result['answer']['final_answer']);
        $this->assertNull($result['answer']['marks']);
        $this->assertFalse($maths->acceptsForm('10/8', 'lowest_terms_fraction'));
        $this->assertTrue($maths->acceptsForm('5/4', 'lowest_terms_fraction'));
        $this->assertFalse($maths->acceptsForm('1.25', 'lowest_terms_fraction'));
        $this->assertTrue($maths->acceptsForm('1.25', 'decimal'));
    }

    public function test_final_answer_matching_handles_numeric_forms_algebra_and_approved_alternatives(): void
    {
        $maths = new ExactMathAnswerService;
        $this->assertTrue($maths->matchesFinalAnswer('\(\frac{13}{40\;}\)', ['final_answer' => '13/40', 'answer_form' => 'equivalent_numeric']));
        $this->assertTrue($maths->matchesFinalAnswer('\(1\frac12\)', ['final_answer' => '3/2', 'answer_form' => 'equivalent_numeric']));
        $this->assertFalse($maths->matchesFinalAnswer('26/80', ['final_answer' => '13/40', 'answer_form' => 'lowest_terms_fraction']));
        $this->assertTrue($maths->matchesFinalAnswer('\(4ba\)', ['final_answer' => '4ab']));
        $this->assertFalse($maths->matchesFinalAnswer('\(2a\)', ['final_answer' => '4ab']));
        $this->assertTrue($maths->matchesFinalAnswer('5.890', ['final_answer' => '5.89']));
        $this->assertFalse($maths->matchesFinalAnswer('5.09', ['final_answer' => '5.89']));
        $this->assertTrue($maths->matchesFinalAnswer('\(\text{no solution}\)', ['final_answer' => 'No solutions', 'accepted_answers' => ['no solution']]));
        $this->assertTrue($maths->matchesFinalAnswer('\(2\;\mathrm{cm}\)', ['final_answer' => '2 cm', 'unit' => 'cm']));
        $this->assertFalse($maths->matchesFinalAnswer('2', ['final_answer' => '2 cm', 'unit' => 'cm']));
    }

    public function test_explicit_conversion_targets_are_verified_and_allow_the_stated_unit(): void
    {
        $maths = new ExactMathAnswerService();
        $conversion = $maths->suggest(['instructions' => 'Convert each of the following', 'text' => '7.5 m to cm'])['answer'];
        $this->assertSame('750', $conversion['final_answer']);
        $this->assertTrue($conversion['unit_optional']);
        $this->assertTrue($maths->compareFinalAnswer('750', $conversion));
        $this->assertTrue($maths->compareFinalAnswer('750 cm', $conversion));
        $this->assertFalse($maths->compareFinalAnswer('750 m', $conversion));
        $this->assertFalse($maths->compareFinalAnswer('500', $conversion));
        $percent = $maths->suggest(['instructions' => "Fractions to Percentages\nConvert each fraction into a percentage:",
            'math' => ['type' => 'expression', 'children' => [$this->f('3', '8')]]])['answer'];
        $this->assertSame('37.5', $percent['final_answer']);
        $this->assertTrue($maths->compareFinalAnswer('37.5%', $percent));
        $this->assertTrue($maths->compareFinalAnswer('37.5', $percent));
        $this->assertFalse($maths->compareFinalAnswer('0.375', $percent));
    }

    public function test_precedence_brackets_unary_signs_and_mixed_numbers(): void
    {
        $result = $this->solve([$this->n('5'), $this->op('×'), $this->n('4'), $this->op('-'), $this->op('('),
            $this->n('5'), $this->op('-'), $this->n('6'), $this->op('÷'), $this->n('3'), $this->op(')'), $this->op('×'), $this->n('2')]);
        $this->assertSame('14', $result['answer']['final_answer']);
        $result = $this->solve([$this->n('5'), $this->f('1', '3'), $this->op('+'), $this->n('3'), $this->f('1', '3')]);
        $this->assertSame('26/3', $result['answer']['final_answer']);
        $result = $this->solve([$this->op('-'), $this->n('2'), $this->f('1', '3'), $this->op('+'), $this->n('1')]);
        $this->assertSame('-4/3', $result['answer']['final_answer']);
    }

    public function test_numeric_powers_are_bounded_and_required_index_form_is_not_ignored(): void
    {
        $power = ['type' => 'power', 'base' => $this->n('10'), 'exponent' => $this->n('9')];
        $result = $this->solve([$power]);
        $this->assertSame('1000000000', $result['answer']['final_answer']);
        $this->assertSame([1000000000, 1], (new ExactMathAnswerService)->literal($result['answer']['final_answer']));
        $this->assertFalse($this->solve([$power], 'Simplify leaving your answer in index form')['supported']);
        $power['exponent'] = $this->n('10');
        $this->assertFalse($this->solve([$power])['supported']);
    }

    public function test_common_factors_and_multiples_for_whole_numbers_and_algebraic_terms(): void
    {
        $maths = new ExactMathAnswerService();
        $cases = [
            ['HCF', '32 and 36', '4', 'exact_numeric'],
            ['HCF', '12a and 6b', '6', 'exact_numeric'],
            ['HCF', '12x^3, 6x² and 18xy', '6x', 'tutor_review'],
            ['LCM', '25, 30 and 40', '600', 'exact_numeric'],
            ['LCM', '4pq and 6p', '12pq', 'tutor_review'],
            ['LCM', '2x² and 3x^3', '6x³', 'tutor_review'],
            ['HCF', '5 and 7', '1', 'exact_numeric'],
        ];
        foreach ($cases as [$operation, $text, $answer, $method]) {
            $result = $maths->suggest(['instructions' => 'Find the '.$operation.' of the following', 'text' => $text]);
            $this->assertTrue($result['supported'], $text);
            $this->assertSame($answer, $result['answer']['final_answer']);
            $this->assertSame($method, $result['answer']['marking_method']);
            $this->assertStringContainsString('The '.$operation.' is ', $result['answer']['working'][array_key_last($result['answer']['working'])]);
        }
    }

    public function test_common_factors_and_multiples_leave_unsupported_lists_for_a_tutor(): void
    {
        $maths = new ExactMathAnswerService();
        foreach (['2', '0 and 5', '3 and -5', '3a + 1 and 6a', '1/2 and 3', '3 and', '3x²²² and 4x', '1000000000 and 999999999'] as $text) {
            $this->assertFalse($maths->suggest(['instructions' => 'Find the LCM of the following', 'text' => $text])['supported'], $text);
        }
        $this->assertFalse($maths->suggest(['instructions' => 'Find the HCF of the following', 'text' => '6 and 12', 'diagrams' => [['image']]])['supported']);
    }

    public function test_unsafe_incomplete_or_ambiguous_input_is_rejected_without_execution(): void
    {
        foreach ([[$this->n('1'), $this->op('÷'), $this->n('0')], [$this->n('2'), $this->op('='), $this->n('3')],
            [$this->op('('), $this->n('1')], [$this->n('1'), $this->n('2')], [['type' => 'variable', 'value' => 'x']],
            [$this->n('system("whoami")')], [['type' => 'fraction']], ['malformed']] as $nodes) {
            $this->assertFalse($this->solve($nodes)['supported']);
        }
        $this->assertFalse((new ExactMathAnswerService)->suggest(['instructions' => 'Evaluate', 'text' => 'Read a diagram', 'math' => $this->n('5')])['supported']);
    }
}
