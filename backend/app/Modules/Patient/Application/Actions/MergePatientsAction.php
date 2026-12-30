<?php

declare(strict_types=1);

namespace App\Modules\Patient\Application\Actions;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Patient\Infrastructure\Models\Patient;
use App\Shared\Domain\Exceptions\DomainException;
use App\Shared\Infrastructure\Outbox\OutboxEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Controlled Patient Merge preserving 100% of historical clinical records without deleting either patient row.
 */
final class MergePatientsAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(string $survivorPublicId, string $mergedPublicId, string $reason, int $actorUserId): array
    {
        if ($survivorPublicId === $mergedPublicId) {
            throw new DomainException('Survivor and merged patient cannot be the same record.', 'PATIENT_MERGE_SELF', 422);
        }

        /** @var Patient|null $survivor */
        $survivor = Patient::query()->where('public_id', $survivorPublicId)->where('status', '!=', 'merged')->first();
        /** @var Patient|null $merged */
        $merged = Patient::query()->where('public_id', $mergedPublicId)->where('status', '!=', 'merged')->first();

        if ($survivor === null || $merged === null) {
            throw new DomainException('Both active patient records must exist in the current organization.', 'PATIENT_NOT_FOUND', 404);
        }

        return DB::transaction(function () use ($survivor, $merged, $reason, $actorUserId): array {
            $summary = [
                'contacts_moved' => DB::table('patient_contacts')->where('patient_id', $merged->id)->update(['patient_id' => $survivor->id]),
                'allergies_moved' => DB::table('patient_allergies')->where('patient_id', $merged->id)->update(['patient_id' => $survivor->id]),
                'appointments_moved' => DB::table('appointments')->where('patient_id', $merged->id)->update(['patient_id' => $survivor->id]),
                'queue_tickets_moved' => DB::table('queue_tickets')->where('patient_id', $merged->id)->update(['patient_id' => $survivor->id]),
                'encounters_moved' => DB::table('encounters')->where('patient_id', $merged->id)->update(['patient_id' => $survivor->id]),
                'vitals_moved' => DB::table('vital_signs')->where('patient_id', $merged->id)->update(['patient_id' => $survivor->id]),
                'notes_moved' => DB::table('clinical_notes')->where('patient_id', $merged->id)->update(['patient_id' => $survivor->id]),
                'diagnoses_moved' => DB::table('diagnoses')->where('patient_id', $merged->id)->update(['patient_id' => $survivor->id]),
                'orders_moved' => DB::table('service_orders')->where('patient_id', $merged->id)->update(['patient_id' => $survivor->id]),
            ];

            $merged->forceFill([
                'status' => 'merged',
                'merged_into_patient_id' => $survivor->id,
            ])->save();

            $mergePublicId = Str::uuid7()->toString();
            DB::table('patient_merge_records')->insert([
                'public_id' => $mergePublicId,
                'organization_id' => $survivor->organization_id,
                'survivor_patient_id' => $survivor->id,
                'merged_patient_id' => $merged->id,
                'merge_reason' => trim($reason),
                'reassigned_summary' => json_encode($summary),
                'merged_by_user_id' => $actorUserId,
                'merged_at' => now(),
            ]);

            OutboxEvent::record($survivor->organization_id, 'patient.merged', 'Patient', $survivor->public_id, [
                'merged_mrn' => $merged->mrn,
                'survivor_mrn' => $survivor->mrn,
                'summary' => $summary,
            ]);

            $this->auditLogger->record(
                domain: 'patient',
                action: 'patient.merge',
                resourceType: 'Patient',
                resourceId: $survivor->public_id,
                beforeState: ['merged_patient_mrn' => $merged->mrn],
                afterState: ['survivor_mrn' => $survivor->mrn, 'summary' => $summary, 'reason' => $reason],
                organizationId: $survivor->organization_id,
            );

            return [
                'merge_public_id' => $mergePublicId,
                'survivor_mrn' => $survivor->mrn,
                'merged_mrn' => $merged->mrn,
                'summary' => $summary,
            ];
        });
    }
}
