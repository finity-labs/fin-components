<?php

declare(strict_types=1);

namespace Acme\Audit\Resources\Entries;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\User;

/**
 * A resource of a third-party package on a model of the app.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;
}
