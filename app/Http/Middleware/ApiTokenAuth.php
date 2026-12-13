<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiTokenAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('reelforge.api.token');

        if ($expected === '') {
            return response()->json(['message' => 'API disabled: set REELFORGE_API_TOKEN in .env.'], 503);
        }

        $provided = (string) $request->bearerToken();

        if (! hash_equals($expected, $provided)) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        return $next($request);
    }
}
