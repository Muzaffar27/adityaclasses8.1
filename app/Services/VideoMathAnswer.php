<?php

namespace App\Services;

use DomainException;

final class VideoMathAnswer
{
    public const FORMS = ['partial_fractions','circle_polynomial','curve_polynomial','polynomial_value','separable_solution'];

    public static function compare(string $response, string $expected, string $form): bool
    {
        try {
            $key = self::canonical($expected, $form);
            return $key !== null && $key === self::canonical($response, $form);
        } catch (DomainException) {
            return false;
        }
    }

    private static function canonical(string $text, string $form): ?array
    {
        if (strlen($text) > 300) return null;
        $text = BoundedPolynomial::normalize(str_replace(['\\left','\\right','\\(','\\)','\\cdot','\\times','^{2}','^{3}'],
            ['','','','','*','*','^2','^3'], $text));
        if ($form === 'separable_solution') {
            $text = preg_replace('/\^\{(-?\d+)\}/', '^$1', strtolower($text));
            $text = preg_replace('/\\\\d?frac\{([ck])\}\{x\^(\d+)\}/', '$1/x^$2', $text);
            $text = preg_replace('/([ck])x\^-(\d+)/', '$1/x^$2', $text);
            if (!preg_match('~^y=(\d+)[+-][ck]/x\^(\d+)$~D', $text, $m)) return null;
            return [$m[1],$m[2]];
        }
        if ($form === 'partial_fractions') {
            $text = preg_replace('/\\\\(?:d?frac)\{(\d+)\}\{(x[+-]\d+)\}/', '$1/($2)', $text);
            $terms = explode(')+', substr($text,0,-1));
            if (count($terms) !== 2 || !str_ends_with($text,')')) return null;
            $fractions = [];
            foreach ($terms as $term) {
                if (!preg_match('~^(\d{1,3})/\((x[+-]\d+)$~D',$term,$m) || isset($fractions[$m[2]])) return null;
                $fractions[$m[2]] = (int)$m[1];
            }
            ksort($fractions);
            return $fractions;
        }
        $parser = new BoundedPolynomial();
        if ($form === 'polynomial_value') return $parser->parse(preg_replace('~^(?:dy/dx|y\')=~','',$text));
        if (substr_count($text,'=') !== 1) return null;
        [$left,$right] = explode('=', $text);
        $poly = BoundedPolynomial::add($parser->parse($left), BoundedPolynomial::scale($parser->parse($right), -1));
        return reset($poly) < 0 ? BoundedPolynomial::scale($poly,-1) : $poly;
    }
}
