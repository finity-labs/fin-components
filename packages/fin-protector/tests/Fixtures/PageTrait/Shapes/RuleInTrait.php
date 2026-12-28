<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;

use Filament\Pages\Page;

/**
 * The rule is another trait's.
 */
class RuleInTrait extends Page
{
    use OtherRule;
}
