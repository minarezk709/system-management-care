<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Application\Actions;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Tenancy\Infrastructure\Models\Hospital;
use App\Shared\Domain\Exceptions\DomainException;
use App\Shared\Infrastructure\Outbox\OutboxEvent;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

final class CreateHospitalAction
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{code: string, name_ar: string, name_en: string, license_number?: string|null, currency_code?: string, organization_id?: int}  $data
     */
    public function execute(array $data): Hospital
    {
        $organizationId = $data['organization_id'] ?? $this->tenantContext->organizationId();
        if ($organizationId === null) {
            throw new DomainException('Active organization context is required to create a hospital.', 'TENANT_CONTEXT_MISSING', 422);
        }

        return DB::transaction(function () use ($data, $organizationId): Hospital {
            /** @var Hospital $hospital */
            $hospital = Hospital::query()->create([
                'organization_id' => $organizationId,
                'code' => strtoupper(trim($data['code'])),
                'name_ar' => trim($data['name_ar']),
                'name_en' => trim($data['name_en']),
                'license_number' => $data['license_number'] ?? null,
                'currency_code' => strtoupper($data['currency_code'] ?? 'EGP'),
                'status' => 'active',
            ]);

            OutboxEvent::record($organizationId, 'tenancy.hospital.created', 'Hospital', $hospital->public_id, [
                'code' => $hospital->code,
            ]);

            $this->auditLogger->record(
                domain: 'tenancy',
                action: 'hospital.create',
                resourceType: 'Hospital',
                resourceId: $hospital->public_id,
                afterState: $hospital->toArray(),
                organizationId: $organizationId,
            );

            return $hospital;
        });
    }
}
