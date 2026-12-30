<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Infrastructure\Models;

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
 * @property string $code
 * @property string $name_ar
 * @property string $name_en
 * @property string $department_type
 * @property bool $is_clinical
 * @property string $status
 */
class Department extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'departments';

    protected $fillable = [
        'public_id',
        'organization_id',
        'hospital_id',
        'branch_id',
        'code',
        'name_ar',
        'name_en',
        'department_type',
        'is_clinical',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'is_clinical' => 'boolean',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
