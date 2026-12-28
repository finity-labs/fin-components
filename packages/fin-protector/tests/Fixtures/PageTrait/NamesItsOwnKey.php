<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Registry\KeyResolver;

/**
 * Its description names its own permission, so it asks for its key while its
 * declaration is read.
 */
class NamesItsOwnKey extends Page
{
    public static function getPermissionDescription(): string
    {
        return 'Key: '.app(KeyResolver::class)->key(static::class);
    }
}
