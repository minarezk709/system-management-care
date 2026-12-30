<?php

declare(strict_types=1);

namespace App\Modules\Ipd\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $hospital_id
 * @property int $branch_id
 * @property int $department_id
 * @property string $code
 * @property string $name_ar
 * @property string $name_en
 * @property string $ward_type
 * @property string|null $floor
 * @property string $status
 */
class Ward extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'wards';

    protected $fillable = [
        'public_id',
        'organization_id',
        'hospital_id',
        'branch_id',
        'department_id',
        'code',
        'name_ar',
        'name_en',
        'ward_type',
        'floor',
        'status',
    ];

    /** @return HasMany<Bed, $this> */
    public function beds(): HasMany
    {
        return $this->hasMany(Bed::class, 'ward_id');
    }
}
