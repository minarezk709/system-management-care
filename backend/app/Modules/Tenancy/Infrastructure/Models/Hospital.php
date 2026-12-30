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
 * @property string $code
 * @property string $name_ar
 * @property string $name_en
 * @property string|null $license_number
 * @property string $currency_code
 * @property string $status
 */
class Hospital extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'hospitals';

    protected $fillable = [
        'public_id',
        'organization_id',
        'code',
        'name_ar',
        'name_en',
        'license_number',
        'currency_code',
        'status',
    ];

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return HasMany<Branch, $this> */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }
}
