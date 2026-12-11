<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureServiceToken
{
    /**
     * Authenticate server-to-server calls from the WebSocket service.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expected = config('checkers.service_token');
        $provided = $request->header('X-Service-Token');

        if (
            ! is_string($expected)
            || $expected === ''
            || ! is_string($provided)
            || ! hash_equals($expected, $provided)
        ) {
            throw new AuthenticationException('Token de serviço inválido.');
        }

        return $next($request);
    }
}
