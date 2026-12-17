<?php

// [SISTEMA]

use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Custom Route Model Binding (Slide 46)
|--------------------------------------------------------------------------
*/
Route::bind('user', function (string $value) {
    return is_numeric($value)
        ? User::findOrFail($value)
        : User::where('email', mb_strtolower(urldecode($value), 'UTF-8'))->firstOrFail();
});

/*
|--------------------------------------------------------------------------
| Public Authentication Routes (Slide 58)
|--------------------------------------------------------------------------
*/
Route::post('/register', [RegisteredUserController::class, 'store']);
//1|j9t9sx4DM4olG35nXIwDUJjb87HaGNS8OfeiOGem542d7a03
Route::post('/login', [AuthenticatedSessionController::class, 'store']);

/*
|--------------------------------------------------------------------------
| Protected API Routes (Sanctum OR API-Key via MultiAuthMiddleware - Slide 82)
|--------------------------------------------------------------------------
*/
Route::middleware('MULTI-AUTH')->group(function (): void {
    Route::match(['post', 'delete'], '/logout', [AuthenticatedSessionController::class, 'destroy']);

    // Users CRUD (Slides 80 & 82)
    Route::apiResource('user', UserController::class)->only(['show'])->middleware('CheckRoleMiddleware:admin,visitant');
    Route::apiResource('user', UserController::class)->only(['index', 'update', 'destroy'])->middleware('CHECK-ROLEADMIN');

    Route::apiResource('users', UserController::class)->parameters(['users' => 'user'])->only(['show'])->middleware('CheckRoleMiddleware:admin,visitant');
    Route::apiResource('users', UserController::class)->parameters(['users' => 'user'])->only(['index', 'update', 'destroy'])->middleware('CHECK-ROLEADMIN');

    // Tournament Standings (Optional Challenge +2p)
    Route::get('/standing', [EventController::class, 'standings']);
    Route::get('/standings', [EventController::class, 'standings']);

    // Events CRUD (grouped + separated search routes before apiResource - Slides 48-49 & 82)
    Route::get('/event/find/{value}', [EventController::class, 'find']);
    Route::get('/event/id/{id}', [EventController::class, 'showById']);
    Route::get('/event/home/{team}', [EventController::class, 'showByTeamHome']);
    Route::get('/event/team-home/{team}', [EventController::class, 'showByTeamHome']);
    Route::get('/event/team/{team}', [EventController::class, 'showByTeam']);
    Route::apiResource('event', EventController::class)->only(['index', 'show', 'store']);

    Route::get('/events/find/{value}', [EventController::class, 'find']);
    Route::get('/events/id/{id}', [EventController::class, 'showById']);
    Route::get('/events/home/{team}', [EventController::class, 'showByTeamHome']);
    Route::get('/events/team-home/{team}', [EventController::class, 'showByTeamHome']);
    Route::get('/events/team/{team}', [EventController::class, 'showByTeam']);
    Route::apiResource('events', EventController::class)->only(['index', 'show', 'store']);

    Route::post('/matchdays', [EventController::class, 'store']);
});
