<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $recipient_user_id
 * @property string $channel
 * @property string $severity
 * @property string $event_type
 * @property string $title_ar
 * @property string $title_en
 * @property string|null $body_ar
 * @property string|null $body_en
 * @property array<string, mixed>|null $metadata
 * @property string $delivery_status
 * @property Carbon|null $read_at
 */
class NotificationMessage extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'notifications_center';

    protected $fillable = [
        'public_id',
        'organization_id',
        'recipient_user_id',
        'channel',
        'severity',
        'event_type',
        'title_ar',
        'title_en',
        'body_ar',
        'body_en',
        'metadata',
        'delivery_status',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'read_at' => 'datetime',
        ];
    }
}
