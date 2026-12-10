<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Keys;

use Filament\Pages\Page;

/**
 * A page that gives its one ability an exact key through the static method.
 */
class KeysByMethod extends Page
{
    /**
     * @return array<string, string>
     */
    public static function getPermissionKeys(): array
    {
        return ['view' => 'reports.sales'];
    }
}
