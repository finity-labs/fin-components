<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests;

use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Alike\LowerPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Alike\UpperPanelProvider;

/**
 * The panels of the panel access tests and two more on the default guard,
 * MyPanel and my_panel, whose ids build one and the same access key.
 */
class AlikePanelsTestCase extends PanelAccessTestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), UpperPanelProvider::class, LowerPanelProvider::class];
    }
}
