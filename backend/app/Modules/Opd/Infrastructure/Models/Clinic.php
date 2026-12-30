<?php

declare(strict_types=1);

namespace App\Modules\Opd\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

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
 * @property string $specialty
 * @property string $status
 */
class Clinic extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'clinics';

    protected $fillable = [
        'public_id',
        'organization_id',
        'hospital_id',
        'branch_id',
        'department_id',
        'code',
        'name_ar',
        'name_en',
        'specialty',
        'status',
    ];
}
