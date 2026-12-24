<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequireTutorTool
{
    public function handle(Request $request, Closure $next, string ...$tools)
    {
        abort_unless($request->user()?->canUseTutorTool(...$tools), 403, 'This tool is not enabled for your account.');
        return $next($request);
    }
}
