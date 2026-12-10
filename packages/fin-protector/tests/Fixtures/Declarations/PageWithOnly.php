<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Declarations;

use Filament\Pages\Page;
use FinityLabs\FinProtector\Attributes\Permissions;

/**
 * only and except on a page, where they have no effect. add still works.
 */
#[Permissions(only: ['view'], except: ['view'], add: ['save'])]
class PageWithOnly extends Page {}
