<?php

declare(strict_types=1);

namespace Acme\Audit\Enums;

use Filament\Support\Contracts\HasLabel;

enum NavigationGroup implements HasLabel
{
    case Help;

    public function getLabel(): string
    {
        return __('Help');
    }
}
