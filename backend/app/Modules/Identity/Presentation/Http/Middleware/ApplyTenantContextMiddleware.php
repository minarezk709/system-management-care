<?php

declare(strict_types=1);

namespace App\Modules\Identity\Presentation\Http\Middleware;

use App\Modules\Identity\Application\Services\PermissionEvaluator;
use App\Modules\Identity\Infrastructure\Models\User;
use App\Modules\Tenancy\Infrastructure\Models\Branch;
use App\Modules\Tenancy\Infrastructure\Models\Hospital;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use App\Shared\Presentation\Http\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves authenticated user's TenantContext, validates X-Hospital-Id / X-Branch-Id headers
 * against assigned scopes, and activates PostgreSQL FORCE RLS session variables.
 */
final class ApplyTenantContextMiddleware
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly PermissionEvaluator $permissionEvaluator,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return $next($request);
        }

        if ($user->is_super_admin) {
            $orgHeader = $request->header('X-Organization-Id');
            $this->tenantContext->set(
                organizationId: is_numeric($orgHeader) ? (int) $orgHeader : $user->organization_id,
                bypassRls: $orgHeader === null,
            );

            return $next($request);
        }

        if ($user->organization_id === null) {
            return ApiResponse::problem('Tenant Required', 403, 'TENANT_REQUIRED', 'User is not bound to an organization.');
        }

        // First set organization context so Hospital/Branch lookups respect tenant isolation
        $this->tenantContext->set(organizationId: $user->organization_id, bypassRls: false);

        $hospitalId = null;
        $hospitalHeader = $request->header('X-Hospital-Id');
        if (is_string($hospitalHeader) && $hospitalHeader !== '') {
            /** @var Hospital|null $hospital */
            $hospital = Hospital::query()->where('public_id', $hospitalHeader)->first();
            if ($hospital === null) {
                return ApiResponse::problem('Invalid Hospital Context', 403, 'HOSPITAL_SCOPE_FORBIDDEN', 'Requested hospital is outside your organization.');
            }
            $hospitalId = $hospital->id;
        }

        $branchId = null;
        $branchHeader = $request->header('X-Branch-Id');
        if (is_string($branchHeader) && $branchHeader !== '') {
            /** @var Branch|null $branch */
            $branch = Branch::query()->where('public_id', $branchHeader)->first();
            if ($branch === null) {
                return ApiResponse::problem('Invalid Branch Context', 403, 'BRANCH_SCOPE_FORBIDDEN', 'Requested branch is outside your organization.');
            }
            $branchId = $branch->id;
            $hospitalId ??= $branch->hospital_id;
        }

        if (! $this->permissionEvaluator->canAccessContext($user, $hospitalId, $branchId)) {
            return ApiResponse::problem('Scope Access Denied', 403, 'SCOPE_ACCESS_DENIED', 'You do not have permission to operate in the requested hospital or branch.');
        }

        $this->tenantContext->set(
            organizationId: $user->organization_id,
            hospitalId: $hospitalId,
            branchId: $branchId,
            bypassRls: false,
        );

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->tenantContext->clear();
    }
}
