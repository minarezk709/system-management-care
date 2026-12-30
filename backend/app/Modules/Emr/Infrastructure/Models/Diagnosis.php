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
 * @property string $icd10_code
 * @property string|null $description_ar
 * @property string $description_en
 * @property string $diagnosis_type
 * @property string $clinical_status
 * @property int $recorded_by_user_id
 */
class Diagnosis extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'diagnoses';

    protected $fillable = [
        'public_id',
        'organization_id',
        'encounter_id',
        'patient_id',
        'icd10_code',
        'description_ar',
        'description_en',
        'diagnosis_type',
        'clinical_status',
        'recorded_by_user_id',
    ];
}
