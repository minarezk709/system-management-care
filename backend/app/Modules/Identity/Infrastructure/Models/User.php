<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Models;

use App\Modules\Tenancy\Infrastructure\Models\Organization;
use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $public_id
 * @property int|null $organization_id
 * @property string $name
 * @property string|null $full_name_ar
 * @property string|null $full_name_en
 * @property string $email
 * @property string|null $phone
 * @property string $locale
 * @property string $status
 * @property bool $is_super_admin
 * @property bool $mfa_enabled
 * @property string|null $mfa_secret_encrypted
 * @property string|null $mfa_recovery_codes_encrypted
 * @property Carbon|null $last_login_at
 */
class User extends Authenticatable
{
    use BelongsToTenant;
    use HasApiTokens;
    use HasPublicUuid;
    use Notifiable;

    protected $table = 'users';

    protected $fillable = [
        'public_id',
        'organization_id',
        'name',
        'full_name_ar',
        'full_name_en',
        'email',
        'phone',
        'locale',
        'status',
        'is_super_admin',
        'mfa_enabled',
        'mfa_secret_encrypted',
        'mfa_recovery_codes_encrypted',
        'password',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'mfa_secret_encrypted',
        'mfa_recovery_codes_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_super_admin' => 'boolean',
            'mfa_enabled' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return HasMany<UserRoleScope, $this> */
    public function roleScopes(): HasMany
    {
        return $this->hasMany(UserRoleScope::class, 'user_id');
    }
}
