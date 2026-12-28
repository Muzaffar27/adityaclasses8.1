<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class Handwriting implements ValidationRule
{
    private const WORKING_WIDTH = 64;
    private const WORKING_HEIGHT = 256;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_array($value) && in_array($value['v'] ?? null, [2, 3, 4], true)) {
            $width = $value['v'] === 4 ? self::WORKING_WIDTH : 1;
            $height = $value['v'] === 4 ? self::WORKING_HEIGHT : 1;
            $hasLast = $value['v'] >= 3 && array_key_exists('last', $value);
            if (count($value) !== ($hasLast ? 3 : 2) || !isset($value['pages']) || !is_array($value['pages'])
                || !array_is_list($value['pages']) || count($value['pages']) < 1 || count($value['pages']) > 5) {
                $fail('Handwriting must contain between one and five pages.');
                return;
            }
            if ($hasLast) {
                $last = $value['last'];
                if (!is_array($last) || count($last) !== 3 || !isset($last['page'], $last['y'])
                    || !array_key_exists('block', $last) || !is_int($last['page'])
                    || $last['page'] < 0 || $last['page'] >= count($value['pages'])
                    || !$this->validCoordinate($last['y'], $height)
                    || ($last['block'] !== null && (!is_int($last['block']) || $last['block'] < 0 || $last['block'] >= 20))) {
                    $fail('The last working position is invalid.');
                    return;
                }
            }
            $textLength = 0;
            foreach ($value['pages'] as $page) {
                if ($value['v'] === 2) {
                    $this->validatePage($page, $fail);
                    continue;
                }
                if (!is_array($page) || count($page) !== 2 || !isset($page['strokes'], $page['blocks'])
                    || !is_array($page['blocks']) || !array_is_list($page['blocks']) || count($page['blocks']) > 20) {
                    $fail('Each working page must contain valid strokes and typed blocks.');
                    return;
                }
                $this->validatePage($page['strokes'], $fail, $width, $height);
                foreach ($page['blocks'] as $block) {
                    if (!is_array($block) || count($block) !== 3 || !isset($block['x'], $block['y'], $block['value'])
                        || !$this->validCoordinate($block['x'], $width) || !$this->validCoordinate($block['y'], $height)
                        || !is_string($block['value'])) {
                        $fail('Typed working must contain text and valid page coordinates.');
                        return;
                    }
                    $textLength += mb_strlen($block['value']);
                    if ($textLength > 8000) {
                        $fail('Typed working has reached its length limit.');
                        return;
                    }
                }
            }
            return;
        }
        if (!is_array($value) || count($value) !== 2 || ($value['v'] ?? null) !== 1
            || !isset($value['strokes'])) {
            $fail('Handwriting must contain valid pen strokes.');
            return;
        }
        $this->validatePage($value['strokes'], $fail);
    }

    private function validCoordinate(mixed $coordinate, int $maximum): bool
    {
        return (is_int($coordinate) || is_float($coordinate)) && is_finite($coordinate)
            && $coordinate >= 0 && $coordinate <= $maximum;
    }

    private function validatePage(mixed $strokes, Closure $fail, int $width = 1, int $height = 1): void
    {
        if (!is_array($strokes) || !array_is_list($strokes) || count($strokes) > 200) {
            $fail('Handwriting must contain valid pen strokes.');
            return;
        }
        $points = 0;
        foreach ($strokes as $stroke) {
            if (!is_array($stroke) || !array_is_list($stroke) || count($stroke) < 1 || count($stroke) > 500) {
                $fail('A handwriting stroke must contain between 1 and 500 points.');
                return;
            }
            $points += count($stroke);
            if ($points > 5000) {
                $fail('Handwriting has reached its point limit.');
                return;
            }
            foreach ($stroke as $point) {
                if (!is_array($point) || !array_is_list($point) || count($point) !== 2) {
                    $fail('Handwriting points must contain two coordinates.');
                    return;
                }
                if (!$this->validCoordinate($point[0], $width) || !$this->validCoordinate($point[1], $height)) {
                    $fail('Handwriting coordinates must be numbers within the working area.');
                    return;
                }
            }
        }
    }
}
