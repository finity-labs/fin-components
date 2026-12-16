<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Editor;

use Collator;
use Filament\Facades\Filament;
use FinityLabs\FinProtector\Data\EntityEntry;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Registry\LabelResolver;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use Illuminate\Support\Str;

/**
 * What the editor draws for one guard: the panels on that guard in the
 * order they were registered, a panel's rows with no group first and then
 * its groups by label, and the permissions with no panel in a section of
 * their own at the end. Built from the registry, so in the reader's
 * language, and kept for one request, or until the registry forgets.
 *
 * A box is one of three shapes. Offered: [place of its key among the keys,
 * place of its label among the labels]. Disabled, under a name a role can
 * hold from before: [name, place of its label, reason, detail]. That is a
 * key spatie cannot use safely, a key that differs only by case from
 * another one this guard is offered, or a name made only of digits, which
 * the registry refused as a key. Disabled, with no name at all because the
 * answer was empty: [null, place of its label, reason, null].
 */
final class PermissionTree
{
    /** @var array<string, array{0: list<array<mixed>>, 1: array<string, mixed>}> by guard: what the registry held when the copy was made, and the copy */
    private array $built = [];

    public function __construct(
        private readonly PermissionRegistry $registry,
    ) {}

    /**
     * The keys a role on this guard can tick, sorted. This is the order of
     * the field's state on both sides.
     *
     * @return list<string>
     */
    public function offered(string $guard): array
    {
        return $this->build($guard)['keys'];
    }

    /**
     * The names drawn as a disabled box, with the reason: name => [reason,
     * detail]. PHP keeps a name made only of digits as a number here, so
     * read the names with strval().
     *
     * @return array<int|string, array{0: string, 1: string|int|null}>
     */
    public function disabled(string $guard): array
    {
        return $this->build($guard)['disabled'];
    }

    /**
     * What goes to the browser. $held are the names the role holds, which
     * only matter for a disabled box: it shows ticked when the role holds
     * its name.
     *
     * @param  list<string>  $held
     *
     * @return array<string, mixed>
     */
    public function for(string $guard, array $held = []): array
    {
        $tree = $this->build($guard);
        $held = array_fill_keys(array_intersect(array_map(strval(...), array_keys($tree['disabled'])), $held), true);

        return [
            'keys' => $tree['keys'],
            'labels' => $tree['labels'],
            'sections' => $tree['sections'],
            'boxes' => $tree['boxes'],
            'held' => array_map(strval(...), array_keys($held)),
        ];
    }

    /**
     * The copy is good for as long as the registry hands out the entries
     * and the permissions it was made from. It hands out others once it
     * forgot, and in another language, so the copy has no notion of a
     * language of its own. The findings need no look: no entry and no
     * permission is part of two readings, so two readings that agree on
     * both are one reading, or have none of either, and then there is
     * nothing to draw.
     *
     * @return array{keys: list<string>, disabled: array<int|string, array{0: string, 1: string|int|null}>, labels: list<string>, sections: list<array<string, mixed>>, boxes: int}
     */
    private function build(string $guard): array
    {
        $held = [$this->registry->entities(), $this->registry->permissions()];

        if (($this->built[$guard][0] ?? null) !== $held) {
            $this->built[$guard] = [$held, $this->read($guard)];
        }

        return $this->built[$guard][1];
    }

