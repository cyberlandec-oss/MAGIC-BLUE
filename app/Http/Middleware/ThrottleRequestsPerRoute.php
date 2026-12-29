<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;
use Override;

/**
 * Laravel keys `throttle:N,M` by user alone, so every route using it shares one
 * counter: browsing GIFs could block a user from resending their verification
 * email. Each route gets its own allowance here.
 */
class ThrottleRequestsPerRoute extends ThrottleRequests
{
    #[Override]
    protected function resolveRequestSignature($request): string
    {
        $route = $request->route();

        return sha1(implode('|', [
            parent::resolveRequestSignature($request),
            $route?->getName() ?? $request->method().' '.$route?->uri(),
        ]));
    }
}
