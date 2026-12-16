<?php

// [SISTEMA]

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Role;
use App\Models\User;
use Exception;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class RegisteredUserController extends Controller
{
    /**
     * Handle an incoming registration request.
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $input = $request->all();

            if (! isset($input['firstname'])) {
                $input['firstname'] = $input['first_name'] ?? $input['name'] ?? null;
            }

            if (! isset($input['lastname'])) {
                $input['lastname'] = $input['last_name'] ?? null;
            }

            if (isset($input['email']) && is_string($input['email'])) {
                $input['email'] = mb_strtolower(trim($input['email']), 'UTF-8');
            }

            $request->merge($input);

            $validated = $request->validate(
                [
                    'firstname' => 'required|string|max:100',
                    'lastname' => 'required|string|max:100',
                    'email' => 'required|string|email|max:100|unique:users,email',
                    'dni' => 'required|string|max:20|unique:users,dni',
                    'phone' => 'nullable|string|max:20',
                    'password' => 'required|string|min:8|confirmed',
                ],
                [
                    'firstname.required' => 'El nom és obligatori.',
                    'lastname.required' => 'El cognom és obligatori.',
                    'email.required' => 'L\'email és obligatori.',
                    'email.email' => 'L\'email no té un format correcte.',
                    'email.unique' => 'Aquest email ja està registrat.',
                    'dni.required' => 'El DNI és obligatori.',
                    'dni.unique' => 'Aquest DNI ja està registrat.',
                    'password.required' => 'La contrasenya és obligatòria.',
                    'password.min' => 'La contrasenya ha de tenir almenys 8 caràcters.',
                ]
            );

            $user = User::create([
                'first_name' => mb_strtoupper(trim($validated['firstname']), 'UTF-8'),
                'last_name' => mb_strtoupper(trim($validated['lastname']), 'UTF-8'),
                'email' => mb_strtolower(trim($validated['email']), 'UTF-8'),
                'dni' => $validated['dni'],
                'phone' => $validated['phone'] ?? null,
                'email_verified_at' => now(),
                'password' => Hash::make($validated['password']),
                'role_id' => Role::where('name', 'visitant')->value('id'),
            ]);

            event(new Registered($user));

            $token = $user->createToken('auth_token')->plainTextToken;

            $user->load('role');

            return response()->json([
                'access_token' => $token,
                'token_type' => 'Bearer',
                'user' => new UserResource($user),
            ], 201);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Exception $e) {
            return response()->json([
                'message' => 'S\'ha produït un error al tractar les dades',
                'error_details' => $e->getMessage(),
            ], 500);
        }
    }
}
