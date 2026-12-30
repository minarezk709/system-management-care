<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $public_id
 * @property string $code
 * @property string $name_ar
 * @property string $name_en
 * @property string $deployment_mode
 * @property string $default_currency
 * @property string $mrn_prefix
 * @property string $status
 */
class Organization extends Model
{
    use HasPublicUuid;

    protected $table = 'organizations';

    protected $fillable = [
        'public_id',
        'code',
        'name_ar',
        'name_en',
        'deployment_mode',
        'default_currency',
        'mrn_prefix',
        'status',
    ];

    /** @return HasMany<Hospital, $this> */
    public function hospitals(): HasMany
    {
        return $this->hasMany(Hospital::class);
    }
}
