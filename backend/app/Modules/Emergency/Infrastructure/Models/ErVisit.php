<?php

declare(strict_types=1);

namespace App\Modules\Emergency\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $hospital_id
 * @property int $branch_id
 * @property int $encounter_id
 * @property int $patient_id
 * @property string $arrival_mode
 * @property bool $is_trauma
 * @property int|null $esi_level
 * @property int|null $news2_score
 * @property string|null $news2_risk_band
 * @property int|null $qsofa_score
 * @property bool $sepsis_alert
 * @property bool $stroke_alert
 * @property bool $acs_alert
 * @property array<string, mixed>|null $triage_payload
 * @property string $disposition
 */
class ErVisit extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'er_visits';

    protected $fillable = [
        'public_id',
        'organization_id',
        'hospital_id',
        'branch_id',
        'encounter_id',
        'patient_id',
        'arrival_mode',
        'is_trauma',
        'esi_level',
        'news2_score',
        'news2_risk_band',
        'qsofa_score',
        'sepsis_alert',
        'stroke_alert',
        'acs_alert',
        'triage_payload',
        'disposition',
        'arrived_at',
        'triaged_at',
        'triaged_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'is_trauma' => 'boolean',
            'sepsis_alert' => 'boolean',
            'stroke_alert' => 'boolean',
            'acs_alert' => 'boolean',
            'triage_payload' => 'array',
            'arrived_at' => 'datetime',
            'triaged_at' => 'datetime',
        ];
    }
}
