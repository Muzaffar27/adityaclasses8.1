<?php

namespace App\Services;

/** Compare exact centres and squared positive radii without floating point rounding. */
final class CircleMeasurementAnswer
{
    public static function compare(string $response, string $expected): ?bool
    {
        $target = self::parse($expected);
        $actual = self::parse($response);
        return $target && $actual ? $target === $actual : null;
    }

    private static function parse(string $text): ?array
    {
        if (strlen($text) > 200) return null;
        $text = strtr(trim($text), ['\left'=>'', '\right'=>'', '\sqrt'=>'sqrt', '√'=>'sqrt', '−'=>'-', '\('=>'', '\)'=>'']);
        // The question asks for radius first, while the reference lists centre first.
        if (preg_match('/^(?:radius|r)\s*[:=]?\s*(.+?)\s*(?:[,;]|\band\b)\s*((?:centre|center|C)?\s*[:=]?\s*\(.*\))$/iD', $text, $parts)) {
            $text = $parts[2].', radius '.$parts[1];
        }
        if (!preg_match('/^(?:(?:centre|center|C)\s*[:=]?\s*)?\(\s*(-?\d{1,4})\s*,\s*(-?\d{1,4})\s*\)\s*[,;]?\s*(?:radius|r)\s*[:=]?\s*(.+)$/iD', $text, $m)) return null;
        $radius = $m[3];
        if (preg_match('/^[1-9]\d{0,3}$/D', $radius)) {
            $square = (int) $radius ** 2;
        } elseif (preg_match('/^([1-9]\d{0,3})?\s*sqrt\s*(?:\((\d{1,4})\)|\{(\d{1,4})\}|(\d{1,4}))$/D', $radius, $root)) {
            $square = (int) ($root[1] ?: 1) ** 2 * (int) end($root);
            if (!$square) return null;
        } else return null;
        return [(int) $m[1], (int) $m[2], $square];
    }
}
