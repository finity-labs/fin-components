<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Editor\Concerns;

use Closure;
use Filament\Facades\Filament;
use FinityLabs\FinProtector\Data\Finding;
use FinityLabs\FinProtector\Editor\CollisionLines;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Enums\TreeLayout;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Forms\Components\PermissionsField;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use Illuminate\Database\Eloquent\Model;

/**
 * What the role's permission tree is drawn from, for the field that edits
 * it and for the entry that shows it: the guard, the names the role holds,
 * the tree, the tab it opens on, its layout and spacing, and the notices
 * around it.
 */
trait DrawsPermissionTree
{
    protected int|Closure $openGroupsUpTo = PermissionsField::OPEN_GROUPS_UP_TO;

    protected string|Closure|null $guard = null;

    /** @var array{0: Model, 1: list<string>, 2: list<string>}|null the record, the names it holds on its own guard, and its rows of other guards as "name (guard)", read once for as long as this component object lives, which is one request */
    protected ?array $heldNames = null;

    /**
     * Up to this many boxes every group starts open. Above it every group
     * starts closed.
     */
    public function openGroupsUpTo(int|Closure $boxes): static
    {
        $this->openGroupsUpTo = $boxes;

        return $this;
    }

    public function getOpenGroupsUpTo(): int
    {
        return (int) $this->evaluate($this->openGroupsUpTo);
    }

    /**
     * The guard the editor draws and validates for. Without it the field
     * reads the record's, and for a role that does not exist yet, or a
     * record that has none, the current panel's. A save always writes
     * against the role's own guard.
     */
    public function guard(string|Closure|null $guard): static
    {
        $this->guard = $guard;

        return $this;
    }

    public function getGuard(): string
    {
        $record = $this->getRecord();
        $own = $record instanceof Model && $record->exists ? $record->getAttribute('guard_name') : null;

        return $this->evaluate($this->guard)
            ?? (is_string($own) && $own !== '' ? $own : null)
            ?? Filament::getAuthGuard();
    }

    /**
     * Whether the field edits a saved role whose guard is empty. Nothing
     * of spatie's writes one, and a row from elsewhere can have it.
     */
    public function hasRecordWithoutGuard(): bool
    {
        $record = $this->getRecord();

        return $record instanceof Model && $record->exists && in_array($record->getAttribute('guard_name'), [null, ''], true);
    }

    /**
     * @return list<string>
     */
    public function getOfferedKeys(): array
    {
        return app(PermissionTree::class)->offered($this->getGuard());
    }

    /**
     * Every permission name the role holds on its own guard, read by exact
     * name. Its rows of other guards are kept apart, for the line about
     * unlisted names. The state, the disabled boxes and that line all ask
     * for it, and the table is read once for them.
     *
     * @return list<string>
     */
    public function getHeldNames(): array
    {
        $record = $this->getRecord();

        if (! $record instanceof Model || ! $record->exists || ! method_exists($record, 'permissions')) {
            return [];
        }

        if (($this->heldNames[0] ?? null) !== $record) {
            $guard = (string) $record->getAttribute('guard_name');
            $own = $foreign = [];

            // A row of another guard is held and is not this role's to tick: it is named with its guard and is never part of the state.
            foreach ($record->permissions()->toBase()->get(['name', 'guard_name']) as $row) {
                if ((string) $row->guard_name === $guard) {
                    $own[] = (string) $row->name;
                } else {
                    $foreign[] = $row->name.' ('.$row->guard_name.')';
                }
            }

            $this->heldNames = [$record, $own, $foreign];
        }

        return $this->heldNames[1];
    }

    /**
     * @return array<string, mixed>
     */
    public function getTree(): array
    {
        return app(PermissionTree::class)->for($this->getGuard(), $this->getHeldNames(), $this->isShowingDeclarationMistakes());
    }

    /**
     * The tab the editor opens on: the section of the panel the screen is
     * in, or the first where that panel is not among them.
     */
    public function getOpenTab(): int
    {
        $panel = Filament::getCurrentPanel()?->getId();
        $tab = $panel === null ? false : array_search($panel, array_column($this->getTree()['sections'], 'panel'), true);

        return is_int($tab) ? $tab : 0;
    }

    /**
     * How the tree is drawn: the layout the plugin of the panel the screen
     * is in sets, else the config's, else the matrix. A value nobody knows
     * counts as unset.
     */
    public function getTreeLayout(): TreeLayout
    {
        $configured = config('fin-protector.editor.layout');

        return FinProtectorPlugin::on()?->getEditorLayout()
            ?? (is_string($configured) ? TreeLayout::tryFrom($configured) : null)
            ?? TreeLayout::Matrix;
    }

    /**
     * Whether the tree uses the tighter spacing: as the plugin of the panel
     * the screen is in says, else as the config's value reads, else not.
     */
    public function isCompactTree(): bool
    {
        return FinProtectorPlugin::on()?->isCompactEditor() ?? (bool) config('fin-protector.editor.compact');
    }

    /**
     * What the role holds that the editor does not list, sorted.
     *
     * @return list<string>
     */
    public function getUnlistedNames(): array
    {
        $tree = app(PermissionTree::class);
        $guard = $this->getGuard();
        $listed = [...$tree->offered($guard), ...array_map(strval(...), array_keys($tree->disabled($guard)))];
        $unlisted = [...array_values(array_diff($this->getHeldNames(), $listed)), ...($this->heldNames[2] ?? [])];
        sort($unlisted, SORT_STRING);

        return $unlisted;
    }

    /**
     * A sentence about the boxes for each collision, shown with debug on
     * or off. Each entry also carries the line about its fix, which the
     * view shows to a developer only.
     *
     * @return list<array{line: string, count: int, parameters: array<string, string>, sources: list<string>, fix: string}>
     */
    public function getCollisionLines(): array
    {
        return app(CollisionLines::class)->for($this->getGuard());
    }

    /**
     * Whether the notice for developers is shown at all: only with debug on.
     */
    public function isShowingDeclarationMistakes(): bool
    {
        return (bool) config('app.debug');
    }

    /**
     * Declaration mistakes, for the developer: only with debug on.
     *
     * @return list<Finding>
     */
    public function getFindings(): array
    {
        return $this->isShowingDeclarationMistakes() ? app(PermissionRegistry::class)->findings() : [];
    }
}
