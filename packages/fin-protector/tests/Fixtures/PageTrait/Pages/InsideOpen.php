<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;

/**
 * A page in the closed cluster, without the trait.
 */
class InsideOpen extends Page
{
    protected static ?string $cluster = HubCluster::class;

    public function content(Schema $schema): Schema
    {
        return $schema->components([Text::make('inside-open-drawn')]);
    }
}
