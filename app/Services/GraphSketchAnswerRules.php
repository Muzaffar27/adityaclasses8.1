<?php

namespace App\Services;

/** Grades actual plotted curves against independently calculated functions and required features. */
class GraphSketchAnswerRules
{
    private const QUADRATICS = [
        'q1'=>[1,0,3,'Upward parabola; vertex and y-intercept (0, 3); no x-intercepts.',null,'Draw the graph of y = x² + 3 showing intersections with the axes.'],
        'q2'=>[2,-1,-2,'Upward parabola; vertex (−1, −2); x-intercepts (−2, 0) and (0, 0); y-intercept (0, 0).','1d0692b442a145ce1f2d7dd8bb17f53df97f368593eafca3b05a9abdbe0ea949','Draw the graph of y = 2(x + 1)² − 2 showing intersections with the axes.'],
        'q3'=>[2,2,3,'Upward parabola; vertex (2, 3); y-intercept (0, 11); no x-intercepts.','878b3424def0b17ac8ec27bb98ac17f4e72fdd720b055307ff276f567ff8d47d','Draw the graph of y = 2(x − 2)² + 3 showing intersections with the axes.'],
        'q4'=>[-2,-1,6,'Downward parabola; vertex (−1, 6); x-intercepts (−1 − √3, 0) and (−1 + √3, 0); y-intercept (0, 4).','c68f8d9737a1d50239a2cd2c3a27b8e5f1d3c9c048825f9ba2192e542f90eac0','Draw the graph of y = −2(x + 1)² + 6 showing intersections with the axes.'],
        'q5'=>[2,1,5,'Upward parabola; vertex (1, 5); y-intercept (0, 7); no x-intercepts.','b44a105aa2a649f3e7ad943caef8851fe83dedef538a1d1338b8f18aca6e1541','Draw the graph of y = 2(x − 1)² + 5 showing intersections with the axes.'],
        'q6'=>[1,2.5,-0.25,'Upward parabola; vertex (5/2, −1/4); x-intercepts (2, 0) and (3, 0); y-intercept (0, 6).','6ad6a11cf1fe55c312489e2a3035a69a2490da6c77e07f56bd4d85bad01bcf47',null],
    ];

