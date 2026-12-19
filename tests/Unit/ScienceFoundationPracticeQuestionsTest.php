<?php

namespace Tests\Unit;

use App\Services\ScienceFoundationPracticeQuestions;
use App\Services\TopicWorkOrder;
use PHPUnit\Framework\TestCase;

class ScienceFoundationPracticeQuestionsTest extends TestCase
{
    public function test_numbered_science_topics_and_answers(): void
    {
        $this->assertSame(1, TopicWorkOrder::number('Topic 1'));
        $this->assertSame(2, TopicWorkOrder::number('topic 2'));
        $this->assertSame(PHP_INT_MAX, TopicWorkOrder::number('Normal Distribution'));
        $generator = new ScienceFoundationPracticeQuestions();
        foreach (['physics_measurement', 'physics_motion', 'chemistry_atoms', 'chemistry_states', 'chemistry_air'] as $rule) {
            $seen = [];
            for ($n = 1; $n <= 60; $n++) {
                [$text, $answer, $working] = $generator->question($rule, $n);
                preg_match_all('/\d+(?:\.\d+)?/', $text, $m);
                $v = array_map('floatval', $m[0]);
                $expected = match ($rule) {
                    'physics_measurement' => $this->measurement($text, $v),
                    'physics_motion' => $this->motion($text, $v),
                    'chemistry_atoms' => str_contains($text, 'neutrons does') ? $v[1] - $v[0] : (str_contains($text, 'electrons') ? $v[0] : $v[0] + $v[1]),
                    default => $this->option($text, $working),
                };
                $this->assertEqualsWithDelta($expected, (float) $answer, 0.0000001, $text);
                $seen[$text] = true;
                if ($n === 30) $this->assertCount(30, $seen, $rule);
            }
        }
    }

    private function measurement(string $text, array $v): float
    {
        return match (true) {
            str_contains($text, 'Convert') => $v[0] / 100,
            str_contains($text, 'cylinder') => $v[1] - $v[0],
            str_contains($text, 'pendulum') => $v[1] / $v[0],
            str_contains($text, 'zero error') => $v[0] - $v[1],
            default => $v[0] * $v[1] * $v[2],
        };
    }

    private function motion(string $text, array $v): float
    {
        return match (true) {
            str_contains($text, 'average speed') => $v[0] / $v[1],
            str_contains($text, 'constant speed') => $v[0] * $v[1],
            str_contains($text, 'acceleration') => ($v[1] - $v[0]) / $v[2],
            default => $v[0] * $v[1] / 2,
        };
    }

    private function option(string $text, string $working): int
    {
        foreach (explode(' | ', substr($text, strpos($text, '1) '))) as $option) {
            if (substr($option, 3).'.' === $working) return (int) $option[0];
        }
        self::fail('Missing correct option.');
    }
}
