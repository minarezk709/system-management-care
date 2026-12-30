<?php

declare(strict_types=1);

namespace App\Modules\Documents\Infrastructure\Models;

use App\Shared\Infrastructure\Tenancy\BelongsToTenant;
use App\Shared\Infrastructure\Tenancy\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property string $owner_type
 * @property string $owner_public_id
 * @property string $category
 * @property string $original_filename
 * @property string $storage_disk
 * @property string $storage_path
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $sha256_checksum
 * @property int $version
 * @property int $uploaded_by_user_id
 * @property bool $legal_hold
 */
class StoredDocument extends Model
{
    use BelongsToTenant;
    use HasPublicUuid;

    protected $table = 'stored_documents';

    protected $fillable = [
        'public_id',
        'organization_id',
        'owner_type',
        'owner_public_id',
        'category',
        'original_filename',
        'storage_disk',
        'storage_path',
        'mime_type',
        'size_bytes',
        'sha256_checksum',
        'version',
        'uploaded_by_user_id',
        'legal_hold',
    ];

    protected $hidden = ['storage_path'];

    protected function casts(): array
    {
        return [
            'legal_hold' => 'boolean',
        ];
    }
}
