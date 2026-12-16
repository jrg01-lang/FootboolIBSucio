<?php

// [SISTEMA]

use App\Http\Middleware\ApiKeyMiddleware;
use App\Http\Middleware\CheckRoleAdminMiddleware;
use App\Http\Middleware\CheckRoleMiddleware;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\MultiAuthMiddleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'verified' => EnsureEmailIsVerified::class,
            'API-KEY' => ApiKeyMiddleware::class,
            'CHECK-ROLEADMIN' => CheckRoleAdminMiddleware::class,
            'CheckRoleAdminMiddleware' => CheckRoleAdminMiddleware::class,
            'CHECK-ROLE' => CheckRoleMiddleware::class,
            'CheckRoleMiddleware' => CheckRoleMiddleware::class,
            'MULTI-AUTH' => MultiAuthMiddleware::class,
            'MultiAuthMiddleware' => MultiAuthMiddleware::class,
        ]);

        $middleware->api('throttle:api');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'No hem trobat elements.',
                ], 404);
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'No estàs autenticat.',
                ], 401);
            }
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors' => $e->errors(),
                ], 422);
            }
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*')) {
                $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;

                return response()->json([
                    'message' => 'S\'ha produït un error: '.$e->getMessage(),
                ], $status);
            }
        });
    })->create();
