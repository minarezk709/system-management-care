<?php

declare(strict_types=1);

namespace App\Modules\Emr\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $encounter_id
 * @property int $patient_id
 */
class VitalSign extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    public $timestamps = false;

    protected $table = 'vital_signs';

    protected $fillable = [
        'public_id',
        'organization_id',
        'encounter_id',
        'patient_id',
        'systolic_bp',
        'diastolic_bp',
        'heart_rate',
        'respiratory_rate',
        'temperature_c',
        'spo2_pct',
        'weight_kg',
        'height_cm',
        'pain_score',
        'recorded_by_user_id',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return ['recorded_at' => 'datetime'];
    }
}
