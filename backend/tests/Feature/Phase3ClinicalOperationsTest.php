<?php

declare(strict_types=1);

use App\Modules\Tenancy\Infrastructure\Models\Organization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

test('Phase 3 Exit Gate: Anonymous ER Triage, Zero Double-Allocation Beds, Transfers, 5-Rights MAR, ICU Critical Alert, WHO OR Safety Gate, Discharge & RLS Isolation', function (): void {
    $adminToken = $this->postJson('/api/v1/auth/login', [
        'email' => 'admin@shifa-cairo.local',
        'password' => 'ShifaAdmin@2026!',
    ])->assertOk()->json('data.token');

    auth()->forgetGuards();

    // 1. Anonymous ER Intake with Sepsis-3 + High NEWS2 -> ESI-2 + Outbox critical alert
    $depts = $this->withToken($adminToken)->getJson('/api/v1/departments')->assertOk()->json('data');
    $erDeptId = $depts[0]['public_id'];

    $erRes = $this->withToken($adminToken)->postJson('/api/v1/er/intake', [
        'department_public_id' => $erDeptId,
        'arrival_mode' => 'ambulance',
        'is_trauma' => true,
        'chief_complaint' => 'Unidentified febrile hypotensive patient',
        'respiratory_rate' => 26,
        'spo2_pct' => 91,
        'on_supplemental_o2' => true,
        'systolic_bp' => 92,
        'heart_rate' => 122,
        'temperature_c' => 39.3,
        'consciousness' => 'C',
    ])->assertCreated();

    $encounterPublicId = $erRes->json('data.encounter_public_id');
    expect($erRes->json('data.triage.esi_level'))->toBe(2)
        ->and($erRes->json('data.triage.sepsis_alert'))->toBeTrue()
        ->and($erRes->json('data.patient_mrn'))->toStartWith('ER-ANON-');

    expect(DB::table('outbox_events')->where('event_type', 'er.critical_alert.raised')->count())->toBeGreaterThanOrEqual(1);

    // 2. IPD Admission to Bed W3-301-A -> Double Allocation MUST Fail (409 Conflict)
    $wards = $this->withToken($adminToken)->getJson('/api/v1/ipd/wards')->assertOk()->json('data');
    $bedA = $wards[0]['beds'][0]['public_id'];
    $bedB = $wards[0]['beds'][1]['public_id'];

    $admRes = $this->withToken($adminToken)->postJson('/api/v1/ipd/admissions', [
        'encounter_public_id' => $encounterPublicId,
        'bed_public_id' => $bedA,
        'admission_source' => 'er',
        'admission_reason' => 'Sepsis management and IV antibiotics',
    ])->assertCreated();

    $admissionPublicId = $admRes->json('data.public_id');
    expect($admRes->json('data.admission_number'))->toStartWith('ADM-');

    // Attempt double-allocation on already occupied Bed A -> 409 Conflict!
    $this->withToken($adminToken)->postJson('/api/v1/ipd/admissions', [
        'encounter_public_id' => $encounterPublicId,
        'bed_public_id' => $bedA,
        'admission_source' => 'er',
    ])->assertStatus(409);

    // 3. Atomic Bed Transfer A -> B: Old Bed A becomes dirty -> cleaning -> available
    $this->withToken($adminToken)->postJson("/api/v1/ipd/admissions/{$admissionPublicId}/transfer", [
        'target_bed_public_id' => $bedB,
        'notes' => 'Step-up monitoring bay',
    ])->assertOk();

    // Invalid direct transition dirty -> available is rejected (422); must pass through cleaning!
    $this->withToken($adminToken)->patchJson("/api/v1/ipd/beds/{$bedA}/status", ['status' => 'available'])->assertStatus(422);
    $this->withToken($adminToken)->patchJson("/api/v1/ipd/beds/{$bedA}/status", ['status' => 'cleaning'])->assertOk();
    $this->withToken($adminToken)->patchJson("/api/v1/ipd/beds/{$bedA}/status", ['status' => 'available'])->assertOk();

    // 4. Nursing 5-Rights MAR Hard-Gate + Morse/Braden & I/O Fluid Balance
    $marRes = $this->withToken($adminToken)->postJson('/api/v1/nursing/mar', [
        'admission_public_id' => $admissionPublicId,
        'drug_name' => 'Ceftriaxone IV',
        'dose' => '2g',
        'route' => 'iv',
        'batch_number' => 'CEF-2026-B1',
        'scheduled_at' => now()->toIso8601String(),
    ])->assertCreated();

    $marPublicId = $marRes->json('data.public_id');

    // Incomplete 5-Rights MUST fail (422)
    $this->withToken($adminToken)->postJson("/api/v1/nursing/mar/{$marPublicId}/administer", [
        'status' => 'administered',
        'right_patient_verified' => true,
        'right_drug_verified' => true,
        'right_dose_verified' => false,
        'right_route_verified' => true,
        'right_time_verified' => true,
    ])->assertStatus(422);

    // Complete 5-Rights succeeds
    $this->withToken($adminToken)->postJson("/api/v1/nursing/mar/{$marPublicId}/administer", [
        'status' => 'administered',
        'right_patient_verified' => true,
        'right_drug_verified' => true,
        'right_dose_verified' => true,
        'right_route_verified' => true,
        'right_time_verified' => true,
    ])->assertOk()->assertJsonPath('data.status', 'administered');

    $assessRes = $this->withToken($adminToken)->postJson('/api/v1/nursing/assessments', [
        'admission_public_id' => $admissionPublicId,
        'morse_fall_score' => 60,
        'braden_pressure_score' => 11,
        'intake_ml' => 2400,
        'output_ml' => 1850,
        'shift_handover_sbar' => 'S: Sepsis patient on Ceftriaxone. B: ER admit. A: Stabilizing. R: Monitor lactate.',
    ])->assertCreated();

    expect($assessRes->json('data.fluid_balance_ml'))->toBe(550)
        ->and($assessRes->json('data.high_fall_risk'))->toBeTrue()
        ->and($assessRes->json('data.high_pressure_injury_risk'))->toBeTrue();

    // 5. ICU Monitoring -> Critical Alert on GCS <= 8
    $icuRes = $this->withToken($adminToken)->postJson('/api/v1/icu/monitoring', [
        'admission_public_id' => $admissionPublicId,
        'ventilator_mode' => 'AC-VC',
        'fio2_pct' => 85,
        'peep_cmh2o' => 10,
        'tidal_volume_ml' => 450,
        'gcs_score' => 7,
        'sofa_score' => 11,
        'infusion_drug' => 'Norepinephrine',
        'infusion_rate' => '0.15 mcg/kg/min',
    ])->assertCreated();
    expect($icuRes->json('data.critical_alert'))->toBeTrue();

    // 6. Operation Theatre WHO Surgical Safety Checklist Hard Gate
    $theatres = $this->withToken($adminToken)->getJson('/api/v1/or/theatres')->assertOk()->json('data');
    $bookingRes = $this->withToken($adminToken)->postJson('/api/v1/or/bookings', [
        'operation_theatre_public_id' => $theatres[0]['public_id'],
        'encounter_public_id' => $encounterPublicId,
        'procedure_name_ar' => 'استكشاف جراحي طارئ',
        'procedure_name_en' => 'Emergency Exploratory Laparotomy',
        'scheduled_start_at' => now()->addHour()->toIso8601String(),
        'scheduled_end_at' => now()->addHours(3)->toIso8601String(),
    ])->assertCreated();

    $bookingId = $bookingRes->json('data.public_id');

    // Start blocked before WHO Sign-In + Consent + Anesthesia
    $this->withToken($adminToken)->postJson("/api/v1/or/bookings/{$bookingId}/start")->assertStatus(422);

    $this->withToken($adminToken)->patchJson("/api/v1/or/bookings/{$bookingId}/who-checklist", [
        'anesthesia_cleared' => true,
        'surgical_consent_signed' => true,
        'who_sign_in_done' => true,
    ])->assertOk();

    $this->withToken($adminToken)->postJson("/api/v1/or/bookings/{$bookingId}/start")->assertOk()
        ->assertJsonPath('data.status', 'in_progress');

    // Complete blocked before WHO Time-Out + Sign-Out
    $this->withToken($adminToken)->postJson("/api/v1/or/bookings/{$bookingId}/complete", [
        'operation_report' => 'Procedure completed cleanly without complications.',
    ])->assertStatus(422);

    $this->withToken($adminToken)->patchJson("/api/v1/or/bookings/{$bookingId}/who-checklist", [
        'who_time_out_done' => true,
        'who_sign_out_done' => true,
        'implants_consumables' => [['code' => 'MESH-01', 'qty' => 1]],
    ])->assertOk();

    $this->withToken($adminToken)->postJson("/api/v1/or/bookings/{$bookingId}/complete", [
        'operation_report' => 'Procedure completed cleanly; sponge and instrument counts verified.',
    ])->assertOk()->assertJsonPath('data.status', 'completed');

    // 7. Discharge Patient -> computes actual LOS & marks Bed B dirty
    $dischargeRes = $this->withToken($adminToken)->postJson("/api/v1/ipd/admissions/{$admissionPublicId}/discharge", [
        'discharge_summary' => 'Patient stabilized after antibiotic course and surgical management; discharged home on oral regimen.',
        'discharge_disposition' => 'home',
    ])->assertOk();
    expect($dischargeRes->json('data.admission.status'))->toBe('discharged');

    // 8. Cross-Tenant PostgreSQL FORCE RLS isolation on Phase 3 tables
    $orgBeta = Organization::query()->where('code', 'NILE-ALEX')->firstOrFail();
    [$betaBeds, $betaAdmissions, $betaEr, $betaOr] = DB::transaction(function () use ($orgBeta): array {
        DB::statement('SET LOCAL ROLE his_app');
        DB::select("SELECT set_config('app.bypass_rls', 'off', true)");
        DB::select("SELECT set_config('app.current_organization_id', ?, true)", [(string) $orgBeta->id]);

        return [
            count(DB::select('SELECT id FROM beds')),
            count(DB::select('SELECT id FROM admissions')),
            count(DB::select('SELECT id FROM er_visits')),
            count(DB::select('SELECT id FROM surgery_bookings')),
        ];
    });

    expect($betaBeds)->toBe(0)
        ->and($betaAdmissions)->toBe(0)
        ->and($betaEr)->toBe(0)
        ->and($betaOr)->toBe(0);
});
