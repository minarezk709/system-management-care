<?php

declare(strict_types=1);

namespace App\Modules\Emr\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $clinical_note_id
 * @property int $amendment_version
 * @property string $amendment_reason
 * @property string $addendum_text
 * @property int $amended_by_user_id
 * @property Carbon $amended_at
 */
class ClinicalAmendment extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    public $timestamps = false;

    protected $table = 'clinical_amendments';

    protected $fillable = [
        'public_id',
        'organization_id',
        'clinical_note_id',
        'amendment_version',
        'amendment_reason',
        'addendum_text',
        'amended_by_user_id',
        'amended_at',
    ];

    protected function casts(): array
    {
        return ['amended_at' => 'datetime'];
    }
}
