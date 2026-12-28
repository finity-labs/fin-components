<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * A page in the closed cluster, with the trait too.
 */
class InsideClosed extends Page
{
    use RequiresPermission;

    protected static ?string $cluster = HubCluster::class;

    public function content(Schema $schema): Schema
    {
        return $schema->components([Text::make('inside-closed-drawn')]);
    }
}
