<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $hospital_id
 * @property string $code
 * @property string $name_ar
 * @property string $name_en
 * @property string $timezone
 * @property string|null $phone
 * @property string|null $address_ar
 * @property string|null $address_en
 * @property string $status
 */
class Branch extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'branches';

    protected $fillable = [
        'public_id',
        'organization_id',
        'hospital_id',
        'code',
        'name_ar',
        'name_en',
        'timezone',
        'phone',
        'address_ar',
        'address_en',
        'status',
    ];

    /** @return BelongsTo<Hospital, $this> */
    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class);
    }

    /** @return HasMany<Department, $this> */
    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }
}
