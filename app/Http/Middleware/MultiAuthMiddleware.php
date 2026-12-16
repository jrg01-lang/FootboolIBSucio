<?php

// [SISTEMA]

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class MultiAuthMiddleware
{
    /**
     * Allow access via Sanctum Bearer token OR valid x-api-key header (Slide 82).
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('sanctum')->check()) {
            $user = Auth::guard('sanctum')->user();
            Auth::shouldUse('sanctum');
            $request->setUserResolver(fn () => $user);

            return $next($request);
        }

        $apiKey = $request->header('x-api-key');
        $validKey = (string) (env('API_KEY') ?: config('app.key'));

        if (is_string($apiKey) && $validKey !== '' && hash_equals($validKey, $apiKey)) {
            $request->attributes->set('auth_via_api_key', true);

            return $next($request);
        }

        return response()->json([
            'message' => 'No autenticat',
        ], Response::HTTP_UNAUTHORIZED);
    }
}