    // Domain is expressed in the displayed units; radian grids use multiples of π.
    private const TRIG = [
        't1'=>['sin',2,1/3,-1,-360,360,-4,4,'deg',null,'8506bee697f149fbd01c608fa54db9e5dd42aea447f53bccf2c5948de3e4d9f6','Draw y=2 sin(x/3)-1 for -360°≤x≤360°.','Smooth sine curve through (-360,-1-√3), minimum (-270,-3), (0,-1), maximum (270,1), and (360,-1+√3). It crosses the x-axis at 90°.'],
        't2'=>['sin',4,3,-2,-1/3,1/3,-8,4,'pi',null,'16ceebf3104c4d7da2b0091eee94e85f0cd3950f3d571fdf60ee927d78c71c3f','Sketch y=4 sin(3x)-2 for -π/3≤x≤π/3.','Smooth sine curve through (-π/3,-2), (-π/6,-6), (0,-2), (π/6,2), (π/3,-2).'],
        't3'=>['cos',4,6,2,0,120,-4,8,'deg','amplitude_period_bc','8412eb3af94bcabfa6f87e11effbf8eca7d7a2f772d4de63106da2835fafd36f','For 0°≤x≤120°, g(x)=2+4 cos(6x). (a) Sketch y=g(x). (b) State its amplitude. (c) State its period.','(a) Two cosine cycles, maxima at (0,6), (60,6), (120,6); minima (30,-2), (90,-2); midline y=2 at x=15,45,75,105. (b) 4. (c) 60°.'],
        't4'=>['sin',5,3/4,-2,-180,180,-8,4,'deg','amplitude_period_ab','f5eeab50e6253655a98173c6dade315fd47154d2787851e2418892578d23096d','g(x)=5 sin(3x/4)-2. (a) Write down its amplitude. (b) Write down its period in degrees. (c) Sketch y=g(x) for -180°≤x≤180°.','(a) 5. (b) 480°. (c) Smooth sine curve with endpoint values -2-5√2/2 at -180°, -2+5√2/2 at 180°, minimum (-120,-7), midline (0,-2), maximum (120,3).'],
        't5'=>['sin',5,1/2,4,-360,360,-3,11,'deg','y_intercept','567f71c3631c3aa29ee64d45f798c0908b5b9c376775e6a6e8917047641af3dc','Sketch y=4+5 sin(θ/2) for -360°≤θ≤360°. State the y-intercept.','Smooth sine curve through (-360,4), minimum (-180,-1), (0,4), maximum (180,9), (360,4). The y-intercept is (0,4).'],
        't6'=>['cos',6,2,-1,0,360,-8,6,'deg','sine_parameters','31dd89825aadd6cca9f0309143a5d7090b2edcbb1752090007ef8a3b36ecbd69','(a) Sketch y=6 cos(2x)-1 for 0°≤x≤360°. (b) The graph of y=a+b sin(cθ) for -180°≤θ≤180° is shown. Find a, b and c.','(a) Two cosine cycles with maxima (0,5), (180,5), (360,5), minima (90,-7), (270,-7), and midline y=-1. (b) a=0, b=4, c=1 (b=-4, c=-1 is equivalent).'],
        't7'=>['tan',2,3/8,-4,0,480,-12,4,'deg','tangent_parameters','49fb0ac2907d052aabcde87c28f35c26b64ed9933a53361098432d832ddc6b8b','The graph of y=a+2 tan(bx) passes through (0,-4) and has period 480°. (a) Find a and b. (b) Sketch the graph for 0°≤x≤480°.','(a) a=-4, b=3/8. (b) Increasing tangent branches through (0,-4) and (480,-4), with vertical asymptote x=240°. The negative b=-3/8 is also consistent with the stated period and point if accompanied by the reflected decreasing sketch.'],
        't8'=>['cos',1,2/3,-2,0,810,-4,1,'deg','amplitude_period_ab','97dfc988be9edad0f897a79c290a5e1ee5e5493323e3c751e885c081960b3131','For 0°≤x≤810°, f(x)=-2+cos(2x/3). (a) State the amplitude. (b) Find the period. (c) Sketch y=f(x).','(a) 1. (b) 540°. (c) Smooth cosine curve through (0,-1), (135,-2), (270,-3), (405,-2), (540,-1), (675,-2), (810,-3).'],
        't9'=>['cos',2,1/3,-1,-1,3,-4,2,'pi','amplitude_period_ab','7a7e7074af8b96e42a0aeb603c3ba3550b1dc6042063ce601c0b37966daf5337','(a) Write down the amplitude of 2 cos(x/3)-1. (b) Write down the period. (c) Sketch y=2 cos(x/3)-1 for -π≤x≤3π radians.','(a) 2. (b) 6π radians. (c) Smooth cosine curve through (-π,0), (0,1), (π,0), (3π/2,-1), (2π,-2), (3π,-3).'],
    ];

    public function suggest(array $content): ?array
    {
        $model=$this->sourceModel($content);
        if(!$model)return null;
        return ['supported'=>true,'generator'=>empty($content['diagrams'])?'verified-graph-sketch-v1':VerifiedDiagramAnswerRules::VERSION,'answer'=>['final_answer'=>$model['reference'],'accepted_answers'=>[],'working'=>[$model['reference']],'marks'=>null,'marking_method'=>'exact_symbolic','answer_form'=>'graph_sketch','unit'=>null,'rubric'=>[]]];
    }

    /** The browser receives only an empty plot's dimensions and instructions. */
    public function descriptor(array $content): ?array
    {
        $model=$this->sourceModel($content);
        if(!$model)return null;
        $description=array_intersect_key($model,array_flip(['xMin','xMax','yMin','yMax','xUnit']));
        $description['asymptoteTool']=$model['kind']==='tan';
        $description['extraPrompt']=match($model['extra']){
            'amplitude_period_bc'=>'(b) Amplitude; (c) period',
            'amplitude_period_ab'=>'(a) Amplitude; (b) period',
            'y_intercept'=>'State the y-intercept',
            'sine_parameters'=>'(b) State a, b and c',
            'tangent_parameters'=>'(a) State a and b',
            default=>null,
        };
        return $description;
    }

