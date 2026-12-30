<?php

declare(strict_types=1);

namespace App\Modules\Audit\Application\Services;

use App\Modules\Audit\Infrastructure\Models\AuditLog;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AuditLogger
{
    private const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * @param  array<string, mixed>|null  $beforeState
     * @param  array<string, mixed>|null  $afterState
     * @param  array<string, mixed>|null  $metadata
     */
    public function record(
        string $domain,
        string $action,
        string $resourceType,
        ?string $resourceId = null,
        ?array $beforeState = null,
        ?array $afterState = null,
        ?array $metadata = null,
        ?int $organizationId = null,
        ?int $actorUserId = null,
        ?string $actorEmail = null,
    ): AuditLog {
        $orgId = $organizationId ?? $this->tenantContext->organizationId();
        $user = auth()->user();
        $resolvedActorId = $actorUserId ?? ($user !== null ? (int) $user->getAuthIdentifier() : null);
        $resolvedEmail = $actorEmail ?? ($user !== null && isset($user->email) ? (string) $user->email : null);

        $beforeClean = $this->redactSecrets($beforeState);
        $afterClean = $this->redactSecrets($afterState);
        $occurredAt = now()->utc();
        $publicId = Str::uuid7()->toString();

        return DB::transaction(function () use (
            $publicId,
            $orgId,
            $resolvedActorId,
            $resolvedEmail,
            $domain,
            $action,
            $resourceType,
            $resourceId,
            $beforeClean,
            $afterClean,
            $metadata,
            $occurredAt
        ): AuditLog {
            $lastQuery = AuditLog::withoutGlobalScope('tenant_organization')
                ->orderByDesc('id');

            if ($orgId !== null) {
                $lastQuery->where('organization_id', $orgId);
            } else {
                $lastQuery->whereNull('organization_id');
            }

            /** @var AuditLog|null $last */
            $last = $lastQuery->lockForUpdate()->first();
            $prevHash = $last !== null ? $last->row_hash : self::GENESIS_HASH;

            $canonicalPayload = $this->canonicalJson([
                'public_id' => $publicId,
                'organization_id' => $orgId,
                'actor_user_id' => $resolvedActorId,
                'domain' => $domain,
                'action' => $action,
                'resource_type' => $resourceType,
                'resource_id' => $resourceId,
                'before_state' => $beforeClean,
                'after_state' => $afterClean,
                'occurred_at' => $occurredAt->format('Y-m-d\TH:i:s\Z'),
            ]);

            $rowHash = hash('sha256', $prevHash.'|'.$canonicalPayload);

            return AuditLog::withoutGlobalScope('tenant_organization')->create([
                'public_id' => $publicId,
                'organization_id' => $orgId,
                'hospital_id' => $this->tenantContext->hospitalId(),
                'branch_id' => $this->tenantContext->branchId(),
                'actor_user_id' => $resolvedActorId,
                'actor_email' => $resolvedEmail,
                'domain' => $domain,
                'action' => $action,
                'resource_type' => $resourceType,
                'resource_id' => $resourceId,
                'before_state' => $beforeClean,
                'after_state' => $afterClean,
                'metadata' => $metadata,
                'ip_address' => request()->ip(),
                'user_agent' => Str::limit((string) request()->userAgent(), 500, ''),
                'prev_hash' => $prevHash,
                'row_hash' => $rowHash,
                'occurred_at' => $occurredAt,
            ]);
        });
    }

    /**
     * Verifies tamper-evident SHA-256 hash chain for an organization's audit log.
     *
     * @return array{valid: bool, checked_records: int, broken_at_id: int|null}
     */
    public function verifyChainIntegrity(?int $organizationId): array
    {
        $query = AuditLog::withoutGlobalScope('tenant_organization')->orderBy('id');
        if ($organizationId !== null) {
            $query->where('organization_id', $organizationId);
        } else {
            $query->whereNull('organization_id');
        }

        $expectedPrev = self::GENESIS_HASH;
        $checked = 0;

        /** @var AuditLog $row */
        foreach ($query->cursor() as $row) {
            $checked++;
            if ($row->prev_hash !== $expectedPrev) {
                return ['valid' => false, 'checked_records' => $checked, 'broken_at_id' => $row->id];
            }

            $canonicalPayload = $this->canonicalJson([
                'public_id' => $row->public_id,
                'organization_id' => $row->organization_id,
                'actor_user_id' => $row->actor_user_id,
                'domain' => $row->domain,
                'action' => $row->action,
                'resource_type' => $row->resource_type,
                'resource_id' => $row->resource_id,
                'before_state' => $row->before_state,
                'after_state' => $row->after_state,
                'occurred_at' => $row->occurred_at->utc()->format('Y-m-d\TH:i:s\Z'),
            ]);

            $computed = hash('sha256', $expectedPrev.'|'.$canonicalPayload);
            if (! hash_equals($computed, $row->row_hash)) {
                return ['valid' => false, 'checked_records' => $checked, 'broken_at_id' => $row->id];
            }

            $expectedPrev = $row->row_hash;
        }

        return ['valid' => true, 'checked_records' => $checked, 'broken_at_id' => null];
    }

    public function recordPhiAccess(
        string $patientPublicId,
        string $resourceType,
        string $action = 'view',
        bool $isBreakGlass = false,
        ?int $organizationId = null,
    ): void {
        $orgId = $organizationId ?? $this->tenantContext->organizationId();
        $user = auth()->user();
        if ($orgId === null || $user === null) {
            return;
        }

        DB::table('phi_access_logs')->insert([
            'public_id' => Str::uuid7()->toString(),
            'organization_id' => $orgId,
            'actor_user_id' => (int) $user->getAuthIdentifier(),
            'patient_public_id' => $patientPublicId,
            'resource_type' => $resourceType,
            'action' => $action,
            'is_break_glass' => $isBreakGlass,
            'ip_address' => request()->ip(),
            'user_agent' => Str::limit((string) request()->userAgent(), 500, ''),
            'accessed_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function canonicalJson(array $data): string
    {
        return json_encode($this->sortRecursive($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
    }

    private function sortRecursive(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        foreach ($value as $k => $v) {
            $value[$k] = $this->sortRecursive($v);
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>|null  $state
     * @return array<string, mixed>|null
     */
    private function redactSecrets(?array $state): ?array
    {
        if ($state === null) {
            return null;
        }

        $sensitiveKeys = ['password', 'password_hash', 'mfa_secret', 'mfa_secret_encrypted', 'mfa_recovery_codes_encrypted', 'token', 'secret'];
        $clean = [];

        foreach ($state as $key => $value) {
            if (in_array(strtolower((string) $key), $sensitiveKeys, true)) {
                $clean[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $clean[$key] = $this->redactSecrets($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
