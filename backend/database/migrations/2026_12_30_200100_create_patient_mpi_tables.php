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
        // Domain 06 — Patient Management & Master Patient Index (MPI)
        Schema::create('patients', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('mrn', 40);
            $table->string('national_id', 64)->nullable();
            $table->string('passport_number', 64)->nullable();
            $table->string('full_name_ar', 220);
            $table->string('full_name_en', 220)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 16)->default('unknown'); // male | female | unknown
            $table->string('phone_primary', 40)->nullable();
            $table->string('email', 180)->nullable();
            $table->string('address_ar', 300)->nullable();
            $table->string('address_en', 300)->nullable();
            $table->string('blood_group', 8)->default('unknown'); // A+ A- B+ B- AB+ AB- O+ O- unknown
            $table->boolean('is_anonymous')->default(false);
            $table->string('qr_token', 64)->unique();
            $table->string('status', 20)->default('active'); // active | merged | deceased | archived
            $table->foreignId('merged_into_patient_id')->nullable()->constrained('patients')->nullOnDelete();
            $table->timestampTz('deceased_at')->nullable();
            $table->timestampsTz();

            $table->unique(['organization_id', 'mrn']);
            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'phone_primary']);
        });

        Schema::create('patient_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('name', 180);
            $table->string('relationship', 64); // spouse | parent | child | sibling | guardian | emergency
            $table->string('phone', 40);
            $table->boolean('is_next_of_kin')->default(false);
            $table->timestampsTz();

            $table->index(['organization_id', 'patient_id']);
        });

        Schema::create('patient_allergies', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->string('allergen_type', 32); // drug | food | environmental | latex
            $table->string('substance', 180);
            $table->string('reaction', 240)->nullable();
            $table->string('severity', 24)->default('moderate'); // mild | moderate | severe | anaphylaxis
            $table->string('status', 20)->default('active'); // active | resolved | entered_in_error
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->index(['organization_id', 'patient_id', 'status'], 'idx_patient_active_allergies');
        });

        Schema::create('patient_merge_records', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('survivor_patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('merged_patient_id')->constrained('patients')->restrictOnDelete();
            $table->text('merge_reason');
            $table->jsonb('reassigned_summary');
            $table->foreignId('merged_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('merged_at')->useCurrent();

            $table->index(['organization_id', 'survivor_patient_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared("
                CREATE UNIQUE INDEX uq_patient_org_national_id_active
                ON patients (organization_id, national_id)
                WHERE national_id IS NOT NULL AND status <> 'merged';
            ");
            DB::unprepared('CREATE INDEX idx_patients_name_ar_trgm ON patients USING gin (full_name_ar gin_trgm_ops);');
            DB::unprepared('CREATE INDEX idx_patients_name_en_trgm ON patients USING gin (full_name_en gin_trgm_ops);');

            foreach (['patients', 'patient_contacts', 'patient_allergies', 'patient_merge_records'] as $table) {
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

            DB::unprepared('GRANT SELECT, INSERT, UPDATE, DELETE ON patients, patient_contacts, patient_allergies, patient_merge_records TO his_app;');
            DB::unprepared('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO his_app;');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_merge_records');
        Schema::dropIfExists('patient_allergies');
        Schema::dropIfExists('patient_contacts');
        Schema::dropIfExists('patients');
    }
};
