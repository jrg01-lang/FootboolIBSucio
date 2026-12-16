<?php

// [SISTEMA]

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DestroyUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\Comment;
use App\Models\Image;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    /**
     * Display a listing of users with their role.
     */
    public function index(): AnonymousResourceCollection
    {
        $users = User::with('role')->orderBy('id')->get();

        return UserResource::collection($users)->additional([
            'meta' => 'Usuaris mostrats correctament',
        ]);
    }

    /**
     * Display the specified user (resolved by ID or email) with comments, events, and images.
     */
    public function show(User $user): UserResource
    {
        $user->load([
            'role',
            'comments' => fn ($query) => $query->orderByDesc('created_at'),
            'comments.event.homeTeam',
            'comments.event.awayTeam',
            'comments.images',
        ]);

        return (new UserResource($user))->additional([
            'meta' => 'Usuari mostrat correctament',
        ]);
    }

    /**
     * Update the specified user (resolved by ID or email).
     */
    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $user->update($request->validated());
        $user->load('role');

        return (new UserResource($user))->additional([
            'meta' => 'Usuari actualitzat correctament',
        ]);
    }

    /**
     * Remove the specified user and all dependent records preserving referential integrity.
     */
    public function destroy(DestroyUserRequest $request, User $user): JsonResponse
    {
        $deletedId = $user->id;
        $deletedEmail = $user->email;

        DB::transaction(function () use ($user): void {
            $commentIds = Comment::where('user_id', $user->id)->pluck('id');

            if ($commentIds->isNotEmpty()) {
                Image::whereIn('comment_id', $commentIds)->delete();
                Comment::where('user_id', $user->id)->delete();
            }

            $user->tokens()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->delete();
        });

        return response()->json([
            'data' => [
                'identificador' => $deletedId,
                'email' => $deletedEmail,
            ],
            'meta' => 'Usuari i totes les seves dades associades eliminats correctament',
        ], 200);
    }
}
