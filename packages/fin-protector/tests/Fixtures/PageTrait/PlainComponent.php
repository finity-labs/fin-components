<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\PageTrait;

use FinityLabs\FinProtector\Concerns\RequiresPermission;
use Livewire\Component;

/**
 * A Livewire component of the app's own, on no panel.
 */
class PlainComponent extends Component
{
    use RequiresPermission;

    public function render(): string
    {
        return '<div>plain-component-drawn</div>';
    }
}
