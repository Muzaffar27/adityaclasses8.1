<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance as Middleware;

class PreventRequestsDuringMaintenance extends Middleware
{
    /**
     * The URIs that should be reachable while maintenance mode is enabled.
     *
     * @var array<int, string>
     */
    protected function inExceptArray($request)
    {
        return (PHP_SAPI === 'cli' && defined('ADITYA_RELEASE_CONSOLE') && $request->is('admin/migrate'))
            || parent::inExceptArray($request);
    }
}
