<?php

declare(strict_types=1);

namespace App\Modules\Opd\Infrastructure\Models;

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
 * @property int $clinic_id
 * @property int $patient_id
 * @property int|null $doctor_user_id
 * @property string $booking_type
 * @property Carbon $scheduled_at
 * @property string $status
 * @property string|null $chief_complaint
 * @property string|null $cancellation_reason
 * @property int $created_by_user_id
 */
class Appointment extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'appointments';

    protected $fillable = [
        'public_id',
        'organization_id',
        'hospital_id',
        'branch_id',
        'clinic_id',
        'patient_id',
        'doctor_user_id',
        'booking_type',
        'scheduled_at',
        'status',
        'chief_complaint',
        'cancellation_reason',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime'];
    }

    /** @return BelongsTo<Clinic, $this> */
    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }
}
