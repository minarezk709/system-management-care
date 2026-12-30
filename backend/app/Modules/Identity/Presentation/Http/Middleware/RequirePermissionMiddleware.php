<?php

declare(strict_types=1);

namespace App\Modules\Identity\Presentation\Http\Middleware;

use App\Modules\Identity\Application\Services\PermissionEvaluator;
use App\Modules\Identity\Infrastructure\Models\User;
use App\Shared\Presentation\Http\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequirePermissionMiddleware
{
    public function __construct(
        private readonly PermissionEvaluator $permissionEvaluator,
    ) {}

    public function handle(Request $request, Closure $next, string $permissionKey): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return ApiResponse::problem('Unauthenticated', 401, 'UNAUTHENTICATED', 'Authentication is required.');
        }

        if (! $this->permissionEvaluator->allows($user, $permissionKey)) {
            return ApiResponse::problem(
                'Forbidden',
                403,
                'PERMISSION_DENIED',
                "Missing required permission [{$permissionKey}] for the active tenant scope."
            );
        }

        return $next($request);
    }
}
