<?php

namespace Tests\Unit;

use App\Services\TopicFourPracticeQuestions;
use PHPUnit\Framework\TestCase;

class TopicFourPracticeQuestionsTest extends TestCase
{
    public function test_answers_and_first_thirty_distinct_questions(): void
    {
        $generator = new TopicFourPracticeQuestions();
        foreach (['partial_fraction', 'completing_square'] as $rule) {
            $seen = [];
            for ($n = 1; $n <= 60; $n++) {
                [$text, $answer] = $generator->question($rule, $n);
                preg_match_all('/\d+/', $text, $m);
                $v = array_map('intval', $m[0]);
                if ($rule === 'partial_fraction') {
                    $a = ($v[1] - $v[0] * $v[2]) / ($v[3] - $v[2]);
                    $expected = str_ends_with($text, 'A.') ? $a : $v[0] - $a;
                } else {
                    $p = $v[0] / 2;
                    $expected = str_ends_with($text, 'p.') ? $p : $v[1] - $p ** 2;
                }
                $this->assertEqualsWithDelta($expected, (float) $answer, 0.0000001, $text);
                $seen[$text] = true;
                if ($n === 30) $this->assertCount(30, $seen, $rule);
            }
        }
    }
}
