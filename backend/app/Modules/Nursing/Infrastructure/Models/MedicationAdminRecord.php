<?php

declare(strict_types=1);

namespace App\Modules\Nursing\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $admission_id
 * @property int $patient_id
 * @property string $drug_name
 * @property string $dose
 * @property string $route
 * @property string|null $batch_number
 * @property string $status
 * @property bool $right_patient_verified
 * @property bool $right_drug_verified
 * @property bool $right_dose_verified
 * @property bool $right_route_verified
 * @property bool $right_time_verified
 */
class MedicationAdminRecord extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'medication_admin_records';

    protected $fillable = [
        'public_id',
        'organization_id',
        'admission_id',
        'patient_id',
        'drug_name',
        'dose',
        'route',
        'batch_number',
        'scheduled_at',
        'administered_at',
        'status',
        'right_patient_verified',
        'right_drug_verified',
        'right_dose_verified',
        'right_route_verified',
        'right_time_verified',
        'notes',
        'administered_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'administered_at' => 'datetime',
            'right_patient_verified' => 'boolean',
            'right_drug_verified' => 'boolean',
            'right_dose_verified' => 'boolean',
            'right_route_verified' => 'boolean',
            'right_time_verified' => 'boolean',
        ];
    }
}
