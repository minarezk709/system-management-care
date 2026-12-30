<?php

declare(strict_types=1);

arch('Shared Kernel must never depend on business modules')
    ->expect('App\Shared')
    ->not->toUse('App\Modules');

arch('Audit module must remain isolated from Tenancy and Identity')
    ->expect('App\Modules\Audit')
    ->not->toUse(['App\Modules\Tenancy', 'App\Modules\Identity']);

arch('Tenancy module must not depend on Identity')
    ->expect('App\Modules\Tenancy')
    ->not->toUse('App\Modules\Identity');

arch('All Module classes enforce strict types')
    ->expect('App\Modules')
    ->toUseStrictTypes();
