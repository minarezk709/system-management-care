<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Outbox;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Transactional Outbox event persisted atomically inside business transactions.
 *
 * @property int $id
 * @property int|null $organization_id
 * @property string $event_type
 * @property string $aggregate_type
 * @property string $aggregate_id
 * @property array<string, mixed> $payload
 * @property Carbon $occurred_at
 * @property Carbon|null $published_at
 */
class OutboxEvent extends Model
{
    public $timestamps = false;

    protected $table = 'outbox_events';

    protected $fillable = [
        'organization_id',
        'event_type',
        'aggregate_type',
        'aggregate_id',
        'payload',
        'occurred_at',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'occurred_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function record(
        ?int $organizationId,
        string $eventType,
        string $aggregateType,
        string $aggregateId,
        array $payload,
    ): self {
        return self::query()->create([
            'organization_id' => $organizationId,
            'event_type' => $eventType,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'payload' => $payload,
            'occurred_at' => now(),
        ]);
    }
}
