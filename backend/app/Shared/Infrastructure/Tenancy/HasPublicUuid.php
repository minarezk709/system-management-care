<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Tenancy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

trait HasPublicUuid
{
    protected static function bootHasPublicUuid(): void
    {
        static::creating(function (Model $model): void {
            if (empty($model->getAttribute('public_id'))) {
                $model->setAttribute('public_id', Str::uuid7()->toString());
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
