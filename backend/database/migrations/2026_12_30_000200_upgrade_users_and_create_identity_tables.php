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
        Schema::table('users', function (Blueprint $table): void {
            $table->uuid('public_id')->unique()->after('id');
            $table->foreignId('organization_id')->nullable()->after('public_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('full_name_ar', 200)->nullable()->after('name');
            $table->string('full_name_en', 200)->nullable()->after('full_name_ar');
            $table->string('phone', 40)->nullable()->after('email');
            $table->string('locale', 5)->default('ar')->after('phone');
            $table->string('status', 20)->default('active')->after('locale'); // active | suspended | locked
            $table->boolean('is_super_admin')->default(false)->after('status');
            $table->boolean('mfa_enabled')->default(false)->after('is_super_admin');
            $table->text('mfa_secret_encrypted')->nullable()->after('mfa_enabled');
            $table->text('mfa_recovery_codes_encrypted')->nullable()->after('mfa_secret_encrypted');
            $table->timestampTz('last_login_at')->nullable()->after('remember_token');

            $table->index(['organization_id', 'status']);
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
            $table->string('slug', 64);
            $table->string('name_ar', 120);
            $table->string('name_en', 120);
            $table->string('default_data_scope', 32)->default('branch'); // organization | hospital | branch | department | assigned_only | self_only
            $table->boolean('is_system')->default(false);
            $table->boolean('is_read_only')->default(false);
            $table->timestampsTz();

            $table->unique(['organization_id', 'slug']);
            $table->index(['organization_id', 'is_system']);
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('domain', 48);
            $table->string('resource', 64);
            $table->string('action', 24); // view|create|edit|archive|approve|reject|print|export|refund|override|sign|close
            $table->string('key', 140)->unique();
            $table->string('description_ar', 240)->nullable();
            $table->string('description_en', 240)->nullable();
            $table->timestampsTz();

            $table->index(['domain', 'resource']);
        });

        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->jsonb('constraints')->nullable();
            $table->timestampsTz();

            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('user_role_scopes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('hospital_id')->nullable()->constrained('hospitals')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->cascadeOnDelete();
            $table->string('data_scope_level', 32)->default('branch');
            $table->jsonb('extra_constraints')->nullable();
            $table->timestampsTz();

            $table->index(['organization_id', 'user_id']);
            $table->index(['user_id', 'hospital_id', 'branch_id', 'department_id'], 'idx_urs_scope_lookup');
        });

        Schema::create('login_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('email', 255);
            $table->string('ip_address', 64)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->boolean('succeeded')->default(false);
            $table->string('failure_reason', 80)->nullable();
            $table->timestampTz('attempted_at')->useCurrent();

            $table->index(['email', 'attempted_at']);
            $table->index(['organization_id', 'attempted_at']);
        });

        Schema::create('break_glass_sessions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('target_resource_type', 64);
            $table->string('target_resource_id', 64);
            $table->text('clinical_justification');
            $table->timestampTz('granted_at')->useCurrent();
            $table->timestampTz('expires_at');
            $table->timestampTz('reviewed_at')->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['organization_id', 'user_id', 'expires_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['user_role_scopes', 'break_glass_sessions'] as $table) {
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

            // Roles policy: allows reading global system roles (organization_id IS NULL) + own organization roles
            DB::unprepared('ALTER TABLE roles ENABLE ROW LEVEL SECURITY;');
            DB::unprepared('ALTER TABLE roles FORCE ROW LEVEL SECURITY;');
            DB::unprepared("
                CREATE POLICY tenant_isolation_roles ON roles
                USING (
                    current_setting('app.bypass_rls', true) = 'on'
                    OR organization_id IS NULL
                    OR organization_id = NULLIF(current_setting('app.current_organization_id', true), '')::BIGINT
                )
                WITH CHECK (
                    current_setting('app.bypass_rls', true) = 'on'
                    OR organization_id = NULLIF(current_setting('app.current_organization_id', true), '')::BIGINT
                );
            ");

            // Users policy: isolates organization users strictly
            DB::unprepared('ALTER TABLE users ENABLE ROW LEVEL SECURITY;');
            DB::unprepared('ALTER TABLE users FORCE ROW LEVEL SECURITY;');
            DB::unprepared("
                CREATE POLICY tenant_isolation_users ON users
                USING (
                    current_setting('app.bypass_rls', true) = 'on'
                    OR organization_id = NULLIF(current_setting('app.current_organization_id', true), '')::BIGINT
                )
                WITH CHECK (
                    current_setting('app.bypass_rls', true) = 'on'
                    OR organization_id = NULLIF(current_setting('app.current_organization_id', true), '')::BIGINT
                );
            ");

            DB::unprepared('GRANT SELECT, INSERT, UPDATE, DELETE ON users, roles, permissions, role_permissions, user_role_scopes, login_attempts, break_glass_sessions TO his_app;');
            DB::unprepared('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO his_app;');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('break_glass_sessions');
        Schema::dropIfExists('login_attempts');
        Schema::dropIfExists('user_role_scopes');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'public_id',
                'organization_id',
                'full_name_ar',
                'full_name_en',
                'phone',
                'locale',
                'status',
                'is_super_admin',
                'mfa_enabled',
                'mfa_secret_encrypted',
                'mfa_recovery_codes_encrypted',
                'last_login_at',
            ]);
        });
    }
};
