<?php

namespace BeetleOps\Relay\Http\Middleware;

use BeetleOps\Relay\Services\ChatAccessResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRelayAccess
{
    public function __construct(protected ChatAccessResolver $access)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->access->canAccess($request->user())) {
            abort(403, 'You do not have access to Relay.');
        }

        return $next($request);
    }
}
