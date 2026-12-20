<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\TrimStrings as Middleware;

class TrimStrings extends Middleware
{
    /**
     * The names of the attributes that should not be trimmed.
     *
     * @var array<int, string>
     */
    protected $except = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    protected function transform($key, $value)
    {
        if (preg_match('/^answers\.\d+\.working_ink\.pages\.\d+\.blocks\.\d+\.value$/', $key)) {
            return $value;
        }

        return parent::transform($key, $value);
    }
}
