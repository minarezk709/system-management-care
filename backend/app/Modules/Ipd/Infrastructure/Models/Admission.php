<?php

declare(strict_types=1);

namespace App\Modules\Ipd\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $hospital_id
 * @property int $branch_id
 * @property int $encounter_id
 * @property int $patient_id
 * @property int $attending_doctor_id
 * @property int|null $current_bed_id
 * @property string $admission_number
 * @property string $admission_source
 * @property string $status
 * @property string|null $admission_reason
 * @property string|null $discharge_summary
 * @property string|null $discharge_disposition
 * @property Carbon $admitted_at
 * @property Carbon|null $discharged_at
 * @property int|null $discharged_by_user_id
 */
class Admission extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'admissions';

    protected $fillable = [
        'public_id',
        'organization_id',
        'hospital_id',
        'branch_id',
        'encounter_id',
        'patient_id',
        'attending_doctor_id',
        'current_bed_id',
        'admission_number',
        'admission_source',
        'status',
        'admission_reason',
        'discharge_summary',
        'discharge_disposition',
        'admitted_at',
        'discharged_at',
        'discharged_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'admitted_at' => 'datetime',
            'discharged_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Bed, $this> */
    public function currentBed(): BelongsTo
    {
        return $this->belongsTo(Bed::class, 'current_bed_id');
    }
}
