<?php

// [SISTEMA]

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckRoleAdminMiddleware
{
    /**
     * Verify authenticated user has admin role (Slide 78) or API-Key authorization.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->attributes->get('auth_via_api_key') === true) {
            return $next($request);
        }

        if (! Auth::guard('sanctum')->check()) {
            return response()->json(['message' => 'No autenticat'], Response::HTTP_UNAUTHORIZED);
        }

        if (! Auth::guard('sanctum')->user()->isAdmin()) {
            return response()->json(['message' => 'Accés denegat: permisos insuficients'], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
