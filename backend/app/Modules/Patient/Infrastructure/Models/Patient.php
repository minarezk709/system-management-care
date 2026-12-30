<?php

declare(strict_types=1);

namespace App\Modules\Patient\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property string $mrn
 * @property string|null $national_id
 * @property string|null $passport_number
 * @property string $full_name_ar
 * @property string|null $full_name_en
 * @property Carbon|null $date_of_birth
 * @property string $gender
 * @property string|null $phone_primary
 * @property string|null $email
 * @property string|null $address_ar
 * @property string|null $address_en
 * @property string $blood_group
 * @property bool $is_anonymous
 * @property string $qr_token
 * @property string $status
 * @property int|null $merged_into_patient_id
 * @property Carbon|null $deceased_at
 */
class Patient extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'patients';

    protected $fillable = [
        'public_id',
        'organization_id',
        'mrn',
        'national_id',
        'passport_number',
        'full_name_ar',
        'full_name_en',
        'date_of_birth',
        'gender',
        'phone_primary',
        'email',
        'address_ar',
        'address_en',
        'blood_group',
        'is_anonymous',
        'qr_token',
        'status',
        'merged_into_patient_id',
        'deceased_at',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date:Y-m-d',
            'is_anonymous' => 'boolean',
            'deceased_at' => 'datetime',
        ];
    }

    /** @return HasMany<PatientContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(PatientContact::class, 'patient_id');
    }

    /** @return HasMany<PatientAllergy, $this> */
    public function allergies(): HasMany
    {
        return $this->hasMany(PatientAllergy::class, 'patient_id');
    }
}
