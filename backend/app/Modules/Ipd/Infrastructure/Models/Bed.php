<?php

declare(strict_types=1);

namespace App\Modules\Ipd\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $hospital_id
 * @property int $branch_id
 * @property int $ward_id
 * @property int $room_id
 * @property string $bed_code
 * @property string $bed_type
 * @property string $status
 * @property int $version
 */
class Bed extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'beds';

    protected $fillable = [
        'public_id',
        'organization_id',
        'hospital_id',
        'branch_id',
        'ward_id',
        'room_id',
        'bed_code',
        'bed_type',
        'status',
        'version',
    ];

    /** @return BelongsTo<Ward, $this> */
    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class, 'ward_id');
    }
}
