<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Identity\Application\Services\PermissionEvaluator;
use App\Modules\Identity\Infrastructure\Models\User;
use App\Shared\Domain\Exceptions\DomainException;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class CreateUserAction
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
        private readonly PermissionEvaluator $permissionEvaluator,
    ) {}

    /**
     * @param  array{name: string, full_name_ar?: string|null, full_name_en?: string|null, email: string, password: string, phone?: string|null, locale?: string, organization_id?: int}  $data
     */
    public function execute(array $data): User
    {
        $organizationId = $data['organization_id'] ?? $this->tenantContext->organizationId();
        if ($organizationId === null) {
            throw new DomainException('Active organization context is required to create a user.', 'TENANT_CONTEXT_MISSING', 422);
        }

        return DB::transaction(function () use ($data, $organizationId): User {
            /** @var User $user */
            $user = User::query()->create([
                'organization_id' => $organizationId,
                'name' => trim($data['name']),
                'full_name_ar' => $data['full_name_ar'] ?? trim($data['name']),
                'full_name_en' => $data['full_name_en'] ?? trim($data['name']),
                'email' => strtolower(trim($data['email'])),
                'phone' => $data['phone'] ?? null,
                'locale' => $data['locale'] ?? 'ar',
                'status' => 'active',
                'is_super_admin' => false,
                'password' => Hash::make($data['password']),
            ]);

            $this->permissionEvaluator->forgetCacheForUser($user->id);

            $this->auditLogger->record(
                domain: 'identity',
                action: 'user.create',
                resourceType: 'User',
                resourceId: $user->public_id,
                afterState: [
                    'public_id' => $user->public_id,
                    'email' => $user->email,
                    'organization_id' => $user->organization_id,
                    'status' => $user->status,
                ],
                organizationId: $organizationId,
            );

            return $user;
        });
    }
}
