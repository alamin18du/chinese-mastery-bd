<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** The admin area stays closed until the account has two-step sign-in. */
class RequireAdminTwoFactor
{
    public function handle(Request $request, Closure $next)
    {
        if (config('cmbd.require_admin_2fa') && ! $request->user()->hasTwoFactor()) {
            return response()->json(['message' => 'Turn on two-step sign-in first.', 'code' => 'two_factor_setup_required'], 403);
        }

        return $next($request);
    }
}
