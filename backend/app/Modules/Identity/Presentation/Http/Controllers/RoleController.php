<?php

declare(strict_types=1);

namespace App\Modules\Identity\Presentation\Http\Controllers;

use App\Modules\Identity\Application\Actions\CreateRoleAction;
use App\Modules\Identity\Infrastructure\Models\Permission;
use App\Modules\Identity\Infrastructure\Models\Role;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use App\Shared\Presentation\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RoleController
{
    public function index(TenantContext $context): JsonResponse
    {
        $orgId = $context->organizationId();
        $roles = Role::query()
            ->with('permissions')
            ->when($orgId !== null && ! $context->isBypassingRls(), function ($query) use ($orgId): void {
                $query->where(function ($sub) use ($orgId): void {
                    $sub->whereNull('organization_id')->orWhere('organization_id', $orgId);
                });
            })
            ->orderBy('id')
            ->get();

        return ApiResponse::success($roles);
    }

    public function permissions(): JsonResponse
    {
        return ApiResponse::success(Permission::query()->orderBy('domain')->orderBy('resource')->orderBy('action')->get());
    }

    public function store(Request $request, CreateRoleAction $action): JsonResponse
    {
        $validated = $request->validate([
            'slug' => ['nullable', 'string', 'max:64'],
            'name_ar' => ['required', 'string', 'max:120'],
            'name_en' => ['required', 'string', 'max:120'],
            'default_data_scope' => ['sometimes', 'in:organization,hospital,branch,department,assigned_only,self_only'],
            'is_read_only' => ['sometimes', 'boolean'],
            'permission_keys' => ['sometimes', 'array'],
            'permission_keys.*' => ['string'],
        ]);

        return ApiResponse::success($action->execute($validated), 201);
    }

    public function syncPermissions(Request $request, string $rolePublicId, CreateRoleAction $action, TenantContext $context): JsonResponse
    {
        $validated = $request->validate([
            'permission_keys' => ['required', 'array'],
            'permission_keys.*' => ['string'],
        ]);

        /** @var Role|null $role */
        $role = Role::query()
            ->where('public_id', $rolePublicId)
            ->when($context->organizationId() !== null && ! $context->isBypassingRls(), function ($q) use ($context): void {
                $q->where('organization_id', $context->organizationId());
            })
            ->first();

        if ($role === null) {
            return ApiResponse::problem('Not Found', 404, 'ROLE_NOT_FOUND', 'Editable role not found in current tenant scope.');
        }

        return ApiResponse::success($action->syncPermissions($role, $validated['permission_keys']));
    }
}
