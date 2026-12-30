<?php

declare(strict_types=1);

use App\Modules\Tenancy\Infrastructure\Models\Organization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

test('Sprint 2 Platform: health probes, private document signed URLs, and notifications work end-to-end', function (): void {
    $this->getJson('/api/v1/health/live')->assertOk()->assertJsonPath('data.status', 'alive');
    $this->getJson('/api/v1/health/ready')->assertOk()->assertJsonPath('data.status', 'ready');

    $adminToken = $this->postJson('/api/v1/auth/login', [
        'email' => 'admin@shifa-cairo.local',
        'password' => 'ShifaAdmin@2026!',
    ])->assertOk()->json('data.token');

    auth()->forgetGuards();

    // Notifications center
    $notifRes = $this->withToken($adminToken)->getJson('/api/v1/notifications')->assertOk();
    expect($notifRes->json('data.unread_count'))->toBeGreaterThanOrEqual(1);
    $firstNotifId = $notifRes->json('data.items.0.public_id');
    $this->withToken($adminToken)->patchJson("/api/v1/notifications/{$firstNotifId}/read")->assertOk();

    // Private Document Upload + 60s Signed Download URL
    $patients = $this->withToken($adminToken)->getJson('/api/v1/patients')->assertOk()->json('data');
    $patientPublicId = $patients[0]['public_id'];

    $file = UploadedFile::fake()->createWithContent('consent-form.txt', 'Signed surgical consent synthetic test content.');
    $docRes = $this->withToken($adminToken)->post('/api/v1/documents', [
        'owner_type' => 'Patient',
        'owner_public_id' => $patientPublicId,
        'category' => 'consent',
        'file' => $file,
    ])->assertCreated();

    $docPublicId = $docRes->json('data.public_id');
    expect($docRes->json('data.version'))->toBe(1)
        ->and($docRes->json('data.sha256_checksum'))->toHaveLength(64);

    $urlRes = $this->withToken($adminToken)->getJson("/api/v1/documents/{$docPublicId}/download-url")->assertOk();
    $signedUrl = $urlRes->json('data.download_url');
    expect($signedUrl)->toContain('signature=');

    $this->get($signedUrl)->assertOk();
});

