<?php

declare(strict_types=1);

namespace App\Modules\Patient\Presentation\Http\Controllers;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Patient\Application\Actions\MergePatientsAction;
use App\Modules\Patient\Application\Actions\RegisterPatientAction;
use App\Modules\Patient\Infrastructure\Models\Patient;
use App\Shared\Presentation\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PatientController
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Patient::query()->with('allergies')->where('status', '!=', 'merged')->orderByDesc('id');

        if ($request->filled('search')) {
            $term = trim((string) $request->string('search'));
            $query->where(function ($q) use ($term): void {
                $q->where('mrn', 'ILIKE', "%{$term}%")
                    ->orWhere('full_name_ar', 'ILIKE', "%{$term}%")
                    ->orWhere('full_name_en', 'ILIKE', "%{$term}%")
                    ->orWhere('phone_primary', 'ILIKE', "%{$term}%")
                    ->orWhere('national_id', 'ILIKE', "%{$term}%");
            });
        }

        return ApiResponse::success($query->limit(50)->get());
    }

    public function duplicateCheck(Request $request, RegisterPatientAction $action): JsonResponse
    {
        $validated = $request->validate([
            'national_id' => ['nullable', 'string', 'max:64'],
            'full_name_ar' => ['nullable', 'string', 'max:220'],
            'phone_primary' => ['nullable', 'string', 'max:40'],
            'date_of_birth' => ['nullable', 'date'],
        ]);

        return ApiResponse::success($action->detectDuplicates($validated));
    }

    public function store(Request $request, RegisterPatientAction $action): JsonResponse
    {
        $validated = $request->validate([
            'full_name_ar' => ['required', 'string', 'max:220'],
            'full_name_en' => ['nullable', 'string', 'max:220'],
            'national_id' => ['nullable', 'string', 'max:64'],
            'passport_number' => ['nullable', 'string', 'max:64'],
            'date_of_birth' => ['nullable', 'date'],
            'gender' => ['sometimes', 'in:male,female,unknown'],
            'phone_primary' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:180'],
            'address_ar' => ['nullable', 'string', 'max:300'],
            'address_en' => ['nullable', 'string', 'max:300'],
            'blood_group' => ['sometimes', 'in:A+,A-,B+,B-,AB+,AB-,O+,O-,unknown'],
            'is_anonymous' => ['sometimes', 'boolean'],
            'emergency_contact_name' => ['nullable', 'string', 'max:180'],
            'emergency_contact_relationship' => ['nullable', 'string', 'max:64'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:40'],
        ]);

        return ApiResponse::success($action->execute($validated), 201);
    }

    public function show(string $patientPublicId): JsonResponse
    {
        /** @var Patient|null $patient */
        $patient = Patient::query()->with(['contacts', 'allergies'])->where('public_id', $patientPublicId)->first();
        if ($patient === null) {
            return ApiResponse::problem('Not Found', 404, 'PATIENT_NOT_FOUND', 'Patient not found in current organization.');
        }

        $this->auditLogger->recordPhiAccess($patient->public_id, 'PatientProfile', 'view', false, $patient->organization_id);

        $encounters = DB::table('encounters')->where('patient_id', $patient->id)->orderByDesc('started_at')->limit(30)->get();
        $diagnoses = DB::table('diagnoses')->where('patient_id', $patient->id)->orderByDesc('created_at')->limit(50)->get();
        $notes = DB::table('clinical_notes')->where('patient_id', $patient->id)->orderByDesc('created_at')->limit(30)->get();
        $orders = DB::table('service_orders')->where('patient_id', $patient->id)->orderByDesc('ordered_at')->limit(30)->get();
        $documents = DB::table('stored_documents')
            ->where('owner_type', 'Patient')
            ->where('owner_public_id', $patient->public_id)
            ->orderByDesc('id')
            ->get(['public_id', 'category', 'original_filename', 'mime_type', 'version', 'created_at']);

        return ApiResponse::success([
            'patient' => $patient,
            'encounters' => $encounters,
            'diagnoses' => $diagnoses,
            'clinical_notes' => $notes,
            'orders' => $orders,
            'documents' => $documents,
        ]);
    }

    public function addAllergy(Request $request, string $patientPublicId): JsonResponse
    {
        /** @var Patient|null $patient */
        $patient = Patient::query()->where('public_id', $patientPublicId)->first();
        if ($patient === null) {
            return ApiResponse::problem('Not Found', 404, 'PATIENT_NOT_FOUND', 'Patient not found.');
        }

        $validated = $request->validate([
            'allergen_type' => ['required', 'in:drug,food,environmental,latex'],
            'substance' => ['required', 'string', 'max:180'],
            'reaction' => ['nullable', 'string', 'max:240'],
            'severity' => ['required', 'in:mild,moderate,severe,anaphylaxis'],
        ]);

        $allergy = $patient->allergies()->create([
            'organization_id' => $patient->organization_id,
            'allergen_type' => $validated['allergen_type'],
            'substance' => trim($validated['substance']),
            'reaction' => $validated['reaction'] ?? null,
            'severity' => $validated['severity'],
            'status' => 'active',
            'recorded_by_user_id' => (int) $request->user()?->getAuthIdentifier(),
        ]);

        $this->auditLogger->record('patient', 'patient.allergy_add', 'PatientAllergy', $allergy->public_id, afterState: $allergy->toArray(), organizationId: $patient->organization_id);

        return ApiResponse::success($allergy, 201);
    }

    public function merge(Request $request, MergePatientsAction $action): JsonResponse
    {
        $validated = $request->validate([
            'survivor_public_id' => ['required', 'uuid'],
            'merged_public_id' => ['required', 'uuid'],
            'merge_reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $result = $action->execute(
            $validated['survivor_public_id'],
            $validated['merged_public_id'],
            $validated['merge_reason'],
            (int) $request->user()?->getAuthIdentifier(),
        );

        return ApiResponse::success($result);
    }
}
