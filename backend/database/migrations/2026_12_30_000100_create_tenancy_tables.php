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
        Schema::create('organizations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('code', 32)->unique();
            $table->string('name_ar', 200);
            $table->string('name_en', 200);
            $table->string('deployment_mode', 20)->default('hybrid'); // on_premise | cloud | hybrid
            $table->string('default_currency', 3)->default('EGP');
            $table->string('mrn_prefix', 16)->default('MRN');
            $table->string('status', 20)->default('active'); // active | suspended | archived
            $table->timestampsTz();
        });

        Schema::create('hospitals', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name_ar', 200);
            $table->string('name_en', 200);
            $table->string('license_number', 100)->nullable();
            $table->string('currency_code', 3)->default('EGP');
            $table->string('status', 20)->default('active');
            $table->timestampsTz();

            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'status']);
        });

        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('hospital_id')->constrained('hospitals')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name_ar', 200);
            $table->string('name_en', 200);
            $table->string('timezone', 64)->default('Africa/Cairo');
            $table->string('phone', 40)->nullable();
            $table->string('address_ar', 300)->nullable();
            $table->string('address_en', 300)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();

            $table->unique(['hospital_id', 'code']);
            $table->index(['organization_id', 'hospital_id']);
        });

        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('hospital_id')->constrained('hospitals')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name_ar', 200);
            $table->string('name_en', 200);
            $table->string('department_type', 40); // opd | ipd | er | icu | or | lab | rad | pharmacy | billing | hr | admin
            $table->boolean('is_clinical')->default(true);
            $table->string('status', 20)->default('active');
            $table->timestampsTz();

            $table->unique(['branch_id', 'code']);
            $table->index(['organization_id', 'hospital_id', 'branch_id']);
        });

        Schema::create('facilities', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name_ar', 200);
            $table->string('name_en', 200);
            $table->string('facility_type', 40); // clinic_room | ward | icu_unit | operating_room | lab_section | warehouse
            $table->string('status', 20)->default('active');
            $table->timestampsTz();

            $table->unique(['department_id', 'code']);
            $table->index(['organization_id', 'department_id']);
        });

        Schema::create('outbox_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->string('event_type', 120);
            $table->string('aggregate_type', 80);
            $table->string('aggregate_id', 64);
            $table->jsonb('payload');
            $table->timestampTz('occurred_at')->useCurrent();
            $table->timestampTz('published_at')->nullable();

            $table->index(['published_at', 'occurred_at']);
            $table->index(['organization_id', 'event_type']);
        });

        if (DB::getDriverName() === 'pgsql') {
            $this->applyTenantRls(['hospitals', 'branches', 'departments', 'facilities']);
            DB::unprepared('GRANT SELECT, INSERT, UPDATE, DELETE ON organizations, hospitals, branches, departments, facilities, outbox_events TO his_app;');
            DB::unprepared('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO his_app;');
        }
    }

    /**
     * @param  list<string>  $tables
     */
    private function applyTenantRls(array $tables): void
    {
        foreach ($tables as $table) {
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
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_events');
        Schema::dropIfExists('facilities');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('hospitals');
        Schema::dropIfExists('organizations');
    }
};