    public function matchesReference(string $candidate,string $reference): bool
    {
        return trim($candidate)===trim($reference)&&$this->referenceModel($reference)!==null;
    }

    public function compare(string $response,string $expected): ?bool
    {
        $model=$this->referenceModel($expected);
        $drawing=$this->decode($response);
        if(!$model||!$drawing)return null;
        [$curves,$asymptotes,$extra]=$drawing;
        if(!$curves)return false;
        $extraCorrect=$this->extra($model,$extra);
        if($extraCorrect!==true)return $extraCorrect;
        if($model['kind']==='tan'){
            $frequency=$this->tangentFrequency($extra);
            if($frequency===null)return null;
            $model['frequency']=$frequency;
            if(!$this->asymptoteCorrect($asymptotes,$curves))return false;
        }elseif($asymptotes)return false;

        $ideal=$this->idealSamples($model);
        $ink=$this->sampleStrokes($curves);
        if(count($ink)<12||count($ideal)<12)return false;
        // Both precision and coverage matter: a single point, short fragment, or extra scribble cannot pass.
        if($this->coverage($ink,$ideal,0.04)<0.95)return false;
        $required=$model['kind']==='quadratic'?$this->quadraticRequiredSamples($model,$ideal):$ideal;
        if(count($required)<12||$this->coverage($required,$ink,0.045)<0.90)return false;
        foreach($this->requiredPoints($model) as $point){
            if($this->distanceSquared($point,$ink)>0.04**2)return false;
        }
        if($model['kind']==='quadratic'&&!$this->quadraticCrossings($model,$curves))return false;
        return true;
    }

    private function sourceModel(array $content): ?array
    {
        if(($content['instructions']??'')!==''||!empty($content['math']))return null;
        $text=$content['text']??'';$hashes=array_column($content['diagrams']??[],'sha256');
        foreach(self::QUADRATICS as $id=>$data){
            if(($hashes===[]&&$data[5]!==null&&$text===$data[5])||($data[4]!==null&&$hashes===[$data[4]]&&$text==='Answer the attached question.'))return $this->quadratic($id,$data);
        }
        foreach(self::TRIG as $id=>$data)if($hashes===[$data[10]]&&$text===$data[11])return $this->trig($id,$data);
        return null;
    }

    private function referenceModel(string $reference): ?array
    {
        foreach(self::QUADRATICS as $id=>$data)if($data[3]===$reference)return $this->quadratic($id,$data);
        foreach(self::TRIG as $id=>$data)if($data[12]===$reference)return $this->trig($id,$data);
        return null;
    }

    private function quadratic(string $id,array $data): array
    {
        $grid=$id==='q6'?[-1,6,-2,8]:[-5,6,-8,13];
        return ['id'=>$id,'kind'=>'quadratic','amplitude'=>$data[0],'vertex'=>$data[1],'offset'=>$data[2],'xMin'=>$grid[0],'xMax'=>$grid[1],'yMin'=>$grid[2],'yMax'=>$grid[3],'xUnit'=>'number','extra'=>null,'reference'=>$data[3]];
    }

    private function trig(string $id,array $data): array
    {
        return ['id'=>$id,'kind'=>$data[0],'amplitude'=>$data[1],'frequency'=>$data[2],'offset'=>$data[3],'xMin'=>$data[4],'xMax'=>$data[5],'yMin'=>$data[6],'yMax'=>$data[7],'xUnit'=>$data[8],'extra'=>$data[9],'reference'=>$data[12]];
    }

