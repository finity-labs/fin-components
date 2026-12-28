<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * A page that has written a method of its own under the name of the trait's
 * helper. It says yes to everybody.
 */
class OwnHelper extends Page
{
    use RequiresPermission;

    public static function hasPermission(string $ability = 'view'): bool
    {
        return true;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Text::make('own-helper-drawn')]);
    }
}
