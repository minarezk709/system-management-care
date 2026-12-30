<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $user_id
 * @property string $target_resource_type
 * @property string $target_resource_id
 * @property string $clinical_justification
 * @property Carbon $granted_at
 * @property Carbon $expires_at
 */
class BreakGlassSession extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    public $timestamps = false;

    protected $table = 'break_glass_sessions';

    protected $fillable = [
        'public_id',
        'organization_id',
        'user_id',
        'target_resource_type',
        'target_resource_id',
        'clinical_justification',
        'granted_at',
        'expires_at',
        'reviewed_at',
        'reviewed_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'granted_at' => 'datetime',
            'expires_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }
}
