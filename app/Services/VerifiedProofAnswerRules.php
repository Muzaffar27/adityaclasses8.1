<?php

namespace App\Services;

/** Complete algebraic proof chains for the reviewed identities. */
class VerifiedProofAnswerRules
{
    private const PROOFS = [
        '685374873ecceaa09055c82538eb0fbb1727e854d72249f00b0c3069aac43ba7' => [
            'cot x + tan x = cos x/sin x + sin x/cos x = (cos² x + sin² x)/(sin x cos x) = cosec x sec x',
            'cot x + tan x = cos x/sin x + sin x/cos x = (cos² x + sin² x)/(sin x cos x) = 1/(sin x cos x) = cosec x sec x',
        ],
        '36a928d1517a41a936b89f4e31145299dbfa9a8e205f69315cc088143121b526' => [
            '1 − 2sin² x = 1 − 2(1 − cos² x) = 2cos² x − 1',
            '2cos² x − 1 = 2(1 − sin² x) − 1 = 1 − 2sin² x',
        ],
        'bf3fa513f2f6285625762573481104198c5885caf976268bf725d5ecb820c869' => [
            'sin x/(cosec x − cot x) = sin² x/(1 − cos x) = [(1 − cos x)(1 + cos x)]/(1 − cos x) = 1 + cos x',
            'sin x/(cosec x − cot x) = sin x/((1 − cos x)/sin x) = sin² x/(1 − cos x) = 1 + cos x',
        ],
        '87bf2d6253d056bd5398d82a74f3a4dd61127ab49d5854c44d8f959928d9d8ee' => [
            '1 − cos² x/(1 + sin x) = ((1 + sin x) − cos² x)/(1 + sin x) = (sin x + sin² x)/(1 + sin x) = sin x',
            '1 − cos² x/(1 + sin x) = 1 − [(1 − sin x)(1 + sin x)]/(1 + sin x) = 1 − (1 − sin x) = sin x',
        ],
        'a8a82edc8ff0f4aa4c658425ee71370677be967500b465cadcc42f751a477768' => [
            '(1 + cos x)/(1 + sec x) = (1 + cos x)/[(cos x + 1)/cos x] = cos x',
            '(1 + cos x)/(1 + sec x) = (1 + cos x)/(1 + 1/cos x) = (1 + cos x)cos x/(1 + cos x) = cos x',
        ],
    ];

    public function suggest(string $hash,array $content): ?array
    {
        if (($content['instructions']??'')!=='Prove the identity.' || ($content['text']??'')!=='Answer the attached question.' || !isset(self::PROOFS[$hash]))return null;
        $answer=self::PROOFS[$hash][0];
        return ['supported'=>true,'generator'=>VerifiedDiagramAnswerRules::VERSION,'answer'=>['final_answer'=>$answer,'accepted_answers'=>array_slice(self::PROOFS[$hash],1),'working'=>['Transform one side into the other using the displayed chain, on the original domain.'],'marks'=>null,'marking_method'=>'exact_symbolic','answer_form'=>'verified_proof','unit'=>null,'rubric'=>[]]];
    }

    /** The old answer key stores the actual proof in working, not final_answer. */
    public function matchesReviewed(array $content,array $answer,array $verified): bool
    {
        $hash=$content['diagrams'][0]['sha256']??'';
        if(!isset(self::PROOFS[$hash])||$verified['final_answer']!==self::PROOFS[$hash][0])return false;
        $working=implode(' ',$answer['working']??[]);
        if($hash==='87bf2d6253d056bd5398d82a74f3a4dd61127ab49d5854c44d8f959928d9d8ee'){
            $text=$this->normal($working);
            return str_contains($text,'cos^2x=(1-sinx)(1+sinx)')&&str_contains($text,'1-cos^2x/(1+sinx)=1-(1-sinx)=sinx');
        }
        $normal=$this->normal($working);
        foreach(self::PROOFS[$hash] as $proof) if(str_contains($normal,$this->normal($proof)))return true;
        return false;
    }

    public function compare(string $response,string $expected): ?bool
    {
        $reference=$this->normal($expected);$actual=$this->normal($response);
        foreach(self::PROOFS as $proofs){
            $variants=array_map($this->normal(...),$proofs);
            if(!in_array($reference,$variants,true))continue;
            foreach($variants as $variant){
                if($actual===$variant||$actual===implode('=',array_reverse(explode('=',$variant))))return true;
            }
            return null;
        }
        return null;
    }

    private function normal(string $text): string
    {
        $text=strtr($text,['−'=>'-','–'=>'-','²'=>'^2','³'=>'^3','\\sin'=>'sin','\\cos'=>'cos','\\tan'=>'tan','\\cot'=>'cot','\\sec'=>'sec','\\csc'=>'cosec','csc'=>'cosec','\\left'=>'','\\right'=>'','\\quad'=>' ','\\qquad'=>' ','\\cdot'=>'','×'=>'','['=>'(',']'=>')','\\('=>'','\\)'=>'']);
        // Expand nested simple LaTeX fractions from innermost to outermost.
        for($i=0;$i<8;$i++){
            $next=preg_replace('/\\\\(?:frac|dfrac|tfrac)\{([^{}]+)\}\{([^{}]+)\}/','($1)/($2)',$text);
            if($next===$text)break;$text=$next;
        }
        $text=preg_replace('/\^\{([23])\}/','^$1',$text);
        $text=preg_replace('/\\\\(?:text|mathrm)\{([^{}]+)\}/','$1',$text);
        $text=preg_replace('/\s+/u','',strtolower($text));
        $text=preg_replace('/^(?:lhs|rhs)=|=(?:lhs|rhs)$/i','',$text);
        $text=preg_replace('/(?:wheredefined|whereapplicable|q\.e\.d\.?|qed)$/i','',$text);
        // Parentheses around a single trigonometric term are immaterial.
        $text=preg_replace('/\((sin|cos|tan|cot|sec|cosec)(\^[23])?\(?x\)?\)/','$1$2x',$text);
        return rtrim($text,'.;');
    }
}
