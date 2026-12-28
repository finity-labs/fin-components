<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;

/**
 * A base with a rule of its own and without the trait.
 */
abstract class RuledPage extends Page
{
    public static function canAccess(): bool
    {
        return config('page-trait.rule', true);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Text::make('ruled-page-drawn')]);
    }
}
