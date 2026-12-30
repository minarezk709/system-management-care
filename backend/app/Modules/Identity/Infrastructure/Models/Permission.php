<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $domain
 * @property string $resource
 * @property string $action
 * @property string $key
 * @property string|null $description_ar
 * @property string|null $description_en
 */
class Permission extends Model
{
    protected $table = 'permissions';

    protected $fillable = [
        'domain',
        'resource',
        'action',
        'key',
        'description_ar',
        'description_en',
    ];
}
