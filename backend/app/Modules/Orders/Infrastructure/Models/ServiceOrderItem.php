<?php

declare(strict_types=1);

namespace App\Modules\Orders\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $service_order_id
 * @property string $item_code
 * @property string|null $item_name_ar
 * @property string $item_name_en
 * @property string $quantity
 * @property string|null $dosage_instructions
 * @property string $status
 */
class ServiceOrderItem extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'service_order_items';

    protected $fillable = [
        'public_id',
        'organization_id',
        'service_order_id',
        'item_code',
        'item_name_ar',
        'item_name_en',
        'quantity',
        'dosage_instructions',
        'status',
    ];
}
