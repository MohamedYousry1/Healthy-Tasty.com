<?php

use App\Shared\Http\ApiResponse;
use App\Shared\Http\BusinessException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'ability' => \App\Shared\Auth\EnsureTokenAbility::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $json = fn (Request $request) => $request->is('api/*') || $request->expectsJson();

        $exceptions->render(function (BusinessException $e, Request $request) use ($json) {
            if ($json($request)) {
                return ApiResponse::error($e->errorCode, $e->messages, $e->status, $e->field);
            }
        });

        $exceptions->render(function (ValidationException $e, Request $request) use ($json) {
            if (! $json($request)) {
                return null;
            }
            $errors = [];
            foreach ($e->errors() as $field => $messages) {
                $errors[] = [
                    'code' => 'validation_error',
                    'field' => $field,
                    'message' => ['ar' => (string) ($messages[0] ?? ''), 'en' => (string) ($messages[0] ?? '')],
                ];
            }

            return response()->json(['data' => null, 'meta' => (object) [], 'errors' => $errors], 422);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($json) {
            if ($json($request)) {
                return ApiResponse::error('unauthenticated', [
                    'ar' => 'يلزم تسجيل الدخول',
                    'en' => 'Authentication is required',
                ], 401);
            }
        });

        $exceptions->render(function (AuthorizationException $e, Request $request) use ($json) {
            if ($json($request)) {
                return ApiResponse::error('forbidden', [
                    'ar' => 'غير مسموح',
                    'en' => 'This action is forbidden',
                ], 403);
            }
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) use ($json) {
            if ($json($request)) {
                return ApiResponse::error('not_found', [
                    'ar' => 'غير موجود',
                    'en' => 'The resource was not found',
                ], 404);
            }
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($json) {
            if (! $json($request)) {
                return null;
            }
            if ($e->getStatusCode() === 429) {
                return ApiResponse::error('rate_limited', [
                    'ar' => 'تجاوزت الحد المسموح',
                    'en' => 'Too many requests',
                ], 429)->withHeaders($e->getHeaders());
            }
            if ($e->getStatusCode() === 403) {
                return ApiResponse::error('forbidden', [
                    'ar' => 'غير مسموح',
                    'en' => 'This action is forbidden',
                ], 403);
            }

            return null;
        });
    })->create();
