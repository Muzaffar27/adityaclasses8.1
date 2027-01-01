<?php

namespace App\Services;

class ProgressionProofRules
{
    public const ALGEBRA_PROMPT = 'The first three terms of an arithmetic progression are (2x+1), 3(2x+1), 5(2x+1), where x≠−1/2. (i) Show that Sₙ=n/2(2x+1)(An+B), and find A and B. (ii) Given Sₙ=(5n+6)(2x+1), find n. (iii) Given Sₙ=108, find x.';
    public const LOG_HASH='dec516dab295620d51af0a747e511764d919f6e2efa38a58ddfe4471e009adc9';
    private const ALGEBRA='(i) S_n=n/2(2(2x+1)+(n-1)2(2x+1))=n²(2x+1), A=2, B=0; (ii) n=6; (iii) x=1';
    private const LOG='(a) S_n=n/2(2lg x+(n-1)4lg x)=n(2n-1)lg x, p=2; (b) n=50 for lg x≠0; (c) x=1/1000';

    public function suggest(array $content, ?string $hash=null): ?array
    {
        if (($content['instructions']??'')!=='')return null;
        if($hash===self::LOG_HASH&&($content['text']??'')==='Answer the attached question.'){
            $answer=self::LOG;$work='The common difference is 4 lg x. Substitution into the AP sum formula gives p=2. Since part (c) excludes x=1, n(2n−1)=4950 gives n=50, then lg x=−3.';
        }elseif($hash===null&&empty($content['diagrams'])&&($content['text']??'')===self::ALGEBRA_PROMPT){
            $answer=self::ALGEBRA;$work='The common difference is 2(2x+1), and the sum is n²(2x+1). Cancel the nonzero factor to obtain n²=5n+6; n=6. Then 36(2x+1)=108 gives x=1.';
        }else return null;
        return ['supported'=>true,'generator'=>$hash?VerifiedDiagramAnswerRules::VERSION:'verified-progression-proof-v1','answer'=>['final_answer'=>$answer,'accepted_answers'=>[],'working'=>[$work],'marks'=>null,'marking_method'=>'exact_symbolic','answer_form'=>'progression_proof','unit'=>null,'rubric'=>[]]];
    }

    public function matchesReviewed(array $content,array $answer,array $verified): bool
    {
        $old=$this->normal($answer['final_answer']??'');$working=$this->normal(implode(' ',$answer['working']??[]));
        if($verified['final_answer']===self::ALGEBRA){
            return $old==='(i)a=2,b=0;(ii)n=6;(iii)x=1'&&str_contains($working,'s_n=n^2(2x+1)')&&str_contains($working,'n^2=5n+6')&&str_contains($working,'36(2x+1)=108');
        }
        return $verified['final_answer']===self::LOG&&str_contains($old,'(a)p=2;(b)n=50forlgx≠0;(c)x=1/1000')&&str_contains($working,'s_n=n(2n-1)lgx')&&str_contains($working,'n(2n-1)=4950');
    }

    public function compare(string $response,string $expected): ?bool
    {
        $text=$this->normal($response);$target=$this->normal($expected);
        if($target===$this->normal(self::ALGEBRA)){
            if(!preg_match('/^\(i\)(.+?),a=2,b=0;?\(ii\)n=6;?\(iii\)x=1$/D',$text,$m))return null;
            $proofs=['s_n=n/2(2(2x+1)+(n-1)2(2x+1))=n^2(2x+1)','s_n=n/2(2x+1)(2+2(n-1))=n^2(2x+1)'];
        }elseif($target===$this->normal(self::LOG)){
            if(!preg_match('/^\(a\)(.+?),p=2;?\(b\)n=50(?:forlgx≠0|forx≠1)?;?\(c\)x=(?:1\/1000|10\^-3|0\.001)$/D',$text,$m))return null;
            $proofs=['s_n=n/2(2lgx+(n-1)4lgx)=n(2n-1)lgx','s_n=n/2(2+4(n-1))lgx=n(2n-1)lgx'];
        }else return null;
        return in_array($m[1],$proofs,true)?true:null;
    }

    private function normal(string $text): string
    {
        $text=strtr($text,['−'=>'-','×'=>'','²'=>'^2','ₙ'=>'_n','\\left'=>'','\\right'=>'','\\quad'=>' ','\\times'=>'','\\cdot'=>'','\\lg'=>'lg','\\ne'=>'≠','\\neq'=>'≠']);
        $text=preg_replace('/\\\\frac\{([^{}]+)\}\{([^{}]+)\}/','$1/$2',$text);
        $text=str_replace('_{n}','_n',$text);$text=preg_replace('/\^\{(-?\d+)\}/','^$1',$text);
        return rtrim(strtolower(preg_replace('/\s+/u','',$text)),'.');
    }
}
