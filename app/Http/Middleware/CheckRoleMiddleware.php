<?php

// [SISTEMA]

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckRoleMiddleware
{
    /**
     * Verify authenticated user belongs to one of the allowed roles.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if ($request->attributes->get('auth_via_api_key') === true) {
            return $next($request);
        }

        $allowedRoles = empty($roles) ? ['admin', 'visitant'] : $roles;
        $user = Auth::guard('sanctum')->user();
        $userRole = $user?->role?->name;

        if ($user !== null && $userRole !== null && in_array($userRole, $allowedRoles, true)) {
            return $next($request);
        }

        return response()->json([
            'message' => 'Accés denegat: permisos insuficients',
        ], Response::HTTP_FORBIDDEN);
    }
}
