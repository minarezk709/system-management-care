<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Presentation\Http\Controllers;

use App\Modules\Tenancy\Application\Actions\CreateBranchAction;
use App\Modules\Tenancy\Application\Actions\CreateDepartmentAction;
use App\Modules\Tenancy\Application\Actions\CreateHospitalAction;
use App\Modules\Tenancy\Application\Actions\CreateOrganizationAction;
use App\Modules\Tenancy\Infrastructure\Models\Branch;
use App\Modules\Tenancy\Infrastructure\Models\Department;
use App\Modules\Tenancy\Infrastructure\Models\Hospital;
use App\Modules\Tenancy\Infrastructure\Models\Organization;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use App\Shared\Presentation\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TenancyController
{
    public function listOrganizations(TenantContext $context): JsonResponse
    {
        $query = Organization::query()->orderBy('id');
        if (! $context->isBypassingRls() && $context->organizationId() !== null) {
            $query->where('id', $context->organizationId());
        }

        return ApiResponse::success($query->get());
    }

    public function createOrganization(Request $request, CreateOrganizationAction $action): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:organizations,code'],
            'name_ar' => ['required', 'string', 'max:200'],
            'name_en' => ['required', 'string', 'max:200'],
            'deployment_mode' => ['sometimes', 'in:on_premise,cloud,hybrid'],
            'default_currency' => ['sometimes', 'in:EGP,SAR,AED,USD'],
            'mrn_prefix' => ['sometimes', 'string', 'max:16'],
        ]);

        return ApiResponse::success($action->execute($validated), 201);
    }

    public function listHospitals(): JsonResponse
    {
        return ApiResponse::success(Hospital::query()->with('branches.departments')->orderBy('id')->get());
    }

    public function createHospital(Request $request, CreateHospitalAction $action): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name_ar' => ['required', 'string', 'max:200'],
            'name_en' => ['required', 'string', 'max:200'],
            'license_number' => ['nullable', 'string', 'max:100'],
            'currency_code' => ['sometimes', 'in:EGP,SAR,AED,USD'],
        ]);

        return ApiResponse::success($action->execute($validated), 201);
    }

    public function listBranches(): JsonResponse
    {
        return ApiResponse::success(Branch::query()->with('hospital', 'departments')->orderBy('id')->get());
    }

    public function createBranch(Request $request, CreateBranchAction $action): JsonResponse
    {
        $validated = $request->validate([
            'hospital_public_id' => ['required', 'uuid'],
            'code' => ['required', 'string', 'max:32'],
            'name_ar' => ['required', 'string', 'max:200'],
            'name_en' => ['required', 'string', 'max:200'],
            'timezone' => ['sometimes', 'timezone'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address_ar' => ['nullable', 'string', 'max:300'],
            'address_en' => ['nullable', 'string', 'max:300'],
        ]);

        return ApiResponse::success($action->execute($validated), 201);
    }

    public function listDepartments(): JsonResponse
    {
        return ApiResponse::success(Department::query()->with('branch.hospital')->orderBy('id')->get());
    }

    public function createDepartment(Request $request, CreateDepartmentAction $action): JsonResponse
    {
        $validated = $request->validate([
            'branch_public_id' => ['required', 'uuid'],
            'code' => ['required', 'string', 'max:32'],
            'name_ar' => ['required', 'string', 'max:200'],
            'name_en' => ['required', 'string', 'max:200'],
            'department_type' => ['required', 'in:opd,ipd,er,icu,or,lab,rad,pharmacy,billing,hr,admin'],
            'is_clinical' => ['sometimes', 'boolean'],
        ]);

        return ApiResponse::success($action->execute($validated), 201);
    }
}
