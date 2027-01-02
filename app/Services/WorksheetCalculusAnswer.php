<?php

namespace App\Services;

final class WorksheetCalculusAnswer
{
    public static function compare(string $response, string $expected, string $form): ?bool
    {
        if (strlen($response) > 300) return null;
        if ($form === 'primitive_with_constant') {
            if (!preg_match('/^(.+)\s*[+-]\s*[CcKk]\s*$/D', $response, $actual)
                || !preg_match('/^(.+)\+C$/D', $expected, $target)) return null;
            return (new DerivativeExpression())->compare(trim($actual[1]), $target[1]);
        }
        $actual = self::cosine($response);
        $target = self::cosine($expected);
        return $actual && $target ? $actual === $target : null;
    }

    private static function cosine(string $value): ?array
    {
        $value = strtr(trim($value), ['\('=>'', '\)'=>'', '\times'=>'*', '\left'=>'', 'π'=>'pi', '\right'=>'', '\pi'=>'pi', '\cos'=>'cos', '\cdot'=>'*']);
        if (!preg_match('/^([1-9]\d?|pi)\s*\*?\s*cos\s*\(\s*(.+?)\s*\)$/D', $value, $m)) return null;
        if (preg_match('/^pi\s*\*?\s*x$/D', $m[2])) return [$m[1], 'pi'];
        if (!preg_match('/^(?:([+-]?\d{1,2})\s*\+\s*)?([1-9]\d?)\s*\*?\s*x(?:\s*([+-])\s*(\d{1,2}))?$/D', $m[2], $a)) return null;
        if ($a[1] !== '' && isset($a[3])) return null;
        return [$m[1], $a[2], (int) $a[1] + (int) (($a[3] ?? '+').($a[4] ?? '0'))];
    }
}