    public function decode(string $answer): ?array
    {
        if(strlen($answer)>1000||!str_starts_with($answer,'G1|'))return null;
        $parts=explode('|',$answer,3);if(count($parts)!==3)return null;
        $curves=[];$asymptotes=[];$total=0;
        foreach(explode(';',$parts[1]) as $stroke){
            if($stroke===''||!preg_match('/^[ca](?:[0-9a-z]{4}){2,180}$/D',$stroke))return null;
            $points=[];$type=$stroke[0];
            foreach(str_split(substr($stroke,1),4) as $encoded){
                $x=intval(substr($encoded,0,2),36);$y=intval(substr($encoded,2,2),36);
                if($x>1000||$y>1000||++$total>180)return null;
                $points[]=[$x/1000,$y/1000];
            }
            if($type==='c')$curves[]=$points;else $asymptotes[]=$points;
        }
        return [$curves,$asymptotes,trim($parts[2])];
    }

    private function evaluate(array $model,float $x): float
    {
        if($model['kind']==='quadratic')return $model['amplitude']*($x-$model['vertex'])**2+$model['offset'];
        $angle=$x*$model['frequency']*($model['xUnit']==='pi'?M_PI:M_PI/180);
        return $model['offset']+$model['amplitude']*match($model['kind']){'sin'=>sin($angle),'cos'=>cos($angle),'tan'=>tan($angle)};
    }

    private function point(array $model,float $x,float $y): array
    {
        return [($x-$model['xMin'])/($model['xMax']-$model['xMin']),($y-$model['yMin'])/($model['yMax']-$model['yMin'])];
    }

    private function idealSamples(array $model): array
    {
        $points=[];
        for($i=0;$i<=400;$i++){
            $x=$model['xMin']+($model['xMax']-$model['xMin'])*$i/400;
            $point=$this->point($model,$x,$this->evaluate($model,$x));
            if($point[1]>=0&&$point[1]<=1)$points[]=$point;
        }
        return $points;
    }

    private function sampleStrokes(array $strokes): array
    {
        $points=[];
        foreach($strokes as $stroke){
            $points[]=$stroke[0];
            for($i=1;$i<count($stroke);$i++){
                [$x,$y]=$stroke[$i-1];[$nextX,$nextY]=$stroke[$i];
                $steps=max(1,(int)ceil(hypot($nextX-$x,$nextY-$y)/0.012));
                for($j=1;$j<=$steps;$j++)$points[]=[$x+($nextX-$x)*$j/$steps,$y+($nextY-$y)*$j/$steps];
                if(count($points)>2500)return [];
            }
        }
        return $points;
    }

    private function coverage(array $points,array $targets,float $tolerance): float
    {
        if(!$points||!$targets)return 0;
        $matched=0;
        foreach($points as $point)if($this->distanceSquared($point,$targets,$tolerance**2)<=$tolerance**2)$matched++;
        return $matched/count($points);
    }

    private function distanceSquared(array $point,array $targets,float $stop=0): float
    {
        $best=INF;
        foreach($targets as $other){
            $distance=($point[0]-$other[0])**2+($point[1]-$other[1])**2;
            $best=min($best,$distance);if($best<=$stop)break;
        }
        return $best;
    }

    private function requiredPoints(array $model): array
    {
        if($model['kind']==='quadratic'){
            $x=$model['vertex'];$points=[$this->point($model,$x,$model['offset']),$this->point($model,0,$this->evaluate($model,0))];
            $root=-$model['offset']/$model['amplitude'];
            if($root>=0){$points[]=$this->point($model,$x-sqrt($root),0);$points[]=$this->point($model,$x+sqrt($root),0);}
            return $points;
        }
        return [$this->point($model,$model['xMin'],$this->evaluate($model,$model['xMin'])),$this->point($model,$model['xMax'],$this->evaluate($model,$model['xMax']))];
    }

    private function quadraticRequiredSamples(array $model,array $ideal): array
    {
        $required=$this->requiredPoints($model);$xs=array_column($required,0);
        $vertex=$this->point($model,$model['vertex'],$model['offset'])[0];
        $span=1.35/($model['xMax']-$model['xMin']);
        $min=min(min($xs),$vertex-$span);$max=max(max($xs),$vertex+$span);
        return array_values(array_filter($ideal,fn($p)=>$p[0]>=$min&&$p[0]<=$max));
    }