test('Phase 2 Exit Gate: Patient MPI, duplicate hard-block, controlled merge, OPD queue, EMR signed immutability, amendments, CPOE orders, and RLS isolation', function (): void {
    $adminToken = $this->postJson('/api/v1/auth/login', [
        'email' => 'admin@shifa-cairo.local',
        'password' => 'ShifaAdmin@2026!',
    ])->assertOk()->json('data.token');

    auth()->forgetGuards();

    // 1. Register new patient -> atomic MRN generated
    $p1Res = $this->withToken($adminToken)->postJson('/api/v1/patients', [
        'full_name_ar' => 'سارة علي محمد إبراهيم',
        'full_name_en' => 'Sara Ali Mohamed',
        'national_id' => '29504120109988',
        'gender' => 'female',
        'phone_primary' => '+201099887766',
        'blood_group' => 'A+',
        'emergency_contact_name' => 'علي محمد',
        'emergency_contact_phone' => '+201011223344',
    ])->assertCreated();

    $p1PublicId = $p1Res->json('data.public_id');
    expect($p1Res->json('data.mrn'))->toStartWith('SHF-');

    // 2. Duplicate National ID Hard Block (409 Conflict)
    $this->withToken($adminToken)->postJson('/api/v1/patients', [
        'full_name_ar' => 'سارة علي (مكرر)',
        'national_id' => '29504120109988',
    ])->assertStatus(409);

    // 3. Duplicate Detection API catches exact national_id & phone
    $dupCheck = $this->withToken($adminToken)->postJson('/api/v1/patients/duplicate-check', [
        'national_id' => '29504120109988',
        'full_name_ar' => 'سارة علي محمد',
    ])->assertOk();
    expect($dupCheck->json('data.exact_national_id_match'))->toBeTrue()
        ->and(count($dupCheck->json('data.candidates')))->toBeGreaterThanOrEqual(1);

    // 4. Register temporary ER/duplicate patient without National ID and perform Controlled Merge
    $p2Res = $this->withToken($adminToken)->postJson('/api/v1/patients', [
        'full_name_ar' => 'سارة علي (حالة طوارئ مؤقتة)',
        'is_anonymous' => true,
    ])->assertCreated();
    $p2PublicId = $p2Res->json('data.public_id');

    $this->withToken($adminToken)->postJson("/api/v1/patients/{$p2PublicId}/allergies", [
        'allergen_type' => 'drug',
        'substance' => 'Ibuprofen',
        'severity' => 'severe',
    ])->assertCreated();

    $mergeRes = $this->withToken($adminToken)->postJson('/api/v1/patients/merge', [
        'survivor_public_id' => $p1PublicId,
        'merged_public_id' => $p2PublicId,
        'merge_reason' => 'Confirmed same identity via National ID after ER stabilization',
    ])->assertOk();

    expect($mergeRes->json('data.summary.allergies_moved'))->toBe(1);

    // Verify merged patient record is preserved (status=merged, NOT deleted) and survivor holds allergy
    $mergedRow = DB::table('patients')->where('public_id', $p2PublicId)->first();
    expect($mergedRow->status)->toBe('merged')
        ->and($mergedRow->merged_into_patient_id)->not->toBeNull();

    // 5. OPD Walk-In Check-in -> Queue Ticket -> Call Ticket
    $clinics = $this->withToken($adminToken)->getJson('/api/v1/opd/clinics')->assertOk()->json('data');
    $clinicPublicId = $clinics[0]['public_id'];

    $apptRes = $this->withToken($adminToken)->postJson('/api/v1/opd/appointments', [
        'clinic_public_id' => $clinicPublicId,
        'patient_public_id' => $p1PublicId,
        'booking_type' => 'walk_in',
        'auto_check_in' => true,
        'chief_complaint' => 'Chest tightness and palpitations',
    ])->assertCreated();

    $apptPublicId = $apptRes->json('data.appointment.public_id');
    $ticketPublicId = $apptRes->json('data.queue_ticket.public_id');
    expect($apptRes->json('data.queue_ticket.ticket_number'))->toBe('CARD-01-001');

    $this->withToken($adminToken)->postJson("/api/v1/opd/queue/{$ticketPublicId}/call")->assertOk();

    // 6. Doctor Opens Encounter -> Vitals -> SOAP Note -> Sign -> Verify PostgreSQL Immutability -> Amendment -> ICD-10 -> CPOE Order -> Close
    $depts = $this->withToken($adminToken)->getJson('/api/v1/departments')->assertOk()->json('data');
    $deptPublicId = $depts[0]['public_id'];

    $encRes = $this->withToken($adminToken)->postJson('/api/v1/emr/encounters', [
        'patient_public_id' => $p1PublicId,
        'department_public_id' => $deptPublicId,
        'clinic_public_id' => $clinicPublicId,
        'appointment_public_id' => $apptPublicId,
        'encounter_type' => 'opd',
        'chief_complaint' => 'Chest tightness and palpitations',
    ])->assertCreated();

    $encPublicId = $encRes->json('data.public_id');
    expect($encRes->json('data.encounter_number'))->toStartWith('ENC-');

    $this->withToken($adminToken)->postJson("/api/v1/emr/encounters/{$encPublicId}/vitals", [
        'systolic_bp' => 145,
        'diastolic_bp' => 92,
        'heart_rate' => 96,
        'spo2_pct' => 98,
        'temperature_c' => 36.8,
    ])->assertCreated();

    $noteRes = $this->withToken($adminToken)->postJson("/api/v1/emr/encounters/{$encPublicId}/notes", [
        'note_type' => 'soap',
        'subjective' => 'Intermittent palpitations x 2 days.',
        'objective' => 'BP 145/92, HR 96 regular, lungs clear.',
        'assessment' => 'Uncontrolled hypertension; rule out arrhythmia.',
        'plan' => 'Order ECG, CBC, TSH, and cardiac panel.',
    ])->assertCreated();

    $notePublicId = $noteRes->json('data.public_id');
    $this->withToken($adminToken)->postJson("/api/v1/emr/notes/{$notePublicId}/sign")->assertOk()
        ->assertJsonPath('data.status', 'signed');

    // CRITICAL INVARIANT: Signed clinical note cannot be mutated or deleted in PostgreSQL!
    expect(fn () => DB::transaction(fn () => DB::statement("UPDATE clinical_notes SET assessment = 'silently altered' WHERE public_id = ?", [$notePublicId])))
        ->toThrow(QueryException::class);

    expect(fn () => DB::transaction(fn () => DB::statement('DELETE FROM clinical_notes WHERE public_id = ?', [$notePublicId])))
        ->toThrow(QueryException::class);

    // Controlled Amendment succeeds without altering original signed text
    $this->withToken($adminToken)->postJson("/api/v1/emr/notes/{$notePublicId}/amendments", [
        'amendment_reason' => 'Added family history of hypertension reported at end of visit',
        'addendum_text' => 'Mother diagnosed with essential hypertension at age 45.',
    ])->assertCreated()->assertJsonPath('data.amendment_version', 1);

    // Add ICD-10 Diagnosis & Unified CPOE Lab Order
    $this->withToken($adminToken)->postJson("/api/v1/emr/encounters/{$encPublicId}/diagnoses", [
        'icd10_code' => 'I10',
        'description_ar' => 'ارتفاع ضغط الدم الأساسي',
        'description_en' => 'Essential (primary) hypertension',
    ])->assertCreated();

    $orderRes = $this->withToken($adminToken)->postJson("/api/v1/emr/encounters/{$encPublicId}/orders", [
        'order_category' => 'lab',
        'priority' => 'urgent',
        'clinical_indication' => 'Evaluate palpitations and elevated BP',
        'items' => [
            ['item_code' => 'LAB-CBC', 'item_name_en' => 'Complete Blood Count', 'quantity' => 1],
            ['item_code' => 'LAB-TSH', 'item_name_en' => 'Thyroid Stimulating Hormone', 'quantity' => 1],
        ],
    ])->assertCreated();
    expect($orderRes->json('data.order_number'))->toStartWith('ORD-');

    // Close Visit -> publishes decoupled emr.encounter.closed event to Outbox
    $this->withToken($adminToken)->postJson("/api/v1/emr/encounters/{$encPublicId}/close")->assertOk()
        ->assertJsonPath('data.status', 'closed');

    // Verify 360° Patient View records immutable PHI access log
    $profileRes = $this->withToken($adminToken)->getJson("/api/v1/patients/{$p1PublicId}")->assertOk();
    expect(count($profileRes->json('data.patient.allergies')))->toBe(1)
        ->and(count($profileRes->json('data.diagnoses')))->toBe(1)
        ->and(count($profileRes->json('data.orders')))->toBe(1);

    expect(DB::table('phi_access_logs')->where('patient_public_id', $p1PublicId)->count())->toBeGreaterThanOrEqual(1);
    expect(DB::table('outbox_events')->where('event_type', 'orders.service_order.placed')->count())->toBeGreaterThanOrEqual(1);
    expect(DB::table('outbox_events')->where('event_type', 'emr.encounter.closed')->count())->toBeGreaterThanOrEqual(1);

    // 7. Cross-Tenant Clinical RLS Proof: Org Beta (Nile Alex) sees ZERO Alpha patients/notes even via raw SQL!
    $orgBeta = Organization::query()->where('code', 'NILE-ALEX')->firstOrFail();
    [$betaPatientsCount, $betaNotesCount] = DB::transaction(function () use ($orgBeta): array {
        DB::statement('SET LOCAL ROLE his_app');
        DB::select("SELECT set_config('app.bypass_rls', 'off', true)");
        DB::select("SELECT set_config('app.current_organization_id', ?, true)", [(string) $orgBeta->id]);

        return [
            count(DB::select('SELECT id FROM patients')),
            count(DB::select('SELECT id FROM clinical_notes')),
        ];
    });

    expect($betaPatientsCount)->toBe(0)->and($betaNotesCount)->toBe(0);
});
