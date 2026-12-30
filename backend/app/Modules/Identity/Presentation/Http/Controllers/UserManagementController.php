<?php

declare(strict_types=1);

namespace App\Modules\Identity\Presentation\Http\Controllers;

use App\Modules\Identity\Application\Actions\AssignUserScopeAction;
use App\Modules\Identity\Application\Actions\CreateUserAction;
use App\Modules\Identity\Infrastructure\Models\User;
use App\Shared\Presentation\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class UserManagementController
{
    public function index(): JsonResponse
    {
        $users = User::query()
            ->with(['roleScopes.role', 'roleScopes.hospital', 'roleScopes.branch', 'roleScopes.department'])
            ->orderBy('id')
            ->get();

        return ApiResponse::success($users);
    }

    public function store(Request $request, CreateUserAction $action): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'full_name_ar' => ['nullable', 'string', 'max:200'],
            'full_name_en' => ['nullable', 'string', 'max:200'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12'],
            'phone' => ['nullable', 'string', 'max:40'],
            'locale' => ['sometimes', 'in:ar,en'],
        ]);

        return ApiResponse::success($action->execute($validated), 201);
    }

    public function assignScope(Request $request, string $userPublicId, AssignUserScopeAction $action): JsonResponse
    {
        /** @var User|null $targetUser */
        $targetUser = User::query()->where('public_id', $userPublicId)->first();
        if ($targetUser === null) {
            return ApiResponse::problem('Not Found', 404, 'USER_NOT_FOUND', 'User not found in current tenant scope.');
        }

        $validated = $request->validate([
            'role_public_id' => ['required', 'uuid'],
            'hospital_public_id' => ['nullable', 'uuid'],
            'branch_public_id' => ['nullable', 'uuid'],
            'department_public_id' => ['nullable', 'uuid'],
            'data_scope_level' => ['sometimes', 'in:organization,hospital,branch,department,assigned_only,self_only'],
        ]);

        return ApiResponse::success($action->execute($targetUser, $validated), 201);
    }
}
