<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Infolists\Components;

use Filament\Infolists\Components\Entry;
use FinityLabs\FinProtector\Editor\Concerns\DrawsPermissionTree;

/**
 * A role's permissions, shown and not edited: the editor's tree, with an
 * icon in place of each box. The search, the filters, the tabs and
 * "Open all" work as in the editor, and nothing is sent.
 */
class PermissionsEntry extends Entry
{
    use DrawsPermissionTree;

    protected string $view = 'fin-protector::infolists.components.permissions-entry';

    /**
     * The keys the role holds among those the tree offers, as the field's
     * state would list them.
     *
     * @return list<string>
     */
    public function getHeldKeys(): array
    {
        return array_values(array_intersect($this->getOfferedKeys(), $this->getHeldNames()));
    }
}
