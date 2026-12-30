<?php

declare(strict_types=1);

namespace App\Modules\Orders\Presentation\Http\Controllers;

use App\Modules\Audit\Application\Services\AuditLogger;
use App\Modules\Orders\Infrastructure\Models\ServiceOrder;
use App\Shared\Domain\Exceptions\DomainException;
use App\Shared\Infrastructure\Numbering\AtomicSequenceGenerator;
use App\Shared\Infrastructure\Outbox\OutboxEvent;
use App\Shared\Infrastructure\Tenancy\TenantContext;
use App\Shared\Presentation\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class OrderController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AtomicSequenceGenerator $sequenceGenerator,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function store(Request $request, string $encounterPublicId): JsonResponse
    {
        $orgId = $this->tenantContext->organizationId();
        if ($orgId === null) {
            throw new DomainException('Organization context required.', 'TENANT_CONTEXT_MISSING', 422);
        }

        $encounter = DB::table('encounters')
            ->where('organization_id', $orgId)
            ->where('public_id', $encounterPublicId)
            ->first(['id', 'hospital_id', 'branch_id', 'patient_id', 'status']);

        if ($encounter === null) {
            return ApiResponse::problem('Not Found', 404, 'ENCOUNTER_NOT_FOUND', 'Encounter not found.');
        }
        if ($encounter->status === 'closed') {
            throw new DomainException('Cannot place new orders on a closed encounter.', 'ENCOUNTER_CLOSED', 422);
        }

        $validated = $request->validate([
            'order_category' => ['required', 'in:lab,radiology,pharmacy,procedure'],
            'priority' => ['sometimes', 'in:stat,urgent,routine'],
            'clinical_indication' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_code' => ['required', 'string', 'max:48'],
            'items.*.item_name_ar' => ['nullable', 'string', 'max:200'],
            'items.*.item_name_en' => ['required', 'string', 'max:200'],
            'items.*.quantity' => ['sometimes', 'numeric', 'min:0.01'],
            'items.*.dosage_instructions' => ['nullable', 'string', 'max:240'],
        ]);

        $order = DB::transaction(function () use ($validated, $orgId, $encounter, $request): ServiceOrder {
            $orderNumber = $this->sequenceGenerator->nextCode($orgId, 'order', 'ORD');

            /** @var ServiceOrder $serviceOrder */
            $serviceOrder = ServiceOrder::query()->create([
                'organization_id' => $orgId,
                'hospital_id' => (int) $encounter->hospital_id,
                'branch_id' => (int) $encounter->branch_id,
                'encounter_id' => (int) $encounter->id,
                'patient_id' => (int) $encounter->patient_id,
                'order_number' => $orderNumber,
                'order_category' => $validated['order_category'],
                'priority' => $validated['priority'] ?? 'routine',
                'status' => 'placed',
                'clinical_indication' => $validated['clinical_indication'] ?? null,
                'ordered_by_user_id' => (int) $request->user()?->getAuthIdentifier(),
                'ordered_at' => now(),
            ]);

            foreach ($validated['items'] as $item) {
                $serviceOrder->items()->create([
                    'organization_id' => $orgId,
                    'item_code' => strtoupper(trim((string) $item['item_code'])),
                    'item_name_ar' => $item['item_name_ar'] ?? null,
                    'item_name_en' => trim((string) $item['item_name_en']),
                    'quantity' => $item['quantity'] ?? 1,
                    'dosage_instructions' => $item['dosage_instructions'] ?? null,
                    'status' => 'placed',
                ]);
            }

            // Decoupled Outbox event consumed downstream by LIS/RIS/Pharmacy & Billing
            OutboxEvent::record($orgId, 'orders.service_order.placed', 'ServiceOrder', $serviceOrder->public_id, [
                'order_number' => $serviceOrder->order_number,
                'order_category' => $serviceOrder->order_category,
                'priority' => $serviceOrder->priority,
                'items_count' => count($validated['items']),
            ]);

            $this->auditLogger->record('orders', 'order.place', 'ServiceOrder', $serviceOrder->public_id, afterState: [
                'order_number' => $serviceOrder->order_number,
                'order_category' => $serviceOrder->order_category,
            ], organizationId: $orgId);

            return $serviceOrder->load('items');
        });

        return ApiResponse::success($order, 201);
    }
}
