<?php

declare(strict_types=1);

namespace App\Modules\Surgery\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $hospital_id
 * @property int $branch_id
 * @property int $operation_theatre_id
 * @property int $encounter_id
 * @property int $patient_id
 * @property int $lead_surgeon_id
 * @property string $booking_number
 * @property string $procedure_name_ar
 * @property string $procedure_name_en
 * @property string $status
 * @property bool $anesthesia_cleared
 * @property bool $surgical_consent_signed
 * @property bool $who_sign_in_done
 * @property bool $who_time_out_done
 * @property bool $who_sign_out_done
 */
class SurgeryBooking extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'surgery_bookings';

    protected $fillable = [
        'public_id',
        'organization_id',
        'hospital_id',
        'branch_id',
        'operation_theatre_id',
        'encounter_id',
        'patient_id',
        'lead_surgeon_id',
        'booking_number',
        'procedure_name_ar',
        'procedure_name_en',
        'scheduled_start_at',
        'scheduled_end_at',
        'status',
        'anesthesia_cleared',
        'surgical_consent_signed',
        'who_sign_in_done',
        'who_time_out_done',
        'who_sign_out_done',
        'implants_consumables',
        'operation_report',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_start_at' => 'datetime',
            'scheduled_end_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'anesthesia_cleared' => 'boolean',
            'surgical_consent_signed' => 'boolean',
            'who_sign_in_done' => 'boolean',
            'who_time_out_done' => 'boolean',
            'who_sign_out_done' => 'boolean',
            'implants_consumables' => 'array',
        ];
    }
}
