<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Application\Actions;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Tenancy\Infrastructure\Models\Organization;
use App\Shared\Infrastructure\Outbox\OutboxEvent;
use Illuminate\Support\Facades\DB;

final class CreateOrganizationAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{code: string, name_ar: string, name_en: string, deployment_mode?: string, default_currency?: string, mrn_prefix?: string}  $data
     */
    public function execute(array $data): Organization
    {
        return DB::transaction(function () use ($data): Organization {
            /** @var Organization $org */
            $org = Organization::query()->create([
                'code' => strtoupper(trim($data['code'])),
                'name_ar' => trim($data['name_ar']),
                'name_en' => trim($data['name_en']),
                'deployment_mode' => $data['deployment_mode'] ?? 'hybrid',
                'default_currency' => strtoupper($data['default_currency'] ?? 'EGP'),
                'mrn_prefix' => strtoupper($data['mrn_prefix'] ?? 'MRN'),
                'status' => 'active',
            ]);

            OutboxEvent::record($org->id, 'tenancy.organization.created', 'Organization', $org->public_id, [
                'code' => $org->code,
                'deployment_mode' => $org->deployment_mode,
            ]);

            $this->auditLogger->record(
                domain: 'tenancy',
                action: 'organization.create',
                resourceType: 'Organization',
                resourceId: $org->public_id,
                afterState: $org->toArray(),
                organizationId: $org->id,
            );

            return $org;
        });
    }
}
