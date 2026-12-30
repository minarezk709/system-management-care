<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Application\Actions;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Tenancy\Infrastructure\Models\Branch;
use App\Modules\Tenancy\Infrastructure\Models\Hospital;
use App\Shared\Domain\Exceptions\DomainException;
use App\Shared\Infrastructure\Outbox\OutboxEvent;
use Illuminate\Support\Facades\DB;

final class CreateBranchAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{hospital_public_id: string, code: string, name_ar: string, name_en: string, timezone?: string, phone?: string|null, address_ar?: string|null, address_en?: string|null}  $data
     */
    public function execute(array $data): Branch
    {
        /** @var Hospital|null $hospital */
        $hospital = Hospital::query()->where('public_id', $data['hospital_public_id'])->first();
        if ($hospital === null) {
            throw new DomainException('Hospital not found in current tenant scope.', 'HOSPITAL_NOT_FOUND', 404);
        }

        return DB::transaction(function () use ($data, $hospital): Branch {
            /** @var Branch $branch */
            $branch = Branch::query()->create([
                'organization_id' => $hospital->organization_id,
                'hospital_id' => $hospital->id,
                'code' => strtoupper(trim($data['code'])),
                'name_ar' => trim($data['name_ar']),
                'name_en' => trim($data['name_en']),
                'timezone' => $data['timezone'] ?? 'Africa/Cairo',
                'phone' => $data['phone'] ?? null,
                'address_ar' => $data['address_ar'] ?? null,
                'address_en' => $data['address_en'] ?? null,
                'status' => 'active',
            ]);

            OutboxEvent::record($hospital->organization_id, 'tenancy.branch.created', 'Branch', $branch->public_id, [
                'hospital_public_id' => $hospital->public_id,
                'code' => $branch->code,
            ]);

            $this->auditLogger->record(
                domain: 'tenancy',
                action: 'branch.create',
                resourceType: 'Branch',
                resourceId: $branch->public_id,
                afterState: $branch->toArray(),
                organizationId: $hospital->organization_id,
            );

            return $branch;
        });
    }
}
