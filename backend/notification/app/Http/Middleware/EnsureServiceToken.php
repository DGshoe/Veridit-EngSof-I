<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Service-to-service calls (/internal/*): header "X-Service-Token" must match
 * the token of one producer (config notification.service_tokens). The matched
 * producer is stored in the request ("service_source"), so a service can only
 * publish its own events. Never exposed to the front-end.
 */
class EnsureServiceToken
{
    public const SOURCE_ATTRIBUTE = 'service_source';

    public function handle(Request $request, Closure $next): Response
    {
        $given = (string) $request->header('X-Service-Token');
        $source = null;

        foreach ((array) config('notification.service_tokens') as $service => $expected) {
            // Compare against every token (constant time each), never stop early.
            if ($given !== '' && (string) $expected !== '' && hash_equals((string) $expected, $given)) {
                $source = $service;
            }
        }

        if ($source === null) {
            return response()->json(['message' => 'Não autenticado.'], 401);
        }

        $request->attributes->set(self::SOURCE_ATTRIBUTE, $source);

        return $next($request);
    }
}
