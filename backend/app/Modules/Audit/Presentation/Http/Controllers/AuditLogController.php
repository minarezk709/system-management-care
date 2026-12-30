<?php

declare(strict_types=1);

namespace App\Modules\Audit\Presentation\Http\Controllers;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Audit\Infrastructure\Models\AuditLog;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use App\Shared\Presentation\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AuditLogController
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->integer('per_page', 25), 1), 100);
        $query = AuditLog::query()->orderByDesc('id');

        if ($request->filled('domain')) {
            $query->where('domain', (string) $request->string('domain'));
        }
        if ($request->filled('action')) {
            $query->where('action', (string) $request->string('action'));
        }

        $page = $query->paginate($perPage);

        return ApiResponse::success($page->items(), 200, [
            'pagination' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    public function verify(): JsonResponse
    {
        $result = $this->auditLogger->verifyChainIntegrity($this->tenantContext->organizationId());

        return ApiResponse::success($result);
    }
}
