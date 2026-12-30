<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Numbering;

use Illuminate\Support\Facades\DB;

/**
 * Atomic, gapless sequence generator per Organization (MRN, ENC, ORD, INV, CLM)
 * backed by PostgreSQL row-level locking (SELECT ... FOR UPDATE).
 */
final class AtomicSequenceGenerator
{
    public function nextCode(int $organizationId, string $sequenceKey, string $prefix, int $padLength = 6): string
    {
        return DB::transaction(function () use ($organizationId, $sequenceKey, $prefix, $padLength): string {
            DB::table('tenant_sequences')->insertOrIgnore([
                'organization_id' => $organizationId,
                'sequence_key' => $sequenceKey,
                'prefix' => strtoupper($prefix),
                'current_value' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            /** @var object{id: int, prefix: string, current_value: int} $row */
            $row = DB::table('tenant_sequences')
                ->where('organization_id', $organizationId)
                ->where('sequence_key', $sequenceKey)
                ->lockForUpdate()
                ->first();

            $nextValue = ((int) $row->current_value) + 1;

            DB::table('tenant_sequences')
                ->where('id', $row->id)
                ->update([
                    'current_value' => $nextValue,
                    'updated_at' => now(),
                ]);

            $year = now()->format('y');

            return sprintf('%s-%s-%s', $row->prefix, $year, str_pad((string) $nextValue, $padLength, '0', STR_PAD_LEFT));
        });
    }
}
