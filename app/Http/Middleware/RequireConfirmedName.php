<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequireConfirmedName
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()->requiresNameConfirmation()) {
            return response()->json([
                'code' => 'account_name_required',
                'message' => 'Enter your first name and surname in your profile to continue.',
            ], 403, ['Cache-Control' => 'private, no-store']);
        }

        return $next($request);
    }
}
