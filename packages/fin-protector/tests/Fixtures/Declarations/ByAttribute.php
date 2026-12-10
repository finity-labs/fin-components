<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;

/**
 * Every field through the attribute. ByMethods says the same through methods.
 */
#[Permissions(add: ['publish' => 'Publish post'], except: ['delete'], group: 'Blog', label: 'Posts', description: 'Articles', key: 'post')]
class ByAttribute extends Resource
{
    protected static ?string $model = Thing::class;
}
