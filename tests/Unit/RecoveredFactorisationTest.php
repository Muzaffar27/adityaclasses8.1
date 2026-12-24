<?php

namespace Tests\Unit;

use App\Services\{BoundedPolynomial, ExactMathAnswerService, GenerationReport};
use PHPUnit\Framework\TestCase;

class RecoveredFactorisationTest extends TestCase
{
    public function test_common_factor_samples_require_a_verified_key(): void
    {
        $report = new GenerationReport(new ExactMathAnswerService());
        $content = ['instructions' => 'Factorise the following', 'math' => ['type' => 'expression', 'children' => [
            ['type' => 'number', 'value' => '3'], ['type' => 'variable', 'value' => 'x'],
            ['type' => 'operator', 'value' => '-'], ['type' => 'number', 'value' => '9'],
        ]]];
        $result = $report->inspect($content, ['final_answer' => '3(x-3)']);
        self::assertSame('ready', $result['status']);
        self::assertSame(['6(x-3)', '9(x-3)', '12(x-3)'], array_column($result['samples'], 'answer'));
        foreach ($result['samples'] as $sample) {
            self::assertTrue($report->verifyVariation($sample + ['rule' => 'common_factor']));
            self::assertFalse($report->verifyVariation(['answer' => '3(x-3)', 'rule' => 'common_factor'] + $sample));
        }
        foreach (['3x-9', '3(x+3)', '3(x-4)'] as $wrong) {
            self::assertSame('review', $report->inspect($content, ['final_answer' => $wrong])['status']);
        }
    }

    public function test_integer_quadratic_factors_expand_to_the_source(): void
    {
        $maths = new ExactMathAnswerService();
        $poly = new BoundedPolynomial();
        foreach (['5x² + 14x + 8', '12x² − 16x + 5', '16x² − 12x + 2', '9x² − 18x + 8', '4x^2-9', '4x^2+4x+1'] as $text) {
            $result = $maths->suggest(['instructions' => 'Factorise.', 'text' => $text]);
            self::assertTrue($result['supported'], $text);
            $answer = $result['answer']['final_answer'];
            self::assertSame(2, substr_count($answer, '('));
            self::assertSame($poly->parse(BoundedPolynomial::normalize($text)), $poly->parse($answer));
        }
        foreach (['2x^2+1','2x^2-3','4x^3+x^2+1','2x^2+y+1'] as $text) {
            self::assertFalse($maths->suggest(['instructions' => 'Factorise.', 'text' => $text])['supported']);
        }
    }
}
