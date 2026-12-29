<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hides a route group while the given boolean config key is off.
 */
class EnsureConfigEnabled
{
    public function handle(Request $request, Closure $next, string $key): Response
    {
        abort_unless(config()->boolean($key), 404);

        return $next($request);
    }
}
