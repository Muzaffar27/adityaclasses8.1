<?php

namespace Tests\Unit;

use App\Services\ExactMathAnswerService;
use PHPUnit\Framework\TestCase;

class ExactMathAnswerTest extends TestCase
{
    private function n(string $value): array { return ['type' => 'number', 'value' => $value]; }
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
