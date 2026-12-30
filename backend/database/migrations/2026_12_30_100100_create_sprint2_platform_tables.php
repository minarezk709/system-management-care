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
        // Gapless atomic numbering sequences per Organization (MRN, ENC, ORD, INV, CLM)
        Schema::create('tenant_sequences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('sequence_key', 32); // mrn | encounter | order | invoice | claim
            $table->string('prefix', 24);
            $table->unsignedBigInteger('current_value')->default(0);
            $table->timestampsTz();

            $table->unique(['organization_id', 'sequence_key']);
        });

        // Dynamic tenant settings per Organization / Hospital / Branch
        Schema::create('tenant_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('hospital_id')->nullable()->constrained('hospitals')->cascadeOnDelete();
            $table->string('setting_key', 96);
            $table->jsonb('setting_value');
            $table->timestampsTz();

            $table->unique(['organization_id', 'hospital_id', 'setting_key'], 'uq_tenant_setting_scope');
        });

        // Private Document Management (Zero public URLs, SHA-256 integrity, versioned)
        Schema::create('stored_documents', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('owner_type', 64); // Patient | Encounter | Organization | Employee
            $table->string('owner_public_id', 64);
            $table->string('category', 48); // national_id | insurance_card | consent | lab_pdf | clinical_attachment
            $table->string('original_filename', 255);
            $table->string('storage_disk', 32)->default('local');
            $table->string('storage_path', 500);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->string('sha256_checksum', 64);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('uploaded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->boolean('legal_hold')->default(false);
            $table->timestampsTz();

            $table->index(['organization_id', 'owner_type', 'owner_public_id'], 'idx_docs_owner');
        });

        Schema::create('document_access_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('document_id')->constrained('stored_documents')->cascadeOnDelete();
            $table->foreignId('actor_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('action', 24); // download | signed_url | preview
            $table->string('ip_address', 64)->nullable();
            $table->timestampTz('accessed_at')->useCurrent();

            $table->index(['organization_id', 'document_id', 'accessed_at']);
        });

        // Central Notification & Workflow Engine
        Schema::create('notifications_center', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('recipient_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('channel', 24)->default('in_app'); // in_app | email | sms | whatsapp | push
            $table->string('severity', 20)->default('info'); // info | warning | critical
            $table->string('event_type', 96);
            $table->string('title_ar', 240);
            $table->string('title_en', 240);
            $table->text('body_ar')->nullable();
            $table->text('body_en')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->string('delivery_status', 24)->default('delivered'); // queued | delivered | failed
            $table->timestampTz('read_at')->nullable();
            $table->timestampsTz();

            $table->index(['organization_id', 'recipient_user_id', 'read_at'], 'idx_notif_recipient_unread');
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['tenant_sequences', 'tenant_settings', 'stored_documents', 'document_access_logs', 'notifications_center'] as $table) {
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

            DB::unprepared('GRANT SELECT, INSERT, UPDATE, DELETE ON tenant_sequences, tenant_settings, stored_documents, notifications_center TO his_app;');
            DB::unprepared('REVOKE ALL ON document_access_logs FROM his_app; GRANT SELECT, INSERT ON document_access_logs TO his_app;');
            DB::unprepared('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO his_app;');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications_center');
        Schema::dropIfExists('document_access_logs');
        Schema::dropIfExists('stored_documents');
        Schema::dropIfExists('tenant_settings');
        Schema::dropIfExists('tenant_sequences');
    }
};
