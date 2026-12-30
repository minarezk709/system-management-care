<?php

declare(strict_types=1);

namespace App\Modules\Documents\Presentation\Http\Controllers;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Documents\Infrastructure\Models\StoredDocument;
use App\Shared\Domain\Exceptions\DomainException;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use App\Shared\Presentation\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class DocumentController
{
    private const ALLOWED_MIMES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'text/plain',
    ];

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = StoredDocument::query()->orderByDesc('id');
        if ($request->filled('owner_type')) {
            $query->where('owner_type', (string) $request->string('owner_type'));
        }
        if ($request->filled('owner_public_id')) {
            $query->where('owner_public_id', (string) $request->string('owner_public_id'));
        }

        return ApiResponse::success($query->limit(100)->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'owner_type' => ['required', 'in:Patient,Encounter,Organization,Employee'],
            'owner_public_id' => ['required', 'uuid'],
            'category' => ['required', 'in:national_id,insurance_card,consent,lab_pdf,clinical_attachment'],
            'file' => ['required', 'file', 'max:10240'],
        ]);

        $file = $request->file('file');
        if ($file === null) {
            throw new DomainException('Uploaded file is missing.', 'DOCUMENT_MISSING', 422);
        }

        // Validate real MIME type (magic bytes via finfo), not extension alone
        $realMime = (string) $file->getMimeType();
        if (! in_array($realMime, self::ALLOWED_MIMES, true)) {
            throw new DomainException("Unsupported or unsafe MIME type [{$realMime}].", 'DOCUMENT_MIME_REJECTED', 422);
        }

        $orgId = $this->tenantContext->organizationId();
        if ($orgId === null) {
            throw new DomainException('Organization context is required.', 'TENANT_CONTEXT_MISSING', 422);
        }

        $rawContents = file_get_contents($file->getRealPath());
        $checksum = hash('sha256', $rawContents !== false ? $rawContents : '');
        $storedName = Str::uuid7()->toString();
        $path = "private/org_{$orgId}/{$validated['owner_type']}/{$storedName}";
        Storage::disk('local')->put($path, $rawContents !== false ? $rawContents : '');

        $latestVersion = (int) StoredDocument::query()
            ->where('owner_type', $validated['owner_type'])
            ->where('owner_public_id', $validated['owner_public_id'])
            ->where('category', $validated['category'])
            ->max('version');

        /** @var StoredDocument $doc */
        $doc = StoredDocument::query()->create([
            'organization_id' => $orgId,
            'owner_type' => $validated['owner_type'],
            'owner_public_id' => $validated['owner_public_id'],
            'category' => $validated['category'],
            'original_filename' => Str::limit($file->getClientOriginalName(), 250, ''),
            'storage_disk' => 'local',
            'storage_path' => $path,
            'mime_type' => $realMime,
            'size_bytes' => (int) $file->getSize(),
            'sha256_checksum' => $checksum,
            'version' => $latestVersion + 1,
            'uploaded_by_user_id' => (int) $request->user()?->getAuthIdentifier(),
        ]);

        $this->auditLogger->record('documents', 'document.upload', 'StoredDocument', $doc->public_id, afterState: [
            'owner_type' => $doc->owner_type,
            'owner_public_id' => $doc->owner_public_id,
            'category' => $doc->category,
            'sha256_checksum' => $doc->sha256_checksum,
            'version' => $doc->version,
        ], organizationId: $orgId);

        return ApiResponse::success($doc, 201);
    }

    public function signedDownloadUrl(Request $request, string $documentPublicId): JsonResponse
    {
        /** @var StoredDocument|null $doc */
        $doc = StoredDocument::query()->where('public_id', $documentPublicId)->first();
        if ($doc === null) {
            return ApiResponse::problem('Not Found', 404, 'DOCUMENT_NOT_FOUND', 'Document not found in current tenant scope.');
        }

        // Strict TTL <= 60 seconds per SECURITY_POLICY.md
        $expiresAt = now()->addSeconds(60);
        $signedUrl = URL::temporarySignedRoute('api.v1.documents.stream', $expiresAt, [
            'documentPublicId' => $doc->public_id,
            'org' => $doc->organization_id,
        ]);

        DB::table('document_access_logs')->insert([
            'organization_id' => $doc->organization_id,
            'document_id' => $doc->id,
            'actor_user_id' => (int) $request->user()?->getAuthIdentifier(),
            'action' => 'signed_url',
            'ip_address' => $request->ip(),
            'accessed_at' => now(),
        ]);

        return ApiResponse::success([
            'download_url' => $signedUrl,
            'expires_at' => $expiresAt->toIso8601String(),
        ]);
    }

    public function stream(Request $request, string $documentPublicId): StreamedResponse|JsonResponse
    {
        if (! $request->hasValidSignature()) {
            return ApiResponse::problem('Forbidden', 403, 'DOCUMENT_SIGNATURE_EXPIRED', 'Signed download URL is invalid or expired.');
        }

        $orgId = (int) $request->query('org', '0');
        $this->tenantContext->set($orgId, bypassRls: false);

        /** @var StoredDocument|null $doc */
        $doc = StoredDocument::query()->where('public_id', $documentPublicId)->first();
        if ($doc === null || ! Storage::disk($doc->storage_disk)->exists($doc->storage_path)) {
            return ApiResponse::problem('Not Found', 404, 'DOCUMENT_NOT_FOUND', 'Document not found.');
        }

        return Storage::disk($doc->storage_disk)->download($doc->storage_path, $doc->original_filename, [
            'Content-Type' => $doc->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
