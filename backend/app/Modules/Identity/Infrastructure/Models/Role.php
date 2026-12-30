<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $public_id
 * @property int|null $organization_id
 * @property string $slug
 * @property string $name_ar
 * @property string $name_en
 * @property string $default_data_scope
 * @property bool $is_system
 * @property bool $is_read_only
 */
class Role extends Model
{
    use HasPublicUuid;

    protected $table = 'roles';

    protected $fillable = [
        'public_id',
        'organization_id',
        'slug',
        'name_ar',
        'name_en',
        'default_data_scope',
        'is_system',
        'is_read_only',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'is_read_only' => 'boolean',
        ];
    }

    /** @return BelongsToMany<Permission, $this> */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions', 'role_id', 'permission_id')
            ->withPivot('constraints')
            ->withTimestamps();
    }
}
