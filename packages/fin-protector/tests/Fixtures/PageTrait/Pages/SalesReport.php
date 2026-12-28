<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages;

use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Concerns\RequiresPermission;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\ClosedStats;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\FooterStats;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\LazyStats;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\OpenStats;

/**
 * The whole of it: a declaration beside the trait, widgets above and below,
 * and two actions for the added ability. What runs leaves a row, so a test
 * sees it whatever the answer was.
 */
#[Permissions(add: ['export' => 'Export'], group: 'Reports', label: 'Sales')]
class SalesReport extends Page
{
    use RequiresPermission;

    public function content(Schema $schema): Schema
    {
        return $schema->components([Text::make('sales-report-drawn')]);
    }

    public function click(): void
    {
        Thing::create(['name' => 'click']);
    }

    protected function getHeaderWidgets(): array
    {
        return [ClosedStats::class, OpenStats::class];
    }

    protected function getFooterWidgets(): array
    {
        return [FooterStats::class, LazyStats::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export now')
                ->visible(fn (): bool => static::hasPermission('export'))
                ->action(fn () => Thing::create(['name' => 'export'])),
            Action::make('send')
                ->label('Send now')
                ->authorize(static::permissionKey('export'))
                ->action(fn () => Thing::create(['name' => 'send'])),
        ];
    }
}
