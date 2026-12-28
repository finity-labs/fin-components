<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use FinityLabs\FinProtector\Concerns\RequiresPermission;

/**
 * One base with the trait, for each page that extends it.
 */
abstract class SharedBase extends Page
{
    use RequiresPermission;

    public function content(Schema $schema): Schema
    {
        return $schema->components([Text::make('shared-base-drawn')]);
    }
}
