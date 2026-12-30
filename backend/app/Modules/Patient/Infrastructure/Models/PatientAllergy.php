<?php

declare(strict_types=1);

namespace App\Modules\Patient\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $patient_id
 * @property string $allergen_type
 * @property string $substance
 * @property string|null $reaction
 * @property string $severity
 * @property string $status
 * @property int $recorded_by_user_id
 */
class PatientAllergy extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'patient_allergies';

    protected $fillable = [
        'public_id',
        'organization_id',
        'patient_id',
        'allergen_type',
        'substance',
        'reaction',
        'severity',
        'status',
        'recorded_by_user_id',
    ];
}
