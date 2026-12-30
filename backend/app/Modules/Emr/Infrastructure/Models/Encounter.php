<?php

declare(strict_types=1);

namespace App\Modules\Emr\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $hospital_id
 * @property int $branch_id
 * @property int $department_id
 * @property int|null $clinic_id
 * @property int|null $appointment_id
 * @property int $patient_id
 * @property int $attending_doctor_id
 * @property string $encounter_number
 * @property string $encounter_type
 * @property string $status
 * @property string|null $chief_complaint
 * @property Carbon $started_at
 * @property Carbon|null $closed_at
 * @property int|null $closed_by_user_id
 */
class Encounter extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'encounters';

    protected $fillable = [
        'public_id',
        'organization_id',
        'hospital_id',
        'branch_id',
        'department_id',
        'clinic_id',
        'appointment_id',
        'patient_id',
        'attending_doctor_id',
        'encounter_number',
        'encounter_type',
        'status',
        'chief_complaint',
        'started_at',
        'closed_at',
        'closed_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** @return HasMany<VitalSign, $this> */
    public function vitals(): HasMany
    {
        return $this->hasMany(VitalSign::class, 'encounter_id');
    }

    /** @return HasMany<ClinicalNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(ClinicalNote::class, 'encounter_id');
    }

    /** @return HasMany<Diagnosis, $this> */
    public function diagnoses(): HasMany
    {
        return $this->hasMany(Diagnosis::class, 'encounter_id');
    }
}
