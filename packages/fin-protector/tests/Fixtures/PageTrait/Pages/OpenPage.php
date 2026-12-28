<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;

/**
 * A page without the trait.
 */
class OpenPage extends Page
{
    public function content(Schema $schema): Schema
    {
        return $schema->components([Text::make('open-page-drawn')]);
    }
}
