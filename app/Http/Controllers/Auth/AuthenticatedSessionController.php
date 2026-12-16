<?php

// [SISTEMA]

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthenticatedSessionController extends Controller
{
    /**
     * Handle an incoming authentication request.
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate(
                [
                    'email' => 'required|string|email',
                    'password' => 'required|string',
                ],
                [
                    'email.required' => 'El correu és obligatori',
                    'email.email' => 'El correu no té un format vàlid',
                    'password.required' => 'La contrasenya és obligatòria',
                ]
            );

            $credentials = [
                'email' => mb_strtolower(trim($validated['email']), 'UTF-8'),
                'password' => $validated['password'],
            ];

            if (! Auth::attempt($credentials)) {
                return response()->json([
                    'message' => 'Credencials d\'accés invàlides',
                ], 401);
            }

            $user = Auth::guard('sanctum')->user();
            $token = $user->createToken('auth_token')->plainTextToken;
            Auth::guard('web')->logout();

            return response()->json([
                'access_token' => $token,
                'token_type' => 'Bearer',
                'user' => new UserResource($user->load('role')),
                'status' => 'Login OK successful',
            ], 200);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Exception $e) {
            return response()->json([
                'message' => 'S\'ha produït un error al tractar les dades',
                'error_details' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Destroy an authenticated session token.
     */
    public function destroy(Request $request): JsonResponse
    {
        try {
            $user = Auth::guard('sanctum')->user();

            if (! $user) {
                return response()->json([
                    'message' => 'No autenticat',
                ], 401);
            }

            $token = $user->currentAccessToken();

            if ($token && method_exists($token, 'delete')) {
                $token->delete();
            } else {
                $user->tokens()->delete();
            }

            if (Auth::guard('web')->check()) {
                Auth::guard('web')->logout();
            }

            return response()->json([
                'message' => 'Logout OK successful',
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'S\'ha produït un error al tractar les dades',
                'error_details' => $e->getMessage(),
            ], 500);
        }
    }
}
