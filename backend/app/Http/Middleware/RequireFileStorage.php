<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Hosting without a lasting disk must not accept files it would lose. */
class RequireFileStorage
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(config('cmbd.file_uploads'), 503, 'Files cannot be saved yet, because this site has no file storage.');

        return $next($request);
    }
}
