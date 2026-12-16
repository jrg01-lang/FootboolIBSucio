<?php

// [SISTEMA]

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiKeyMiddleware
{
    /**
     * Handle an incoming request using x-api-key header validation (Slide 71).
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $apiKey = $request->header('x-api-key');
        $validKey = (string) (env('API_KEY') ?: config('app.key'));

        if (! is_string($apiKey) || $validKey === '' || ! hash_equals($validKey, $apiKey)) {
            return response()->json(['Error' => 'Clau invàlida'], Response::HTTP_UNAUTHORIZED);
        }

        $request->attributes->set('auth_via_api_key', true);

        return $next($request);
    }
}