    /**
     * @return array{keys: list<string>, disabled: array<int|string, array{0: string, 1: string|int|null}>, labels: list<string>, sections: list<array<string, mixed>>, boxes: int}
     */
    private function read(string $guard): array
    {
        $unsafe = [];

        foreach ($this->registry->findings() as $finding) {
            if ($finding->type === FindingType::UnsafeKey && in_array($finding->details['reason'] ?? null, ['character', 'length'], true)) {
                $unsafe[$finding->subject] ??= [$finding->details['reason'], $finding->details['character'] ?? $finding->details['limit'] ?? null];
            }
        }

        $collator = new Collator(app('translator')->getLocale());
        $byLabel = fn (array $a, array $b): int => $collator->compare($a['label'], $b['label']) ?: strcmp($a['label'], $b['label']);
        $order = array_flip(array_keys(LabelResolver::ABILITIES));

        /** @var array<string, array{ungrouped: list<array<string, mixed>>, groups: array<string, list<array<string, mixed>>>}> $panels */
        $panels = [];

        foreach (Filament::getPanels() as $panel) {
            if ($panel->getAuthGuard() === $guard) {
                $panels[$panel->getId()] = ['ungrouped' => [], 'groups' => []];
            }
        }

        $general = ['ungrouped' => [], 'groups' => []];

        /** @var array<string, true> $inARow the keys a row drawn for this guard holds */
        $inARow = [];

        foreach ($this->registry->entities() as $entry) {
            // A row whose every key was refused is still drawn: its boxes say why.
            if (! isset($panels[$entry->entity->panel]) || ($entry->keys === [] && $entry->refused === [])) {
                continue;
            }

            $row = $this->row($entry, $order);

            foreach ($row['boxes'] as $box) {
                if ($box['key'] !== null) {
                    $inARow[$box['key']] = true;
                }
            }

            if ($entry->group === null) {
                $panels[$entry->entity->panel]['ungrouped'][] = $row;
            } else {
                $panels[$entry->entity->panel]['groups'][$entry->group][] = $row;
            }
        }

        foreach ($this->registry->permissions() as $key => $permission) {
            $own = $permission->panels;

            if ($permission->ability !== null) {
                // A key an entry also builds is drawn in that entry's row, where that row is drawn for this guard.
                if (isset($inARow[(string) $key])) {
                    continue;
                }

                // No such row here, so a custom key keeps a box of its own. The panels listed are the entry's too:
                // a key from the config alone has none of its own and goes under General, a plugin's goes on its panels of this guard.
                $own = in_array('config', $permission->sources, true) ? [] : $own;
            }

            $row = ['label' => $permission->entityLabel ?? $permission->label, 'type' => 'custom', 'boxes' => [['key' => (string) $key, 'label' => $permission->label, 'refused' => null]]];

            foreach ($own === [] ? [null] : $own as $panel) {
                if ($panel !== null && ! isset($panels[$panel])) {
                    continue;
                }

                if ($panel === null) {
                    $target = &$general;
                } else {
                    $target = &$panels[$panel];
                }

                if ($permission->group === null) {
                    $target['ungrouped'][] = $row;
                } else {
                    $target['groups'][$permission->group][] = $row;
                }

                unset($target);
            }
        }

        $unsafe += $this->caseOnly([...array_values($panels), $general]);

        $keys = [];
        $labels = [];
        $sections = [];
        $boxes = 0;

        $sectionsIn = [];

        foreach ($panels as $id => $panel) {
            $sectionsIn[] = [__('fin-protector::editor.panel', ['panel' => Str::headline($id)]), $panel];
        }

        $sectionsIn[] = [__('fin-protector::editor.general'), $general];

        foreach ($sectionsIn as $sectionIndex => [$heading, $section]) {
            if ($section['ungrouped'] === [] && $section['groups'] === []) {
                continue;
            }

            $groups = [];

            foreach ($section['groups'] as $label => $rows) {
                $groups[] = ['label' => (string) $label, 'rows' => $rows];
            }

            usort($groups, $byLabel);
            array_unshift($groups, ['label' => null, 'rows' => $section['ungrouped']]);

            $out = ['label' => $heading, 'groups' => []];

            foreach ($groups as $groupIndex => $group) {
                if ($group['rows'] === []) {
                    continue;
                }

                usort($group['rows'], $byLabel);
                $rows = [];
                $size = 0;

                foreach ($group['rows'] as $row) {
                    $cells = [];

                    foreach ($row['boxes'] as ['key' => $key, 'label' => $label, 'refused' => $refused]) {
                        $labels[$label] ??= count($labels);

                        if ($refused !== null) {
                            // A number is no key, but it is a name a role can hold from before, so its box carries it. An empty answer has no name.
                            $cells[] = [$refused[1], $labels[$label], $refused[0], $refused[1]];
                        } elseif (isset($unsafe[$key])) {
                            $cells[] = [$key, $labels[$label], $unsafe[$key][0], $unsafe[$key][1]];
                        } else {
                            $keys[$key] = true;
                            $cells[] = [$key, $labels[$label]];
                        }

                        $size++;
                    }

                    $rows[] = ['label' => $row['label'], 'type' => $row['type'], 'boxes' => $cells];
                }

                $boxes += $size;
                $out['groups'][] = ['id' => 's'.$sectionIndex.'g'.$groupIndex, 'label' => $group['label'], 'size' => $size, 'rows' => $rows];
            }

            $sections[] = $out;
        }

        $keys = array_map(strval(...), array_keys($keys));
        sort($keys, SORT_STRING);
        $index = array_flip($keys);

        // An offered box names its key by its place in the sorted list, so the keys travel once and the browser writes the state in this order.
        foreach ($sections as &$section) {
            foreach ($section['groups'] as &$group) {
                foreach ($group['rows'] as &$row) {
                    foreach ($row['boxes'] as &$cell) {
                        if (! isset($cell[2])) {
                            $cell[0] = $index[$cell[0]];
                        }
                    }
                }
            }
        }

        unset($section, $group, $row, $cell);

        return ['keys' => $keys, 'disabled' => $this->drawn($sections), 'labels' => array_map(strval(...), array_keys($labels)), 'sections' => $sections, 'boxes' => $boxes];
    }

