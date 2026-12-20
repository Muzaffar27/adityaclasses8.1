<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull as Middleware;

class ConvertEmptyStringsToNull extends Middleware
{
    protected function transform($key, $value)
    {
        // Empty typed blocks retain the student's working position between edits.
        if (preg_match('/^answers\.\d+\.working_ink\.pages\.\d+\.blocks\.\d+\.value$/', $key)) {
            return $value;
        }

        return parent::transform($key, $value);
    }
}
