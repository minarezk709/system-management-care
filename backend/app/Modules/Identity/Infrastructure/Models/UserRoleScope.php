<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Models;

use App\Modules\Tenancy\Infrastructure\Models\Branch;
use App\Modules\Tenancy\Infrastructure\Models\Department;
use App\Modules\Tenancy\Infrastructure\Models\Hospital;
use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property int $role_id
 * @property int|null $hospital_id
 * @property int|null $branch_id
 * @property int|null $department_id
 * @property string $data_scope_level
 * @property array<string, mixed>|null $extra_constraints
 */
class UserRoleScope extends Model
{
    use BelongsToTenant;

    protected $table = 'user_role_scopes';

    protected $fillable = [
        'organization_id',
        'user_id',
        'role_id',
        'hospital_id',
        'branch_id',
        'department_id',
        'data_scope_level',
        'extra_constraints',
    ];

    protected function casts(): array
    {
        return [
            'extra_constraints' => 'array',
        ];
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<Hospital, $this> */
    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
