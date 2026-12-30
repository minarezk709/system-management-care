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
        // Domain 07 — OPD Clinics, Appointments & Queue Management
        Schema::create('clinics', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('hospital_id')->constrained('hospitals')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name_ar', 180);
            $table->string('name_en', 180);
            $table->string('specialty', 100);
            $table->string('status', 20)->default('active');
            $table->timestampsTz();

            $table->unique(['branch_id', 'code']);
            $table->index(['organization_id', 'hospital_id', 'branch_id']);
        });

        Schema::create('appointments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('hospital_id')->constrained('hospitals')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('doctor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('booking_type', 20)->default('scheduled'); // scheduled | walk_in | follow_up
            $table->timestampTz('scheduled_at');
            $table->string('status', 24)->default('booked'); // booked | checked_in | in_consultation | completed | cancelled | no_show
            $table->text('chief_complaint')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->index(['organization_id', 'branch_id', 'scheduled_at']);
            $table->index(['organization_id', 'patient_id']);
        });

        Schema::create('queue_tickets', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('clinic_id')->constrained('clinics')->restrictOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->string('ticket_number', 24);
            $table->unsignedSmallInteger('priority')->default(3); // 1=urgent, 2=priority, 3=normal
            $table->string('status', 24)->default('waiting'); // waiting | called | in_service | completed | skipped
            $table->timestampTz('checked_in_at')->useCurrent();
            $table->timestampTz('called_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();

            $table->index(['organization_id', 'clinic_id', 'status']);
        });

        // Domain 08 — EMR (Encounters, Vitals, Immutable Clinical Notes, Amendments, ICD-10 Diagnoses)
        Schema::create('encounters', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('hospital_id')->constrained('hospitals')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('clinic_id')->nullable()->constrained('clinics')->nullOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('attending_doctor_id')->constrained('users')->restrictOnDelete();
            $table->string('encounter_number', 40);
            $table->string('encounter_type', 20)->default('opd'); // opd | ipd | er | day_case
            $table->string('status', 24)->default('open'); // open | in_progress | closed
            $table->text('chief_complaint')->nullable();
            $table->timestampTz('started_at')->useCurrent();
            $table->timestampTz('closed_at')->nullable();
            $table->foreignId('closed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['organization_id', 'encounter_number']);
            $table->index(['organization_id', 'patient_id', 'started_at']);
        });

        Schema::create('vital_signs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('encounter_id')->constrained('encounters')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->unsignedSmallInteger('systolic_bp')->nullable();
            $table->unsignedSmallInteger('diastolic_bp')->nullable();
            $table->unsignedSmallInteger('heart_rate')->nullable();
            $table->unsignedSmallInteger('respiratory_rate')->nullable();
            $table->decimal('temperature_c', 4, 1)->nullable();
            $table->unsignedTinyInteger('spo2_pct')->nullable();
            $table->decimal('weight_kg', 6, 2)->nullable();
            $table->decimal('height_cm', 5, 1)->nullable();
            $table->unsignedTinyInteger('pain_score')->nullable();
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('recorded_at')->useCurrent();

            $table->index(['organization_id', 'encounter_id', 'recorded_at']);
        });

        Schema::create('clinical_notes', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('encounter_id')->constrained('encounters')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('note_type', 32)->default('soap'); // soap | progress | consultation | discharge
            $table->text('subjective')->nullable();
            $table->text('objective')->nullable();
            $table->text('assessment')->nullable();
            $table->text('plan')->nullable();
            $table->string('status', 20)->default('draft'); // draft | signed | amended
            $table->foreignId('author_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('signed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('signed_at')->nullable();
            $table->timestampsTz();

            $table->index(['organization_id', 'encounter_id']);
            $table->index(['organization_id', 'patient_id']);
        });

        Schema::create('clinical_amendments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('clinical_note_id')->constrained('clinical_notes')->restrictOnDelete();
            $table->unsignedInteger('amendment_version');
            $table->text('amendment_reason');
            $table->text('addendum_text');
            $table->foreignId('amended_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('amended_at')->useCurrent();

            $table->unique(['clinical_note_id', 'amendment_version']);
            $table->index(['organization_id', 'clinical_note_id']);
        });

        Schema::create('diagnoses', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('encounter_id')->constrained('encounters')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('icd10_code', 16);
            $table->string('description_ar', 240)->nullable();
            $table->string('description_en', 240);
            $table->string('diagnosis_type', 24)->default('primary'); // primary | secondary | differential | rule_out
            $table->string('clinical_status', 24)->default('confirmed'); // working | confirmed | resolved
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->index(['organization_id', 'patient_id']);
            $table->index(['organization_id', 'icd10_code']);
        });

        // Domain 09 — Unified CPOE Service Orders (Lab / Radiology / Pharmacy / Procedures)
        Schema::create('service_orders', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('hospital_id')->constrained('hospitals')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('encounter_id')->constrained('encounters')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('order_number', 40);
            $table->string('order_category', 24); // lab | radiology | pharmacy | procedure
            $table->string('priority', 20)->default('routine'); // stat | urgent | routine
            $table->string('status', 24)->default('placed'); // placed | accepted | in_progress | completed | cancelled
            $table->text('clinical_indication')->nullable();
            $table->foreignId('ordered_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('ordered_at')->useCurrent();
            $table->timestampsTz();

            $table->unique(['organization_id', 'order_number']);
            $table->index(['organization_id', 'encounter_id', 'order_category']);
        });

        Schema::create('service_order_items', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('service_order_id')->constrained('service_orders')->cascadeOnDelete();
            $table->string('item_code', 48);
            $table->string('item_name_ar', 200)->nullable();
            $table->string('item_name_en', 200);
            $table->decimal('quantity', 12, 4)->default(1);
            $table->string('dosage_instructions', 240)->nullable();
            $table->string('status', 24)->default('placed');
            $table->timestampsTz();

            $table->index(['organization_id', 'service_order_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            // Clinical Immutability Guard: Signed clinical_notes cannot be overwritten or deleted;
            // only status transition signed -> amended is permitted when clinical body is unchanged.
            DB::unprepared("
                CREATE OR REPLACE FUNCTION prevent_signed_clinical_note_mutation() RETURNS TRIGGER AS $$
                BEGIN
                    IF TG_OP = 'DELETE' THEN
                        IF OLD.status IN ('signed', 'amended') THEN
                            RAISE EXCEPTION 'Signed clinical note % cannot be deleted.', OLD.id;
                        END IF;
                        RETURN OLD;
                    END IF;

                    IF OLD.status IN ('signed', 'amended') THEN
                        IF NEW.subjective IS DISTINCT FROM OLD.subjective
                            OR NEW.objective IS DISTINCT FROM OLD.objective
                            OR NEW.assessment IS DISTINCT FROM OLD.assessment
                            OR NEW.plan IS DISTINCT FROM OLD.plan
                            OR NEW.signed_by_user_id IS DISTINCT FROM OLD.signed_by_user_id
                            OR NEW.signed_at IS DISTINCT FROM OLD.signed_at
                        THEN
                            RAISE EXCEPTION 'Signed clinical note % is immutable; create a clinical_amendments record instead.', OLD.id;
                        END IF;
                    END IF;

                    RETURN NEW;
                END;
                $$ LANGUAGE plpgsql;
            ");

            DB::unprepared('
                CREATE TRIGGER trg_immutable_clinical_notes
                BEFORE UPDATE OR DELETE ON clinical_notes
                FOR EACH ROW EXECUTE FUNCTION prevent_signed_clinical_note_mutation();
            ');

            $rlsTables = [
                'clinics',
                'appointments',
                'queue_tickets',
                'encounters',
                'vital_signs',
                'clinical_notes',
                'clinical_amendments',
                'diagnoses',
                'service_orders',
                'service_order_items',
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

            DB::unprepared('GRANT SELECT, INSERT, UPDATE, DELETE ON clinics, appointments, queue_tickets, encounters, vital_signs, clinical_notes, clinical_amendments, diagnoses, service_orders, service_order_items TO his_app;');
            DB::unprepared('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO his_app;');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_immutable_clinical_notes ON clinical_notes;');
            DB::unprepared('DROP FUNCTION IF EXISTS prevent_signed_clinical_note_mutation();');
        }

        Schema::dropIfExists('service_order_items');
        Schema::dropIfExists('service_orders');
        Schema::dropIfExists('diagnoses');
        Schema::dropIfExists('clinical_amendments');
        Schema::dropIfExists('clinical_notes');
        Schema::dropIfExists('vital_signs');
        Schema::dropIfExists('encounters');
        Schema::dropIfExists('queue_tickets');
        Schema::dropIfExists('appointments');
        Schema::dropIfExists('clinics');
    }
};
