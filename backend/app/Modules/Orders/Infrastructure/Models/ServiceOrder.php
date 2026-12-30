<?php

declare(strict_types=1);

namespace App\Modules\Orders\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $hospital_id
 * @property int $branch_id
 * @property int $encounter_id
 * @property int $patient_id
 * @property string $order_number
 * @property string $order_category
 * @property string $priority
 * @property string $status
 * @property string|null $clinical_indication
 * @property int $ordered_by_user_id
 * @property Carbon $ordered_at
 */
class ServiceOrder extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'service_orders';

    protected $fillable = [
        'public_id',
        'organization_id',
        'hospital_id',
        'branch_id',
        'encounter_id',
        'patient_id',
        'order_number',
        'order_category',
        'priority',
        'status',
        'clinical_indication',
        'ordered_by_user_id',
        'ordered_at',
    ];

    protected function casts(): array
    {
        return ['ordered_at' => 'datetime'];
    }

    /** @return HasMany<ServiceOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ServiceOrderItem::class, 'service_order_id');
    }
}