    private function quadraticCrossings(array $model,array $curves): bool
    {
        $axis=$this->point($model,0,0)[1];$actual=[];
        foreach($curves as $stroke){
            for($i=1;$i<count($stroke);$i++){
                [$x1,$y1]=$stroke[$i-1];[$x2,$y2]=$stroke[$i];
                if(($y1-$axis)*($y2-$axis)>0||$y1===$y2)continue;
                $actual[]=$x1+($x2-$x1)*($axis-$y1)/($y2-$y1);
            }
        }
        $discriminant=-$model['offset']/$model['amplitude'];
        if($discriminant<0)return !$actual;
        $target=[];
        foreach([$model['vertex']-sqrt($discriminant),$model['vertex']+sqrt($discriminant)] as $root)$target[]=$this->point($model,$root,0)[0];
        foreach($target as $root)if(!$actual||min(array_map(fn($value)=>abs($value-$root),$actual))>0.035)return false;
        foreach($actual as $root)if(min(array_map(fn($value)=>abs($value-$root),$target))>0.035)return false;
        return true;
    }

    private function asymptoteCorrect(array $asymptotes,array $curves): bool
    {
        if(count($asymptotes)!==1)return false;
        $line=$asymptotes[0];$xs=array_column($line,0);$ys=array_column($line,1);
        if(min($xs)<0.47||max($xs)>0.53||max($ys)-min($ys)<0.70)return false;
        foreach($curves as $stroke){$xs=array_column($stroke,0);if(min($xs)<0.5&&max($xs)>0.5)return false;}
        return true;
    }

    private function extra(array $model,string $text): ?bool
    {
        if($model['extra']===null)return true;
        if(trim($text)==='')return false;
        $maths=new ExactMathAnswerService();$algebra=new AutomaticAlgebraAnswer($maths);
        $text=trim(strtr($text,['−'=>'-','\\pi'=>'π','\\theta'=>'θ','\\circ'=>'°']));
        if($model['extra']==='tangent_parameters')return $this->tangentFrequency($text)!==null?true:null;
        if($model['extra']==='sine_parameters'){
            $text=preg_replace('/^\(b\)\s*/','',$text);
            foreach(['a=0,b=4,c=1','a=0,b=-4,c=-1'] as $answer) if($algebra->compare($text,['answer_form'=>'variable_values','final_answer'=>$answer])===true)return true;
            return null;
        }
        if($model['extra']==='y_intercept')return in_array(preg_replace('/\s+/','',$text),['4','(0,4)','y=4'],true)?true:null;
        $text=preg_replace('/\([abc]\)\s*/','',$text);
        $text=preg_replace('/(?:amplitude|period)\s*[:=]?\s*/i','',$text);
        $parts=preg_split('/\s*[;,]\s*/',$text);
        if(count($parts)!==2)return null;
        $amplitude=$maths->rationalResponse($parts[0]);
        if($amplitude===null)return null;
        if($amplitude[0]/$amplitude[1]!=abs($model['amplitude']))return false;
        if($model['xUnit']==='pi')return preg_match('/^6\s*π(?:\s*radians?)?$/uD',trim($parts[1]))===1;
        $period=$maths->rationalResponse(trim(preg_replace('/\s*(?:°|degrees?)$/iuD','',$parts[1])));
        return $period===null?null:abs($period[0]/$period[1]-360/abs($model['frequency']))<0.00001;
    }

    private function tangentFrequency(string $text): ?float
    {
        $text=preg_replace('/^\(a\)\s*/','',trim($text));
        $algebra=new AutomaticAlgebraAnswer(new ExactMathAnswerService());
        foreach(['a=-4,b=3/8'=>3/8,'a=-4,b=-3/8'=>-3/8] as $answer=>$frequency) if($algebra->compare($text,['answer_form'=>'variable_values','final_answer'=>$answer])===true)return $frequency;
        return null;
    }
}
