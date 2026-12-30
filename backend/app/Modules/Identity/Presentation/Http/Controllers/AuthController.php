<?php

declare(strict_types=1);

namespace App\Modules\Identity\Presentation\Http\Controllers;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Identity\Application\Actions\LoginAction;
use App\Modules\Identity\Application\Services\PermissionEvaluator;
use App\Modules\Identity\Domain\Services\TotpService;
use App\Modules\Identity\Infrastructure\Models\User;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use App\Shared\Presentation\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

final class AuthController
{
    public function login(Request $request, LoginAction $action): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'mfa_code' => ['nullable', 'string', 'size:6'],
        ]);

        $result = $action->execute(
            email: $validated['email'],
            password: $validated['password'],
            mfaCode: $validated['mfa_code'] ?? null,
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return ApiResponse::success($result);
    }

    public function me(Request $request, PermissionEvaluator $evaluator, TenantContext $context): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->load(['organization', 'roleScopes.role', 'roleScopes.hospital', 'roleScopes.branch', 'roleScopes.department']);

        return ApiResponse::success([
            'user' => [
                'public_id' => $user->public_id,
                'name' => $user->name,
                'full_name_ar' => $user->full_name_ar,
                'full_name_en' => $user->full_name_en,
                'email' => $user->email,
                'locale' => $user->locale,
                'status' => $user->status,
                'is_super_admin' => $user->is_super_admin,
                'mfa_enabled' => $user->mfa_enabled,
                'organization' => $user->organization,
            ],
            'scopes' => $user->roleScopes,
            'permissions' => $evaluator->effectivePermissionKeys($user, $context->hospitalId(), $context->branchId()),
        ]);
    }

    public function enrollMfa(Request $request, TotpService $totpService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $secret = $totpService->generateSecret();
        $user->forceFill(['mfa_secret_encrypted' => Crypt::encryptString($secret)])->save();

        return ApiResponse::success([
            'secret' => $secret,
            'provisioning_uri' => $totpService->provisioningUri('SystemManagementCare', $user->email, $secret),
        ]);
    }

    public function confirmMfa(Request $request, TotpService $totpService, AuditLogger $auditLogger): JsonResponse
    {
        $validated = $request->validate(['code' => ['required', 'string', 'size:6']]);
        /** @var User $user */
        $user = $request->user();
        $secret = $user->mfa_secret_encrypted ? Crypt::decryptString($user->mfa_secret_encrypted) : '';

        if ($secret === '' || ! $totpService->verifyCode($secret, $validated['code'])) {
            return ApiResponse::problem('Invalid Code', 422, 'MFA_INVALID_CODE', 'Provided TOTP code could not be verified.');
        }

        $user->forceFill(['mfa_enabled' => true])->save();
        $auditLogger->record('identity', 'mfa.enabled', 'User', $user->public_id, organizationId: $user->organization_id);

        return ApiResponse::success(['mfa_enabled' => true]);
    }

    public function logout(Request $request, AuditLogger $auditLogger): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->currentAccessToken()?->delete();
        $auditLogger->record('identity', 'auth.logout', 'User', $user->public_id, organizationId: $user->organization_id);

        return ApiResponse::success(['logged_out' => true]);
    }
}
