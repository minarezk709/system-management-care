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
 * @property int $encounter_id
 * @property int $patient_id
 * @property string $note_type
 * @property string|null $subjective
 * @property string|null $objective
 * @property string|null $assessment
 * @property string|null $plan
 * @property string $status
 * @property int $author_user_id
 * @property int|null $signed_by_user_id
 * @property Carbon|null $signed_at
 */
class ClinicalNote extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'clinical_notes';

    protected $fillable = [
        'public_id',
        'organization_id',
        'encounter_id',
        'patient_id',
        'note_type',
        'subjective',
        'objective',
        'assessment',
        'plan',
        'status',
        'author_user_id',
        'signed_by_user_id',
        'signed_at',
    ];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime'];
    }

    /** @return HasMany<ClinicalAmendment, $this> */
    public function amendments(): HasMany
    {
        return $this->hasMany(ClinicalAmendment::class, 'clinical_note_id')->orderBy('amendment_version');
    }
}
