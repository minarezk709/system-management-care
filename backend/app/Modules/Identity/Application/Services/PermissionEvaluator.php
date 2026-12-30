<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Services;

use App\Modules\Identity\Infrastructure\Models\Role;
use App\Modules\Identity\Infrastructure\Models\User;
use App\Modules\Identity\Infrastructure\Models\UserRoleScope;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;

/**
 * Dynamic, scope-aware RBAC evaluator.
 * Evaluates (User + Permission Key + Active Hospital/Branch/Department Scope) without hardcoded role checks.
 */
final class PermissionEvaluator
{
    private const WRITE_ACTIONS = ['create', 'edit', 'archive', 'approve', 'reject', 'refund', 'override', 'sign', 'close'];

    private const PHI_DOMAINS = ['patient', 'emr', 'opd', 'ipd', 'er', 'nursing', 'icu', 'or', 'lis', 'ris', 'pharmacy'];

    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function allows(
        User $user,
        string $permissionKey,
        ?int $hospitalId = null,
        ?int $branchId = null,
        ?int $departmentId = null,
    ): bool {
        if ($user->status !== 'active') {
            return false;
        }

        $parts = explode('.', $permissionKey);
        $domain = $parts[0] ?? '';
        $action = $parts[2] ?? '';

        // Super Admin: full platform/tenancy/identity/audit management, ZERO default PHI access
        if ($user->is_super_admin) {
            return ! in_array($domain, self::PHI_DOMAINS, true);
        }

        $targetHospitalId = $hospitalId ?? $this->tenantContext->hospitalId();
        $targetBranchId = $branchId ?? $this->tenantContext->branchId();

        $scopes = $this->getUserEffectiveScopes($user);

        foreach ($scopes as $scope) {
            // Read-Only Role Guard (e.g. Auditor cannot execute any write action regardless of assignment)
            if ($scope['is_read_only'] && in_array($action, self::WRITE_ACTIONS, true)) {
                continue;
            }

            if (! in_array($permissionKey, $scope['permissions'], true)) {
                continue;
            }

            // Hierarchical scope check: null on assignment means wildcard for that level
            if ($scope['hospital_id'] !== null && $targetHospitalId !== null && $scope['hospital_id'] !== $targetHospitalId) {
                continue;
            }
            if ($scope['branch_id'] !== null && $targetBranchId !== null && $scope['branch_id'] !== $targetBranchId) {
                continue;
            }
            if ($scope['department_id'] !== null && $departmentId !== null && $scope['department_id'] !== $departmentId) {
                continue;
            }

            return true;
        }

        return false;
    }

    public function canAccessContext(User $user, ?int $hospitalId, ?int $branchId): bool
    {
        if ($user->is_super_admin) {
            return true;
        }
        if ($hospitalId === null && $branchId === null) {
            return true;
        }

        foreach ($this->getUserEffectiveScopes($user) as $scope) {
            $hospitalMatches = $scope['hospital_id'] === null || $hospitalId === null || $scope['hospital_id'] === $hospitalId;
            $branchMatches = $scope['branch_id'] === null || $branchId === null || $scope['branch_id'] === $branchId;

            if ($hospitalMatches && $branchMatches) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function effectivePermissionKeys(User $user, ?int $hospitalId = null, ?int $branchId = null): array
    {
        if ($user->is_super_admin) {
            return ['*'];
        }

        $keys = [];
        foreach ($this->getUserEffectiveScopes($user) as $scope) {
            if ($scope['hospital_id'] !== null && $hospitalId !== null && $scope['hospital_id'] !== $hospitalId) {
                continue;
            }
            if ($scope['branch_id'] !== null && $branchId !== null && $scope['branch_id'] !== $branchId) {
                continue;
            }

            foreach ($scope['permissions'] as $key) {
                $parts = explode('.', $key);
                $action = $parts[2] ?? '';
                if ($scope['is_read_only'] && in_array($action, self::WRITE_ACTIONS, true)) {
                    continue;
                }
                $keys[$key] = true;
            }
        }

        return array_map(static fn (int|string $k): string => (string) $k, array_keys($keys));
    }

    public function forgetCacheForUser(int $userId): void
    {
        Cache::forget($this->cacheKey($userId));
    }

    /**
     * @return list<array{hospital_id: int|null, branch_id: int|null, department_id: int|null, data_scope_level: string, is_read_only: bool, permissions: list<string>}>
     */
    private function getUserEffectiveScopes(User $user): array
    {
        return Cache::remember($this->cacheKey($user->id), 300, function () use ($user): array {
            $rows = UserRoleScope::withoutGlobalScope('tenant_organization')
                ->where('user_id', $user->id)
                ->with(['role.permissions'])
                ->get();

            $result = [];
            /** @var UserRoleScope $row */
            foreach ($rows as $row) {
                /** @var Role|null $role */
                $role = $row->role;
                if ($role === null) {
                    continue;
                }

                $permKeys = [];
                foreach ($role->permissions as $permission) {
                    $permKeys[] = (string) $permission->key;
                }

                $result[] = [
                    'hospital_id' => $row->hospital_id,
                    'branch_id' => $row->branch_id,
                    'department_id' => $row->department_id,
                    'data_scope_level' => $row->data_scope_level,
                    'is_read_only' => (bool) $role->is_read_only,
                    'permissions' => $permKeys,
                ];
            }

            return $result;
        });
    }

    private function cacheKey(int $userId): string
    {
        return "smc:rbac:user:{$userId}:scopes";
    }
}
