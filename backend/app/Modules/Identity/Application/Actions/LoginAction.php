<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Actions;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Identity\Domain\Services\TotpService;
use App\Modules\Identity\Infrastructure\Models\User;
use App\Shared\Domain\Exceptions\DomainException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class LoginAction
{
    private const MAX_FAILED_ATTEMPTS = 5;

    public function __construct(
        private readonly TotpService $totpService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return array{requires_mfa: bool, token: string|null, user: array<string, mixed>}
     */
    public function execute(string $email, string $password, ?string $mfaCode = null, ?string $ip = null, ?string $userAgent = null): array
    {
        $normalizedEmail = strtolower(trim($email));

        $recentFailures = DB::table('login_attempts')
            ->where('email', $normalizedEmail)
            ->where('succeeded', false)
            ->where('attempted_at', '>=', now()->subMinutes(15))
            ->count();

        if ($recentFailures >= self::MAX_FAILED_ATTEMPTS) {
            throw new DomainException('Too many failed login attempts. Account temporarily locked for 15 minutes.', 'AUTH_RATE_LIMITED', 429);
        }

        /** @var User|null $user */
        $user = User::withoutGlobalScope('tenant_organization')
            ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
            ->first();

        if ($user === null || ! Hash::check($password, (string) $user->password)) {
            $this->logAttempt($user?->organization_id, $user?->id, $normalizedEmail, false, 'INVALID_CREDENTIALS', $ip, $userAgent);
            throw new DomainException('Invalid email or password.', 'AUTH_INVALID_CREDENTIALS', 401);
        }

        if ($user->status !== 'active') {
            $this->logAttempt($user->organization_id, $user->id, $normalizedEmail, false, 'ACCOUNT_INACTIVE', $ip, $userAgent);
            throw new DomainException('User account is not active.', 'AUTH_ACCOUNT_INACTIVE', 403);
        }

        if ($user->mfa_enabled) {
            if ($mfaCode === null || trim($mfaCode) === '') {
                return [
                    'requires_mfa' => true,
                    'token' => null,
                    'user' => ['public_id' => $user->public_id, 'email' => $user->email],
                ];
            }

            $secret = $user->mfa_secret_encrypted ? Crypt::decryptString($user->mfa_secret_encrypted) : '';
            if ($secret === '' || ! $this->totpService->verifyCode($secret, $mfaCode)) {
                $this->logAttempt($user->organization_id, $user->id, $normalizedEmail, false, 'INVALID_MFA_CODE', $ip, $userAgent);
                throw new DomainException('Invalid MFA verification code.', 'AUTH_INVALID_MFA', 401);
            }
        }

        $token = $user->createToken('his-spa-session')->plainTextToken;
        $user->forceFill(['last_login_at' => now()])->save();

        $this->logAttempt($user->organization_id, $user->id, $normalizedEmail, true, null, $ip, $userAgent);

        $this->auditLogger->record(
            domain: 'identity',
            action: 'auth.login',
            resourceType: 'User',
            resourceId: $user->public_id,
            metadata: ['mfa_verified' => $user->mfa_enabled],
            organizationId: $user->organization_id,
            actorUserId: $user->id,
            actorEmail: $user->email,
        );

        return [
            'requires_mfa' => false,
            'token' => $token,
            'user' => [
                'public_id' => $user->public_id,
                'name' => $user->name,
                'full_name_ar' => $user->full_name_ar,
                'full_name_en' => $user->full_name_en,
                'email' => $user->email,
                'locale' => $user->locale,
                'is_super_admin' => $user->is_super_admin,
                'mfa_enabled' => $user->mfa_enabled,
                'organization_id' => $user->organization_id,
            ],
        ];
    }

    private function logAttempt(
        ?int $organizationId,
        ?int $userId,
        string $email,
        bool $succeeded,
        ?string $failureReason,
        ?string $ip,
        ?string $userAgent,
    ): void {
        DB::table('login_attempts')->insert([
            'organization_id' => $organizationId,
            'user_id' => $userId,
            'email' => $email,
            'ip_address' => $ip,
            'user_agent' => $userAgent ? substr($userAgent, 0, 500) : null,
            'succeeded' => $succeeded,
            'failure_reason' => $failureReason,
            'attempted_at' => now(),
        ]);
    }
}
