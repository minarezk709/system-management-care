<?php

declare(strict_types=1);

namespace App\Modules\Patient\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $patient_id
 * @property string $name
 * @property string $relationship
 * @property string $phone
 * @property bool $is_next_of_kin
 */
class PatientContact extends Model
{
    use BelongsToTenant;

    protected $table = 'patient_contacts';

    protected $fillable = [
        'organization_id',
        'patient_id',
        'name',
        'relationship',
        'phone',
        'is_next_of_kin',
    ];

    protected function casts(): array
    {
        return ['is_next_of_kin' => 'boolean'];
    }
}
