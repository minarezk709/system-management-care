<?php

declare(strict_types=1);

namespace App\Modules\Audit\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Strictly append-only, SHA-256 hash-chained audit record.
 *
 * @property int $id
 * @property string $public_id
 * @property int|null $organization_id
 * @property int|null $hospital_id
 * @property int|null $branch_id
 * @property int|null $actor_user_id
 * @property string|null $actor_email
 * @property string $domain
 * @property string $action
 * @property string $resource_type
 * @property string|null $resource_id
 * @property array<string, mixed>|null $before_state
 * @property array<string, mixed>|null $after_state
 * @property array<string, mixed>|null $metadata
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string $prev_hash
 * @property string $row_hash
 * @property Carbon $occurred_at
 */
class AuditLog extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    public $timestamps = false;

    protected $table = 'audit_logs';

    protected $fillable = [
        'public_id',
        'organization_id',
        'hospital_id',
        'branch_id',
        'actor_user_id',
        'actor_email',
        'domain',
        'action',
        'resource_type',
        'resource_id',
        'before_state',
        'after_state',
        'metadata',
        'ip_address',
        'user_agent',
        'prev_hash',
        'row_hash',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'before_state' => 'array',
            'after_state' => 'array',
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }
}
