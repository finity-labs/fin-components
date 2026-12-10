<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Keys;

use Filament\Resources\Resource;
use FinityLabs\FinProtector\Tests\Fixtures\Enums\PlainGroup;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * An enum group with no label of its own, and a navigation label that is
 * HTML.
 */
class UnusualResource extends Resource
{
    protected static ?string $model = Thing::class;

    protected static string|UnitEnum|null $navigationGroup = PlainGroup::Warehouse;

    public static function getNavigationLabel(): string|Htmlable
    {
        return new HtmlString('<b>Things</b> &amp; more');
    }
}
