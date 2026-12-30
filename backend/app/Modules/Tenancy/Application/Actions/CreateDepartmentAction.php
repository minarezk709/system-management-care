<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Application\Actions;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Tenancy\Infrastructure\Models\Branch;
use App\Modules\Tenancy\Infrastructure\Models\Department;
use App\Shared\Domain\Exceptions\DomainException;
use App\Shared\Infrastructure\Outbox\OutboxEvent;
use Illuminate\Support\Facades\DB;

final class CreateDepartmentAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{branch_public_id: string, code: string, name_ar: string, name_en: string, department_type: string, is_clinical?: bool}  $data
     */
    public function execute(array $data): Department
    {
        /** @var Branch|null $branch */
        $branch = Branch::query()->where('public_id', $data['branch_public_id'])->first();
        if ($branch === null) {
            throw new DomainException('Branch not found in current tenant scope.', 'BRANCH_NOT_FOUND', 404);
        }

        return DB::transaction(function () use ($data, $branch): Department {
            /** @var Department $department */
            $department = Department::query()->create([
                'organization_id' => $branch->organization_id,
                'hospital_id' => $branch->hospital_id,
                'branch_id' => $branch->id,
                'code' => strtoupper(trim($data['code'])),
                'name_ar' => trim($data['name_ar']),
                'name_en' => trim($data['name_en']),
                'department_type' => $data['department_type'],
                'is_clinical' => $data['is_clinical'] ?? true,
                'status' => 'active',
            ]);

            OutboxEvent::record($branch->organization_id, 'tenancy.department.created', 'Department', $department->public_id, [
                'branch_public_id' => $branch->public_id,
                'code' => $department->code,
            ]);

            $this->auditLogger->record(
                domain: 'tenancy',
                action: 'department.create',
                resourceType: 'Department',
                resourceId: $department->public_id,
                afterState: $department->toArray(),
                organizationId: $branch->organization_id,
            );

            return $department;
        });
    }
}
