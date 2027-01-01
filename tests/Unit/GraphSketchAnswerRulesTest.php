<?php

namespace Tests\Unit;

use App\Services\ExactMathAnswerService;
use App\Services\GraphSketchAnswerRules;
use PHPUnit\Framework\TestCase;

class GraphSketchAnswerRulesTest extends TestCase
{
    public function test_graph_requires_actual_curve_and_correct_intersections(): void
    {
        $rules=new GraphSketchAnswerRules();
        $content=['instructions'=>'','text'=>'Draw the graph of y = 2(x + 1)² − 2 showing intersections with the axes.'];
        $reference=$rules->suggest($content)['answer']['final_answer'];
        $grid=$rules->descriptor($content);
        $correct=$this->draw($grid,fn($x)=>2*($x+1)**2-2);
        $wrong=$this->draw($grid,fn($x)=>2*($x+1)**2+1);
        self::assertTrue($rules->compare($correct,$reference));
        self::assertFalse($rules->compare($wrong,$reference));
        self::assertNull($rules->compare($reference,$reference));
        self::assertFalse($rules->compare($this->encode([['c',[[300,300],[310,310]]]]),$reference));
        self::assertFalse((new ExactMathAnswerService())->completeFinalAnswer('G1||'));
        self::assertTrue((new ExactMathAnswerService())->completeFinalAnswer($correct));
        self::assertArrayNotHasKey('reference',$grid);
        self::assertArrayNotHasKey('vertex',$grid);
    }

    public function test_graph_checks_both_tangent_branches_asymptote_and_parameters(): void
    {
        $rules=new GraphSketchAnswerRules();
        $content=['instructions'=>'','text'=>'The graph of y=a+2 tan(bx) passes through (0,-4) and has period 480°. (a) Find a and b. (b) Sketch the graph for 0°≤x≤480°.', 'diagrams'=>[['sha256'=>'49fb0ac2907d052aabcde87c28f35c26b64ed9933a53361098432d832ddc6b8b']]];
        $reference=$rules->suggest($content)['answer']['final_answer'];$grid=$rules->descriptor($content);
        $asymptote=['a',[[500,0],[500,1000]]];
        $correct=$this->draw($grid,fn($x)=>-4+2*tan(deg2rad(3*$x/8)),'a=-4,b=3/8',[$asymptote]);
        self::assertTrue($rules->compare($correct,$reference));
        $reflected=$this->draw($grid,fn($x)=>-4+2*tan(deg2rad(-3*$x/8)),'a=-4,b=-3/8',[$asymptote]);
        self::assertTrue($rules->compare($reflected,$reference));
        $wrong=$this->draw($grid,fn($x)=>-4+2*tan(deg2rad(-3*$x/8)),'a=-4,b=3/8',[$asymptote]);
        self::assertFalse($rules->compare($wrong,$reference));
        self::assertFalse($rules->compare($this->draw($grid,fn($x)=>-4+2*tan(deg2rad(3*$x/8)),'a=-4,b=3/8'),$reference));
        self::assertNull($rules->suggest(array_replace($content,['diagrams'=>[['sha256'=>str_repeat('0',64)]]])));
    }

    public function test_graph_and_extra_values_are_both_assessed(): void
    {
        $rules=new GraphSketchAnswerRules();
        $content=['instructions'=>'','text'=>'For 0°≤x≤120°, g(x)=2+4 cos(6x). (a) Sketch y=g(x). (b) State its amplitude. (c) State its period.', 'diagrams'=>[['sha256'=>'8412eb3af94bcabfa6f87e11effbf8eca7d7a2f772d4de63106da2835fafd36f']]];
        $reference=$rules->suggest($content)['answer']['final_answer'];$grid=$rules->descriptor($content);
        $correct=$this->draw($grid,fn($x)=>2+4*cos(deg2rad(6*$x)),'(b) 4; (c) 60°');
        self::assertTrue($rules->compare($correct,$reference));
        $wrongPeriod=$this->draw($grid,fn($x)=>2+4*cos(deg2rad(6*$x)),'(b) 4; (c) 120°');
        self::assertFalse($rules->compare($wrongPeriod,$reference));
        $wrongCurve=$this->draw($grid,fn($x)=>2+4*cos(deg2rad(3*$x)),'(b) 4; (c) 60°');
        self::assertFalse($rules->compare($wrongCurve,$reference));
    }

    public function test_close_quadratic_roots_must_actually_cross_axis(): void
    {
        $rules=new GraphSketchAnswerRules();
        $content=['instructions'=>'','text'=>'Answer the attached question.','diagrams'=>[['sha256'=>'6ad6a11cf1fe55c312489e2a3035a69a2490da6c77e07f56bd4d85bad01bcf47']]];
        $reference=$rules->suggest($content)['answer']['final_answer'];$grid=$rules->descriptor($content);
        self::assertTrue($rules->compare($this->draw($grid,fn($x)=>($x-2.5)**2-0.25),$reference));
        self::assertFalse($rules->compare($this->draw($grid,fn($x)=>($x-2.5)**2+0.05),$reference));
    }

    private function draw(array $grid,callable $function,string $extra='',array $other=[]): string
    {
        $strokes=[];$curve=[];
        for($i=0;$i<=100;$i++){
            $x=$grid['xMin']+($grid['xMax']-$grid['xMin'])*$i/100;
            $y=$function($x);$relative=($y-$grid['yMin'])/($grid['yMax']-$grid['yMin']);
            if($relative<0||$relative>1){if(count($curve)>1)$strokes[]=['c',$curve];$curve=[];continue;}
            $curve[]=[10*$i,(int)round($relative*1000)];
        }
        if(count($curve)>1)$strokes[]=['c',$curve];
        return $this->encode(array_merge($strokes,$other),$extra);
    }

    private function encode(array $strokes,string $extra=''): string
    {
        $part=fn($value)=>str_pad(base_convert((string)$value,10,36),2,'0',STR_PAD_LEFT);
        $text=[];foreach($strokes as [$type,$points])$text[]=$type.implode('',array_map(fn($p)=>$part($p[0]).$part($p[1]),$points));
        return 'G1|'.implode(';',$text).'|'.$extra;
    }
}
