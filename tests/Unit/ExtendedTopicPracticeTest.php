<?php

namespace Tests\Unit;

use App\Services\{ExtendedTopicPractice, ExactMathAnswerService, IndependentTopicPractice};
use PHPUnit\Framework\TestCase;

class ExtendedTopicPracticeTest extends TestCase
{
    public function test_subject_and_grade_boundaries(): void
    {
        self::assertNull(ExtendedTopicPractice::rule('Physics', 'Topic 3', 'Grade 10'));
        self::assertNull(ExtendedTopicPractice::rule('Biology', 'Topic 3', 'Grade 9'));
        self::assertNull(ExtendedTopicPractice::rule('Mathematics', 'Unknown', 'Grade 10'));
        self::assertSame('light', ExtendedTopicPractice::rule('Physics', 'Topic 3', 'Grade 9'));
        self::assertSame('solids', ExtendedTopicPractice::rule('Mathematics', 'Volumes &amp; Total Surface Area', 'Grade 10'));
        self::assertSame('transforms', ExtendedTopicPractice::rule('Mathematics', 'Tranformation', 'Grade 7'));
        self::assertNull(ExtendedTopicPractice::question('unknown', 1));
    }

    public function test_pending_rows_are_distinct_and_recalculate_from_the_prompt(): void
    {
        $practice = new IndependentTopicPractice();
        $maths = new ExactMathAnswerService();
        $lesson = (object) ['id' => 1, 'topic' => 'Test'];
        foreach (['matrix','similarity','quadratic_formula','probability','locus','statistics','vectors',
            'circle_angles','transforms','solids','polygons','integration','geometric','permutation',
            'combination','counting','complex','differential','iteration','normal_score','binomial_mean',
            'waiting_time','discrete','continuous','sampling','test_statistic','light','math_revision',
            'additional_revision','reproduction'] as $rule) {
            $rows = $practice->rows('sample', compact('lesson', 'rule'));
            $seen = [];
            foreach ($rows as $row) {
                self::assertSame('pending', $row['status']);
                $s = $row['snapshot'];
                $text = $s['content']['text'];
                $seen[explode(' Enter the correct option', $text)[0]] = true;
                if ($rule === 'reproduction') {
                    $options = preg_split('/ [123]\. /', $text);
                    array_shift($options);
                    self::assertCount(3, array_unique($options));
                    self::assertSame($s['working'][0], $options[(int) $s['answer'] - 1].'.');
                    continue;
                }
                preg_match_all('/\d+(?:\.\d+)?/', $text, $numbers);
                $v = array_map('floatval', $numbers[0]);
                $expected = match ($rule) {
                    'matrix' => str_contains($text, 'determinant') ? $v[0]*$v[3]-$v[1]*$v[2] : $v[0]*$v[2]+$v[1]*$v[3],
                    'similarity' => str_contains($text, 'model') ? $v[2]*$v[1]/$v[0] : $v[2]*($v[1]/$v[0])**2,
                    'quadratic_formula' => ($v[0]+sqrt($v[0]**2-4*$v[1]))/2,
                    'probability' => str_contains($text, 'spinner') ? ($v[1]/$v[0])**2 : $v[0]/array_sum($v),
                    'locus' => count($v) === 1 ? 2*$v[0] : ($v[0]+$v[2])/2,
                    'statistics' => count($v) === 3 ? array_sum($v)/3 : array_product($v),
                    'vectors' => str_starts_with($text, 'Given') ? $v[4]*$v[0]-$v[2] : $v[2]-$v[0],
                    'circle_angles' => str_contains($text, 'arc') ? $v[0]/2 : 180-$v[0],
                    'transforms' => str_starts_with($text, 'Reflect') ? -$v[0] : $v[0]+$v[2],
                    'solids' => count($v) === 1 ? 6*$v[0]**2 : array_product($v),
                    'polygons' => str_contains($text, 'total') ? $v[0]/180+2 : 180*($v[0]-2),
                    'integration' => str_starts_with($text, 'Evaluate') ? $v[0]*($v[2]**2-$v[1]**2)/2 : $v[0]*$v[3]**2/2+$v[2],
                    'geometric' => $v[1]**2/$v[0],
                    'permutation','combination','counting' => $v[0]*($v[0]-1)/(str_contains($text,'unordered') ? 2 : 1),
                    'complex' => $v[0]*$v[2]-$v[1],
                    'differential' => $v[0]*($v[3]**2-$v[2]**2)/2+$v[1],
                    'iteration' => 2*(2*$v[0]+$v[1])+$v[1],
                    'normal_score' => ($v[2]-$v[0])/$v[1],
                    'binomial_mean' => array_product($v),
                    'waiting_time' => $v[1]/$v[0],
                    'discrete' => $v[0]*$v[2]/$v[3]+$v[1]*$v[4]/$v[5],
                    'continuous' => array_sum($v)/2,
                    'sampling' => $v[1]/sqrt($v[0]),
                    'test_statistic' => ($v[1]-$v[0])/($v[2]/sqrt($v[3])),
                    'light' => str_contains($text, 'ray') ? 90-$v[0] : 2*$v[0],
                    'math_revision' => str_contains($text, 'price') ? $v[0]*(1+$v[1]/100) : ($v[2]-$v[1])/$v[0],
                    'additional_revision' => str_contains($text, 'gradient') ? 2*$v[0]*$v[1] : $v[1]*$v[2],
                };
                [$n,$d] = $maths->literal($s['answer']);
                self::assertEqualsWithDelta($expected, $n/$d, 1e-8, $text);
            }
            self::assertGreaterThanOrEqual(30, count($seen), $rule);
        }
    }
}
