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
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->foreignId('hospital_id')->nullable()->constrained('hospitals')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_email', 255)->nullable();
            $table->string('domain', 48);
            $table->string('action', 64);
            $table->string('resource_type', 80);
            $table->string('resource_id', 64)->nullable();
            $table->jsonb('before_state')->nullable();
            $table->jsonb('after_state')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->string('ip_address', 64)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('prev_hash', 64);
            $table->string('row_hash', 64)->unique();
            $table->timestampTz('occurred_at')->useCurrent();

            $table->index(['organization_id', 'occurred_at']);
            $table->index(['organization_id', 'domain', 'action']);
            $table->index(['resource_type', 'resource_id']);
        });

        Schema::create('phi_access_logs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('actor_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('patient_public_id', 64);
            $table->string('resource_type', 64);
            $table->string('action', 32); // view | print | export | download
            $table->boolean('is_break_glass')->default(false);
            $table->string('ip_address', 64)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestampTz('accessed_at')->useCurrent();

            $table->index(['organization_id', 'patient_public_id', 'accessed_at'], 'idx_phi_patient_access');
            $table->index(['organization_id', 'actor_user_id', 'accessed_at'], 'idx_phi_actor_access');
        });

        if (DB::getDriverName() === 'pgsql') {
            // Append-only immutability trigger on audit_logs and phi_access_logs
            DB::unprepared("
                CREATE OR REPLACE FUNCTION prevent_audit_log_mutation() RETURNS TRIGGER AS $$
                BEGIN
                    RAISE EXCEPTION 'Audit table % is strictly append-only; UPDATE and DELETE operations are prohibited.', TG_TABLE_NAME;
                END;
                $$ LANGUAGE plpgsql;
            ");

            foreach (['audit_logs', 'phi_access_logs'] as $table) {
                DB::unprepared("
                    CREATE TRIGGER trg_immutable_{$table}
                    BEFORE UPDATE OR DELETE ON {$table}
                    FOR EACH ROW EXECUTE FUNCTION prevent_audit_log_mutation();
                ");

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

            // Grant INSERT + SELECT ONLY to his_app (explicitly revoke UPDATE/DELETE)
            DB::unprepared('REVOKE ALL ON audit_logs, phi_access_logs FROM his_app;');
            DB::unprepared('GRANT SELECT, INSERT ON audit_logs, phi_access_logs TO his_app;');
            DB::unprepared('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO his_app;');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_immutable_phi_access_logs ON phi_access_logs;');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_immutable_audit_logs ON audit_logs;');
            DB::unprepared('DROP FUNCTION IF EXISTS prevent_audit_log_mutation();');
        }

        Schema::dropIfExists('phi_access_logs');
        Schema::dropIfExists('audit_logs');
    }
};
