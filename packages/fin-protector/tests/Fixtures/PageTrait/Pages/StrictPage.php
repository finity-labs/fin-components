<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * A page with a rule of its own beside the permission. A test turns the rule
 * off in the config.
 */
class StrictPage extends Page
{
    use RequiresPermission;

    public static function canAccess(): bool
    {
        return static::hasPermission() && config('page-trait.rule', true);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Text::make('strict-page-drawn')]);
    }
}
