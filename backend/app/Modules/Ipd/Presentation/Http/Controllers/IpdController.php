<?php

declare(strict_types=1);

namespace App\Modules\Ipd\Presentation\Http\Controllers;

use App\Modules\Ipd\Application\Actions\IpdBedWorkflowAction;
use App\Modules\Ipd\Infrastructure\Models\Admission;
use App\Modules\Ipd\Infrastructure\Models\Bed;
use App\Modules\Ipd\Infrastructure\Models\Ward;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use App\Shared\Presentation\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class IpdController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function wardBoard(): JsonResponse
    {
        $wards = Ward::query()->with('beds')->orderBy('id')->get();

        return ApiResponse::success($wards);
    }

    public function listAdmissions(): JsonResponse
    {
        $orgId = $this->tenantContext->organizationId();
        $rows = DB::table('admissions as a')
            ->join('patients as p', 'p.id', '=', 'a.patient_id')
            ->leftJoin('beds as b', 'b.id', '=', 'a.current_bed_id')
            ->where('a.organization_id', $orgId)
            ->orderByDesc('a.admitted_at')
            ->limit(100)
            ->get([
                'a.public_id',
                'a.admission_number',
                'a.admission_source',
                'a.status',
                'a.admitted_at',
                'a.discharged_at',
                'p.public_id as patient_public_id',
                'p.mrn as patient_mrn',
                'p.full_name_ar as patient_name_ar',
                'p.full_name_en as patient_name_en',
                'b.public_id as bed_public_id',
                'b.bed_code',
            ]);

        return ApiResponse::success($rows);
    }

    public function admit(Request $request, IpdBedWorkflowAction $action): JsonResponse
    {
        $validated = $request->validate([
            'encounter_public_id' => ['required', 'uuid'],
            'bed_public_id' => ['required', 'uuid'],
            'admission_source' => ['sometimes', 'in:opd,er,transfer,elective'],
            'admission_reason' => ['nullable', 'string', 'max:500'],
        ]);

        return ApiResponse::success($action->admitPatient($validated, (int) $request->user()?->getAuthIdentifier()), 201);
    }

    public function transferBed(Request $request, string $admissionPublicId, IpdBedWorkflowAction $action): JsonResponse
    {
        /** @var Admission|null $admission */
        $admission = Admission::query()->where('public_id', $admissionPublicId)->first();
        if ($admission === null) {
            return ApiResponse::problem('Not Found', 404, 'ADMISSION_NOT_FOUND', 'Admission not found.');
        }

        $validated = $request->validate([
            'target_bed_public_id' => ['required', 'uuid'],
            'notes' => ['nullable', 'string', 'max:300'],
        ]);

        return ApiResponse::success($action->transferBed(
            $admission,
            $validated['target_bed_public_id'],
            (int) $request->user()?->getAuthIdentifier(),
            $validated['notes'] ?? null,
        ));
    }

    public function discharge(Request $request, string $admissionPublicId, IpdBedWorkflowAction $action): JsonResponse
    {
        /** @var Admission|null $admission */
        $admission = Admission::query()->where('public_id', $admissionPublicId)->first();
        if ($admission === null) {
            return ApiResponse::problem('Not Found', 404, 'ADMISSION_NOT_FOUND', 'Admission not found.');
        }

        $validated = $request->validate([
            'discharge_summary' => ['required', 'string', 'min:10'],
            'discharge_disposition' => ['required', 'in:home,transfer,ama,deceased'],
        ]);

        return ApiResponse::success($action->dischargePatient(
            $admission,
            $validated['discharge_summary'],
            $validated['discharge_disposition'],
            (int) $request->user()?->getAuthIdentifier(),
        ));
    }

    public function transitionBed(Request $request, string $bedPublicId, IpdBedWorkflowAction $action): JsonResponse
    {
        /** @var Bed|null $bed */
        $bed = Bed::query()->where('public_id', $bedPublicId)->first();
        if ($bed === null) {
            return ApiResponse::problem('Not Found', 404, 'BED_NOT_FOUND', 'Bed not found.');
        }

        $validated = $request->validate([
            'status' => ['required', 'in:available,reserved,cleaning,maintenance,dirty'],
        ]);

        return ApiResponse::success($action->transitionBedStatus($bed, $validated['status']));
    }
}
