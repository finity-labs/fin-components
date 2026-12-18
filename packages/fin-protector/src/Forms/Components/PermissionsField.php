<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Forms\Components;

use Closure;
use Filament\Facades\Filament;
use Filament\Forms\Components\Field;
use FinityLabs\FinProtector\Data\Finding;
use FinityLabs\FinProtector\Editor\CollisionLines;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Roles\RolePermissionWriter;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\ValidatorAwareRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Validator;
use Spatie\Permission\PermissionRegistrar;

/**
 * A role's permissions as one field. Its state is a sorted list of keys, it
 * loads and saves through the form, and the role's own columns never see
 * the list.
 */
class PermissionsField extends Field
{
    public const OPEN_GROUPS_UP_TO = 500;

    public const NAMES_REFUSED_KEYS_UP_TO = 10;

    protected string $view = 'fin-protector::forms.components.permissions-field';

    protected int|Closure $openGroupsUpTo = self::OPEN_GROUPS_UP_TO;

    protected string|Closure|null $guard = null;

    /** @var array{0: Model, 1: list<string>, 2: list<string>}|null the record, the names it holds on its own guard, and its rows of other guards as "name (guard)", read once for as long as this field object lives, which is one request */
    protected ?array $heldNames = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->default([]);

        // Out of the data the page saves the role with. The field is still validated.
        $this->dehydrated(false);

        $this->loadStateFromRelationshipsUsing(static function (PermissionsField $component): void {
            // The state is loaded from the table as it is now, whatever was read earlier in the request.
            $component->heldNames = null;
            $component->state(array_values(array_intersect($component->getOfferedKeys(), $component->getHeldNames())));
        });

        $this->saveRelationshipsUsing(static function (PermissionsField $component, Model $record, mixed $state): void {
            // What is no list gives nothing and takes nothing. The rule refuses it first on a page that validates.
            if (! is_array($state) || ! array_is_list($state)) {
                return;
            }

            // Written against the role's own guard, whatever guard the field drew for: a key that guard is not offered is neither given nor created.
            $offered = array_values(array_intersect($component->getOfferedKeys(), app(PermissionTree::class)->offered((string) $record->getAttribute('guard_name'))));

            app(RolePermissionWriter::class)->apply($record, $state, $offered);
        });

        $this->rule(static fn (PermissionsField $component): ValidationRule => new class($component) implements ValidationRule, ValidatorAwareRule
        {
            /**
             * Laravel runs no other kind of rule on a null under "nullable"
             * or on an empty string, and neither of the two is a list.
             */
            public bool $implicit = true;

            private Validator $validator;

            public function __construct(
                private readonly PermissionsField $component,
            ) {}

            public function setValidator(Validator $validator): static
            {
                $this->validator = $validator;

                return $this;
            }

            public function validate(string $attribute, mixed $value, Closure $fail): void
            {
                if (! is_array($value) || ! array_is_list($value)) {
                    $fail(__('fin-protector::editor.validation.list'));

                    return;
                }

                // A role with no guard has no permissions of its own to give. Said here, since the save would write nothing and say it worked.
                if ($value !== [] && $this->component->hasRecordWithoutGuard()) {
                    $fail(__('fin-protector::editor.validation.no_guard'));

                    return;
                }

                $offered = $this->component->getOfferedKeys();
                $refused = [];

                foreach ($value as $key) {
                    if (! is_string($key) || ! in_array($key, $offered, true)) {
                        // By name, so a page that was left open says which box is gone. What is no text has no name, only a type.
                        $refused[] = is_string($key) ? $key : get_debug_type($key);
                    }
                }

                // A host that allowed HTML in this field's messages has the names printed as text all the same.
                $refused = array_values(array_unique($this->component->areHtmlValidationMessagesAllowed() ? array_map(e(...), $refused) : $refused));

                if ($refused !== []) {
                    // The first few by name and the rest as a number: a page left open across a change of the key settings posts every key it has.
                    $named = implode(', ', array_slice($refused, 0, PermissionsField::NAMES_REFUSED_KEYS_UP_TO));
                    $more = count($refused) - PermissionsField::NAMES_REFUSED_KEYS_UP_TO;

                    // Put among the validator's messages by hand. In a message handed to $fail Laravel fills in its own placeholders, and a posted name may hold ":attribute".
                    $this->validator->errors()->add($attribute, $more > 0
                        ? trans_choice('fin-protector::editor.validation.not_offered_more', $more, ['keys' => $named, 'count' => $more])
                        : trans_choice('fin-protector::editor.validation.not_offered', count($refused), ['keys' => $named]));

                    return;
                }

                // A save writes only what it offered. Where the database holds a ticked key in another spelling and takes the two for one name, the writer would give that row.
                $stored = $this->component->getOtherSpellingsStored($value);

                if ($stored !== []) {
                    $this->validator->errors()->add($attribute, trans_choice('fin-protector::editor.validation.other_spelling', count($stored), ['names' => implode(', ', $this->component->areHtmlValidationMessagesAllowed() ? array_map(e(...), $stored) : $stored)]));
                }
            }
        });
    }

    /**
     * A form filled by hand from an array that leaves the field out has no
     * state for it. Nothing ticked is an empty list, and the rule refuses
     * anything else. Done here and not in a hook, since a page that gives
     * the field a hook of its own for this moment replaces any other. Done
     * before that hook runs, so a hook that takes only a list is handed
     * one, and never after it: what a host's hook leaves that is no list,
     * nothing at all included, stays as it is for the rule to refuse.
     */
    public function callAfterStateHydrated(): static
    {
        if ($this->getRawState() === null) {
            $this->state([]);
        }

        return parent::callAfterStateHydrated();
    }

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
     * The names the database holds, on the guard these keys would be
     * written for, that it matches to one of the keys and that are not
     * exactly one of them. The database is asked, so whatever its column
     * folds counts: case, and on MySQL accents too. Empty on a column that
     * compares exactly.
     *
     * @param  list<string>  $keys
     *
     * @return list<string>
     */
    public function getOtherSpellingsStored(array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        $record = $this->getRecord();
        $own = $record instanceof Model && $record->exists ? $record->getAttribute('guard_name') : null;
        $stored = app(PermissionRegistrar::class)->getPermissionClass()::query()
            ->where('guard_name', is_string($own) && $own !== '' ? $own : $this->getGuard())
            ->whereIn('name', $keys)
            ->toBase()
            ->pluck('name')
            ->all();

        $other = array_values(array_diff(array_map(strval(...), $stored), $keys));
        sort($other, SORT_STRING);

        return $other;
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
