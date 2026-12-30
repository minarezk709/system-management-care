<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Identity\Application\Services\PermissionEvaluator;
use App\Modules\Identity\Infrastructure\Models\Role;
use App\Modules\Identity\Infrastructure\Models\User;
use App\Modules\Identity\Infrastructure\Models\UserRoleScope;
use App\Modules\Tenancy\Infrastructure\Models\Branch;
use App\Modules\Tenancy\Infrastructure\Models\Department;
use App\Modules\Tenancy\Infrastructure\Models\Hospital;
use App\Shared\Domain\Exceptions\DomainException;
use Illuminate\Support\Facades\DB;

final class AssignUserScopeAction
{
    public function __construct(
        private readonly PermissionEvaluator $permissionEvaluator,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{role_public_id: string, hospital_public_id?: string|null, branch_public_id?: string|null, department_public_id?: string|null, data_scope_level?: string}  $data
     */
    public function execute(User $targetUser, array $data): UserRoleScope
    {
        if ($targetUser->organization_id === null) {
            throw new DomainException('Cannot assign tenant role scope to user without an organization.', 'USER_ORG_MISSING', 422);
        }

        /** @var Role|null $role */
        $role = Role::query()
            ->where('public_id', $data['role_public_id'])
            ->where(function ($q) use ($targetUser): void {
                $q->whereNull('organization_id')
                    ->orWhere('organization_id', $targetUser->organization_id);
            })
            ->first();

        if ($role === null) {
            throw new DomainException('Role not found in tenant scope.', 'ROLE_NOT_FOUND', 404);
        }

        $hospitalId = null;
        if (! empty($data['hospital_public_id'])) {
            /** @var Hospital|null $hospital */
            $hospital = Hospital::query()->where('public_id', $data['hospital_public_id'])->first();
            if ($hospital === null) {
                throw new DomainException('Hospital not found in tenant scope.', 'HOSPITAL_NOT_FOUND', 404);
            }
            $hospitalId = $hospital->id;
        }

        $branchId = null;
        if (! empty($data['branch_public_id'])) {
            /** @var Branch|null $branch */
            $branch = Branch::query()->where('public_id', $data['branch_public_id'])->first();
            if ($branch === null) {
                throw new DomainException('Branch not found in tenant scope.', 'BRANCH_NOT_FOUND', 404);
            }
            $branchId = $branch->id;
            $hospitalId ??= $branch->hospital_id;
        }

        $departmentId = null;
        if (! empty($data['department_public_id'])) {
            /** @var Department|null $department */
            $department = Department::query()->where('public_id', $data['department_public_id'])->first();
            if ($department === null) {
                throw new DomainException('Department not found in tenant scope.', 'DEPARTMENT_NOT_FOUND', 404);
            }
            $departmentId = $department->id;
            $branchId ??= $department->branch_id;
            $hospitalId ??= $department->hospital_id;
        }

        return DB::transaction(function () use ($targetUser, $role, $hospitalId, $branchId, $departmentId, $data): UserRoleScope {
            /** @var UserRoleScope $scope */
            $scope = UserRoleScope::query()->create([
                'organization_id' => $targetUser->organization_id,
                'user_id' => $targetUser->id,
                'role_id' => $role->id,
                'hospital_id' => $hospitalId,
                'branch_id' => $branchId,
                'department_id' => $departmentId,
                'data_scope_level' => $data['data_scope_level'] ?? $role->default_data_scope,
            ]);

            $this->permissionEvaluator->forgetCacheForUser($targetUser->id);

            $this->auditLogger->record(
                domain: 'identity',
                action: 'user.scope_assign',
                resourceType: 'UserRoleScope',
                resourceId: (string) $scope->id,
                afterState: [
                    'user_public_id' => $targetUser->public_id,
                    'role_slug' => $role->slug,
                    'hospital_id' => $hospitalId,
                    'branch_id' => $branchId,
                    'department_id' => $departmentId,
                    'data_scope_level' => $scope->data_scope_level,
                ],
                organizationId: $targetUser->organization_id,
            );

            return $scope->load(['role', 'hospital', 'branch', 'department']);
        });
    }
}
