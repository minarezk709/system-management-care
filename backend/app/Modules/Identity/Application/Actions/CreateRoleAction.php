<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Identity\Application\Services\PermissionEvaluator;
use App\Modules\Identity\Infrastructure\Models\Permission;
use App\Modules\Identity\Infrastructure\Models\Role;
use App\Shared\Domain\Exceptions\DomainException;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CreateRoleAction
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
        private readonly PermissionEvaluator $permissionEvaluator,
    ) {}

    /**
     * @param  array{slug?: string, name_ar: string, name_en: string, default_data_scope?: string, is_read_only?: bool, permission_keys?: list<string>}  $data
     */
    public function execute(array $data): Role
    {
        $organizationId = $this->tenantContext->organizationId();
        if ($organizationId === null) {
            throw new DomainException('Active organization context is required to create a custom role.', 'TENANT_CONTEXT_MISSING', 422);
        }

        return DB::transaction(function () use ($data, $organizationId): Role {
            $slug = Str::slug($data['slug'] ?? $data['name_en'], '_');

            /** @var Role $role */
            $role = Role::query()->create([
                'organization_id' => $organizationId,
                'slug' => $slug,
                'name_ar' => trim($data['name_ar']),
                'name_en' => trim($data['name_en']),
                'default_data_scope' => $data['default_data_scope'] ?? 'branch',
                'is_system' => false,
                'is_read_only' => (bool) ($data['is_read_only'] ?? false),
            ]);

            if (! empty($data['permission_keys'])) {
                $permissionIds = Permission::query()
                    ->whereIn('key', $data['permission_keys'])
                    ->pluck('id')
                    ->all();
                $role->permissions()->sync($permissionIds);
            }

            $this->auditLogger->record(
                domain: 'identity',
                action: 'role.create',
                resourceType: 'Role',
                resourceId: $role->public_id,
                afterState: [
                    'slug' => $role->slug,
                    'permission_keys' => $data['permission_keys'] ?? [],
                ],
                organizationId: $organizationId,
            );

            return $role->load('permissions');
        });
    }

    /**
     * @param  list<string>  $permissionKeys
     */
    public function syncPermissions(Role $role, array $permissionKeys): Role
    {
        return DB::transaction(function () use ($role, $permissionKeys): Role {
            $before = $role->permissions()->pluck('key')->all();
            $permissionIds = Permission::query()->whereIn('key', $permissionKeys)->pluck('id')->all();
            $role->permissions()->sync($permissionIds);

            $userIds = DB::table('user_role_scopes')->where('role_id', $role->id)->pluck('user_id');
            foreach ($userIds as $userId) {
                $this->permissionEvaluator->forgetCacheForUser((int) $userId);
            }

            $this->auditLogger->record(
                domain: 'identity',
                action: 'role.permissions_sync',
                resourceType: 'Role',
                resourceId: $role->public_id,
                beforeState: ['permission_keys' => $before],
                afterState: ['permission_keys' => $permissionKeys],
                organizationId: $role->organization_id ?? $this->tenantContext->organizationId(),
            );

            return $role->load('permissions');
        });
    }
}
