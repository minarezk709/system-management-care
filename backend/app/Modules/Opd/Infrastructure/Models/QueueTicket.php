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
 * @property int $branch_id
 * @property int $clinic_id
 * @property int|null $appointment_id
 * @property int $patient_id
 * @property string $ticket_number
 * @property int $priority
 * @property string $status
 * @property Carbon $checked_in_at
 * @property Carbon|null $called_at
 * @property Carbon|null $completed_at
 */
class QueueTicket extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'queue_tickets';

    protected $fillable = [
        'public_id',
        'organization_id',
        'branch_id',
        'clinic_id',
        'appointment_id',
        'patient_id',
        'ticket_number',
        'priority',
        'status',
        'checked_in_at',
        'called_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'checked_in_at' => 'datetime',
            'called_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Clinic, $this> */
    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }
}
