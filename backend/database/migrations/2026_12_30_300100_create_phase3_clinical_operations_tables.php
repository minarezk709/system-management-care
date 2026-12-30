<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Domain 10 — IPD & Bed Management (Wards, Rooms, Beds, Admissions, Bed Movements)
        Schema::create('wards', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('hospital_id')->constrained('hospitals')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name_ar', 180);
            $table->string('name_en', 180);
            $table->string('ward_type', 32)->default('general'); // general | icu | nicu | surgical | maternity | isolation
            $table->string('floor', 32)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();

            $table->unique(['branch_id', 'code']);
            $table->index(['organization_id', 'branch_id']);
        });

        Schema::create('rooms', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('ward_id')->constrained('wards')->cascadeOnDelete();
            $table->string('room_number', 32);
            $table->string('room_class', 32)->default('standard'); // standard | semi_private | private | vip | icu_bay
            $table->string('status', 20)->default('active');
            $table->timestampsTz();

            $table->unique(['ward_id', 'room_number']);
            $table->index(['organization_id', 'ward_id']);
        });

        Schema::create('beds', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('hospital_id')->constrained('hospitals')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('ward_id')->constrained('wards')->cascadeOnDelete();
            $table->foreignId('room_id')->constrained('rooms')->cascadeOnDelete();
            $table->string('bed_code', 32);
            $table->string('bed_type', 32)->default('general'); // general | icu | ventilator | pediatric | isolation
            $table->string('status', 24)->default('available'); // available | reserved | occupied | dirty | cleaning | maintenance
            $table->unsignedInteger('version')->default(1);
            $table->timestampsTz();

            $table->unique(['ward_id', 'bed_code']);
            $table->index(['organization_id', 'ward_id', 'status']);
        });

        Schema::create('admissions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('hospital_id')->constrained('hospitals')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('encounter_id')->constrained('encounters')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('attending_doctor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('current_bed_id')->nullable()->constrained('beds')->nullOnDelete();
            $table->string('admission_number', 40);
            $table->string('admission_source', 24)->default('opd'); // opd | er | transfer | elective
            $table->string('status', 24)->default('admitted'); // requested | approved | admitted | on_leave | discharged
            $table->text('admission_reason')->nullable();
            $table->text('discharge_summary')->nullable();
            $table->string('discharge_disposition', 32)->nullable(); // home | transfer | ama | deceased
            $table->timestampTz('admitted_at')->useCurrent();
            $table->timestampTz('discharged_at')->nullable();
            $table->foreignId('discharged_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['organization_id', 'admission_number']);
            $table->index(['organization_id', 'status']);
        });

        Schema::create('bed_movements', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('admission_id')->constrained('admissions')->cascadeOnDelete();
            $table->foreignId('bed_id')->constrained('beds')->restrictOnDelete();
            $table->string('movement_type', 24); // reserved | occupied | transferred_out | discharged
            $table->timestampTz('started_at')->useCurrent();
            $table->timestampTz('ended_at')->nullable();
            $table->foreignId('moved_by_user_id')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestampsTz();

            $table->index(['organization_id', 'admission_id']);
            $table->index(['bed_id', 'ended_at']);
        });

        // Domain 11 — Emergency Department (ER) & Deterministic Triage
        Schema::create('er_visits', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('hospital_id')->constrained('hospitals')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('encounter_id')->constrained('encounters')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->string('arrival_mode', 24)->default('walk_in'); // walk_in | ambulance | police | transfer
            $table->boolean('is_trauma')->default(false);
            $table->unsignedTinyInteger('esi_level')->nullable(); // 1..5
            $table->unsignedTinyInteger('news2_score')->nullable();
            $table->string('news2_risk_band', 24)->nullable(); // low | low_medium | medium | high
            $table->unsignedTinyInteger('qsofa_score')->nullable();
            $table->boolean('sepsis_alert')->default(false);
            $table->boolean('stroke_alert')->default(false);
            $table->boolean('acs_alert')->default(false);
            $table->jsonb('triage_payload')->nullable();
            $table->string('disposition', 24)->default('in_er'); // in_er | observation | admitted_ipd | admitted_icu | transferred | discharged
            $table->timestampTz('arrived_at')->useCurrent();
            $table->timestampTz('triaged_at')->nullable();
            $table->foreignId('triaged_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['organization_id', 'disposition', 'esi_level']);
        });

        // Domain 12 — Nursing & Medication Administration Record (5-Rights MAR)
        Schema::create('nursing_assessments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('admission_id')->constrained('admissions')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->unsignedTinyInteger('morse_fall_score')->nullable(); // >= 45 high fall risk
            $table->unsignedTinyInteger('braden_pressure_score')->nullable(); // <= 12 high pressure injury risk
            $table->integer('intake_ml')->default(0);
            $table->integer('output_ml')->default(0);
            $table->text('care_plan_notes')->nullable();
            $table->text('shift_handover_sbar')->nullable();
            $table->foreignId('nurse_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('assessed_at')->useCurrent();
            $table->timestampsTz();

            $table->index(['organization_id', 'admission_id']);
        });

        Schema::create('medication_admin_records', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('admission_id')->constrained('admissions')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('drug_name', 200);
            $table->string('dose', 80);
            $table->string('route', 40); // oral | iv | im | sc | inhaled | topical
            $table->string('batch_number', 64)->nullable();
            $table->timestampTz('scheduled_at');
            $table->timestampTz('administered_at')->nullable();
            $table->string('status', 24)->default('scheduled'); // scheduled | administered | held | refused | missed
            $table->boolean('right_patient_verified')->default(false);
            $table->boolean('right_drug_verified')->default(false);
            $table->boolean('right_dose_verified')->default(false);
            $table->boolean('right_route_verified')->default(false);
            $table->boolean('right_time_verified')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('administered_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['organization_id', 'admission_id', 'status']);
        });

        // Domain 13 — ICU Monitoring, Ventilator & Infusions
        Schema::create('icu_monitoring_records', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('admission_id')->constrained('admissions')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('ventilator_mode', 32)->nullable(); // AC-VC | SIMV | PSV | CPAP | room_air
            $table->decimal('fio2_pct', 5, 2)->nullable();
            $table->decimal('peep_cmh2o', 5, 2)->nullable();
            $table->unsignedSmallInteger('tidal_volume_ml')->nullable();
            $table->unsignedTinyInteger('gcs_score')->nullable(); // 3..15
            $table->unsignedTinyInteger('sofa_score')->nullable(); // 0..24
            $table->string('infusion_drug', 160)->nullable();
            $table->string('infusion_rate', 64)->nullable();
            $table->boolean('critical_alert')->default(false);
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('recorded_at')->useCurrent();

            $table->index(['organization_id', 'admission_id', 'recorded_at']);
        });

        // Domain 14 — Operation Theatre (OR) & WHO Surgical Safety Checklist Gate
        Schema::create('operation_theatres', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('hospital_id')->constrained('hospitals')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name_ar', 160);
            $table->string('name_en', 160);
            $table->string('status', 20)->default('available'); // available | in_use | cleaning | maintenance
            $table->timestampsTz();

            $table->unique(['branch_id', 'code']);
        });

        Schema::create('surgery_bookings', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('hospital_id')->constrained('hospitals')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('operation_theatre_id')->constrained('operation_theatres')->restrictOnDelete();
            $table->foreignId('encounter_id')->constrained('encounters')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('lead_surgeon_id')->constrained('users')->restrictOnDelete();
            $table->string('booking_number', 40);
            $table->string('procedure_name_ar', 220);
            $table->string('procedure_name_en', 220);
            $table->timestampTz('scheduled_start_at');
            $table->timestampTz('scheduled_end_at');
            $table->string('status', 24)->default('scheduled'); // scheduled | preop_ready | in_progress | recovery | completed | cancelled | postponed
            $table->boolean('anesthesia_cleared')->default(false);
            $table->boolean('surgical_consent_signed')->default(false);
            $table->boolean('who_sign_in_done')->default(false);
            $table->boolean('who_time_out_done')->default(false);
            $table->boolean('who_sign_out_done')->default(false);
            $table->jsonb('implants_consumables')->nullable();
            $table->text('operation_report')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();

            $table->unique(['organization_id', 'booking_number']);
            $table->index(['organization_id', 'operation_theatre_id', 'scheduled_start_at'], 'idx_or_schedule');
        });

        if (DB::getDriverName() === 'pgsql') {
            // HARD INVARIANT: Zero Double-Allocation of any bed at PostgreSQL index level!
            DB::unprepared("
                CREATE UNIQUE INDEX uq_bed_single_active_allocation
                ON bed_movements (bed_id)
                WHERE ended_at IS NULL AND movement_type IN ('reserved', 'occupied');
            ");

            $rlsTables = [
                'wards',
                'rooms',
                'beds',
                'admissions',
                'bed_movements',
                'er_visits',
                'nursing_assessments',
                'medication_admin_records',
                'icu_monitoring_records',
                'operation_theatres',
                'surgery_bookings',
            ];

            foreach ($rlsTables as $table) {
                DB::unprepared("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY;");
                DB::unprepared("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY;");
                DB::unprepared("
                    CREATE POLICY tenant_isolation_{$table} ON {$table}
                    USING (
                        current_setting('app.bypass_rls', true) = 'on'
                        OR organization_id = NULLIF(current_setting('app.current_organization_id', true), '')::BIGINT
                    )
                    WITH CHECK (
                        current_setting('app.bypass_rls', true) = 'on'
                        OR organization_id = NULLIF(current_setting('app.current_organization_id', true), '')::BIGINT
                    );
                ");
            }

            DB::unprepared('GRANT SELECT, INSERT, UPDATE, DELETE ON wards, rooms, beds, admissions, bed_movements, er_visits, nursing_assessments, medication_admin_records, icu_monitoring_records, operation_theatres, surgery_bookings TO his_app;');
            DB::unprepared('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO his_app;');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('surgery_bookings');
        Schema::dropIfExists('operation_theatres');
        Schema::dropIfExists('icu_monitoring_records');
        Schema::dropIfExists('medication_admin_records');
        Schema::dropIfExists('nursing_assessments');
        Schema::dropIfExists('er_visits');
        Schema::dropIfExists('bed_movements');
        Schema::dropIfExists('admissions');
        Schema::dropIfExists('beds');
        Schema::dropIfExists('rooms');
        Schema::dropIfExists('wards');
    }
};
