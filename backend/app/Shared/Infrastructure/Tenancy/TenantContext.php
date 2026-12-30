<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Tenancy;

use Illuminate\Support\Facades\DB;

final class TenantContext
{
    private ?int $organizationId = null;

    private ?int $hospitalId = null;

    private ?int $branchId = null;

    private bool $bypassRls = false;

    public function set(
        ?int $organizationId,
        ?int $hospitalId = null,
        ?int $branchId = null,
        bool $bypassRls = false,
    ): void {
        $this->organizationId = $organizationId;
        $this->hospitalId = $hospitalId;
        $this->branchId = $branchId;
        $this->bypassRls = $bypassRls;

        $this->syncPostgresSessionConfig();
    }

    public function clear(): void
    {
        $this->organizationId = null;
        $this->hospitalId = null;
        $this->branchId = null;
        $this->bypassRls = false;

        $this->syncPostgresSessionConfig();
    }

    public function organizationId(): ?int
    {
        return $this->organizationId;
    }

    public function hospitalId(): ?int
    {
        return $this->hospitalId;
    }

    public function branchId(): ?int
    {
        return $this->branchId;
    }

    public function isBypassingRls(): bool
    {
        return $this->bypassRls;
    }

    /**
     * Synchronizes PostgreSQL session GUCs used by FORCE ROW LEVEL SECURITY policies.
     */
    public function syncPostgresSessionConfig(?string $connection = null): void
    {
        $conn = DB::connection($connection);
        if ($conn->getDriverName() !== 'pgsql') {
            return;
        }

        $orgValue = $this->organizationId !== null ? (string) $this->organizationId : '';
        $hospitalValue = $this->hospitalId !== null ? (string) $this->hospitalId : '';
        $bypassValue = $this->bypassRls ? 'on' : 'off';

        $conn->select("SELECT set_config('app.current_organization_id', ?, false)", [$orgValue]);
        $conn->select("SELECT set_config('app.current_hospital_id', ?, false)", [$hospitalValue]);
        $conn->select("SELECT set_config('app.bypass_rls', ?, false)", [$bypassValue]);
    }
}
