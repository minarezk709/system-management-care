<?php

declare(strict_types=1);

use App\Modules\Identity\Presentation\Http\Middleware\ApplyTenantContextMiddleware;
use App\Modules\Identity\Presentation\Http\Middleware\RequirePermissionMiddleware;
use App\Shared\Domain\Exceptions\DomainException;
use App\Shared\Presentation\Http\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant.context' => ApplyTenantContextMiddleware::class,
            'permission' => RequirePermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (DomainException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::problem('Domain Rule Violation', $e->httpStatus, $e->errorCode, $e->getMessage());
            }

            return null;
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::problem('Validation Failed', 422, 'VALIDATION_ERROR', $e->getMessage(), $e->errors());
            }

            return null;
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::problem('Unauthenticated', 401, 'UNAUTHENTICATED', 'Authentication is required.');
            }

            return null;
        });
    })->create();