    /**
     * The keys this guard is offered that differ from another one of them
     * only by case, each with the other spellings. A database that compares
     * names without case keeps such keys as one row, and a check on the
     * spelling that is not the row's fails, so none of them is offered, on
     * any database. A permission row belongs to one guard, so two spellings
     * that no single guard is offered are no pair.
     *
     * @param  list<array{ungrouped: list<array<string, mixed>>, groups: array<string, list<array<string, mixed>>>}>  $sections
     *
     * @return array<string, array{0: string, 1: string}>
     */
    private function caseOnly(array $sections): array
    {
        $spellings = [];

        foreach ($sections as $section) {
            foreach ([$section['ungrouped'], ...array_values($section['groups'])] as $rows) {
                foreach ($rows as $row) {
                    foreach ($row['boxes'] as $box) {
                        if ($box['key'] !== null) {
                            $spellings[mb_strtolower($box['key'])][$box['key']] = true;
                        }
                    }
                }
            }
        }

        $pairs = [];

        foreach ($spellings as $found) {
            // PHP keeps a key made only of digits as a number, and such a key has no case.
            $found = array_map(strval(...), array_keys($found));
            sort($found, SORT_STRING);

            foreach (count($found) > 1 ? $found : [] as $key) {
                $pairs[$key] = ['case', implode(', ', array_diff($found, [$key]))];
            }
        }

        return $pairs;
    }

    /**
     * @param  array<string, int>  $order
     *
     * @return array{label: string, type: string, boxes: list<array{key: string|null, label: string, refused: array{0: string, 1: string|null}|null}>}
     */
    private function row(EntityEntry $entry, array $order): array
    {
        // Every ability with a key, and every one whose key the registry refused, in the order the class declares them.
        $declared = array_values(array_filter($entry->entity->abilities, fn (int|string $ability): bool => isset($entry->keys[$ability]) || isset($entry->refused[$ability])));
        $abilities = $declared;

        // Filament's twelve in one fixed order, then what a class added, as declared.
        usort($abilities, fn (string $a, string $b): int => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX) ?: array_search($a, $declared, true) <=> array_search($b, $declared, true));

        return [
            'label' => $entry->label,
            'type' => $entry->entity->type->value,
            'boxes' => array_map(fn (string $ability): array => isset($entry->keys[$ability])
                ? ['key' => $entry->keys[$ability], 'label' => $entry->abilityLabels[$ability], 'refused' => null]
                : ['key' => null, 'label' => $entry->refused[$ability]['label'], 'refused' => [$entry->refused[$ability]['reason'], $entry->refused[$ability]['key']]], $abilities),
        ];
    }

    /**
     * The names of the disabled boxes that were drawn, each with its reason.
     *
     * @param  list<array<string, mixed>>  $sections
     *
     * @return array<int|string, array{0: string, 1: string|int|null}>
     */
    private function drawn(array $sections): array
    {
        $drawn = [];

        foreach ($sections as $section) {
            foreach ($section['groups'] as $group) {
                foreach ($group['rows'] as $row) {
                    foreach ($row['boxes'] as $cell) {
                        if (isset($cell[2]) && $cell[0] !== null) {
                            $drawn[$cell[0]] = [$cell[2], $cell[3]];
                        }
                    }
                }
            }
        }

        return $drawn;
    }
}
