<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Editor;

use Collator;
use Filament\Facades\Filament;
use FinityLabs\FinProtector\Data\AccessReport;
use FinityLabs\FinProtector\Data\EntityEntry;
use FinityLabs\FinProtector\Data\Permission;
use FinityLabs\FinProtector\Data\PolicyReport;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Enums\PolicyGap;
use FinityLabs\FinProtector\Enums\PolicyState;
use FinityLabs\FinProtector\Registry\LabelResolver;
use FinityLabs\FinProtector\Registry\PackageLocator;
use FinityLabs\FinProtector\Registry\PanelAccessInspector;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use Illuminate\Support\Arr;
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
 *
 * A section names its panel, and General none. A row names the package its
 * class or its plugin comes from, and nothing when it is the app's own. In
 * a group the app's rows come first, then each package's together, each by
 * label. A group with a heading whose every row comes from one package
 * names that package. The tree lists the types and the packages its rows
 * have, for the filters: the types in one order, the app first as an empty
 * name, then the packages as the reader's language sorts them.
 *
 * Where a box goes is said here, not guessed from its label in the browser.
 * A resource row has places: for each of its boxes, the place of its
 * ability among Filament's twelve, or -1 for any other ability. A group has
 * columns: the places its resource rows have, each once, in Filament's
 * order. The tree has heads: for each of the twelve, the place among the
 * labels of the word its column is headed by, from the label resolver the
 * config names.
 *
 * A widget only pages and resources show has no row. Its boxes follow the
 * own boxes of each such row, whose field widgets says where they begin and
 * of which type they are. What stands under one of them, its description
 * and its mark, is in the row's notes, by the place of the box.
 */
final class PermissionTree
{
    /** @var array<string, array{0: list<array<mixed>>, 1: array<string, mixed>}> by guard: what the registry held when the copy was made, and the copy */
    private array $built = [];

    public function __construct(
        private readonly PermissionRegistry $registry,
        private readonly PackageLocator $packages,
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
    public function for(string $guard, array $held = [], bool $withDetail = false): array
    {
        $tree = $this->build($guard);
        $held = array_fill_keys(array_intersect(array_map(strval(...), array_keys($tree['disabled'])), $held), true);

        return [
            'keys' => $tree['keys'],
            'labels' => $tree['labels'],
            // What a policy does not cover and why is for the developer. When it is not asked for, no row says where its lines would be either.
            'sections' => $withDetail ? $tree['sections'] : $tree['plain'],
            'boxes' => $tree['boxes'],
            'held' => array_map(strval(...), array_keys($held)),
            'details' => $withDetail ? $tree['details'] : [],
            'types' => $tree['types'],
            'packages' => $tree['packages'],
            'heads' => $tree['heads'],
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
     * @return array{keys: list<string>, disabled: array<int|string, array{0: string, 1: string|int|null}>, labels: list<string>, sections: list<array<string, mixed>>, plain: list<array<string, mixed>>, boxes: int, details: list<list<string>>, types: list<string>, packages: list<string>, heads: list<int>}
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
     * @return array{keys: list<string>, disabled: array<int|string, array{0: string, 1: string|int|null}>, labels: list<string>, sections: list<array<string, mixed>>, plain: list<array<string, mixed>>, boxes: int, details: list<list<string>>, types: list<string>, packages: list<string>, heads: list<int>}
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
        // A group's rows: the app's own first, then each package's together, the packages as the Package filter lists them, and by label inside each.
        $byPackage = fn (array $a, array $b): int => (($a['package'] ?? null) !== null) <=> (($b['package'] ?? null) !== null)
            ?: ($collator->compare($a['package'] ?? '', $b['package'] ?? '') ?: strcmp($a['package'] ?? '', $b['package'] ?? ''))
            ?: $byLabel($a, $b);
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

        // A row whose every key was refused is still drawn: its boxes say why.
        $entries = array_filter($this->registry->entities(), fn (EntityEntry $entry): bool => isset($panels[$entry->entity->panel]) && ($entry->keys !== [] || $entry->refused !== []));
        $widgets = $this->widgetsInRows($entries, $order);

        foreach ($entries as $entry) {
            $place = $entry->entity->panel."\0".$entry->entity->class;

            if (isset($widgets['drawn'][$place])) {
                continue;
            }

            $row = $this->row($entry, $order);

            // The boxes of its widgets follow its own, and say so: the browser gives each a line, and the Widget filter finds them.
            if (isset($widgets['of'][$place])) {
                $row['widgets'] = count($row['boxes']);
                array_push($row['boxes'], ...$widgets['of'][$place]);
            }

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

        // A panel's access permission: one box, first on the panel's own tab and above every group, whatever else names its key.
        $inspector = app(PanelAccessInspector::class);

        foreach ($this->registry->permissions() as $key => $permission) {
            foreach ($permission->accessOf as $panel) {
                if (! isset($panels[$panel])) {
                    continue;
                }

                $label = $permission->ability === null ? $permission->label : __('fin-protector::editor.access.label');

                $panels[$panel]['ungrouped'][] = [
                    'label' => $label,
                    'type' => 'custom',
                    'opens' => true,
                    'unasked' => ! PanelAccessInspector::asks($inspector->inspect(Filament::getPanel($panel), (string) $key)),
                    'description' => $permission->ability === null ? $permission->description : null,
                    'package' => null,
                    'boxes' => [['key' => (string) $key, 'label' => $label, 'refused' => null]],
                ];
            }
        }

        foreach ($this->registry->permissions() as $key => $permission) {
            $own = $permission->panels;

            // The row above stands for it where a panel it opens is on this guard: there a key from the config alone has no box under General.
            // On a guard with none of those panels it is what it was declared as.
            if (array_intersect($permission->accessOf, array_map(strval(...), array_keys($panels))) !== []) {
                $own = array_values(array_diff($own, $permission->accessOf));

                if ($own === [] || $permission->ability !== null) {
                    continue;
                }
            }

            if ($permission->ability !== null) {
                // A key an entry also builds is drawn in that entry's row, where that row is drawn for this guard.
                if (isset($inARow[(string) $key])) {
                    continue;
                }

                // No such row here, so a custom key keeps a box of its own. The panels listed are the entry's too:
                // a key from the config alone has none of its own and goes under General, a plugin's goes on its panels of this guard.
                $own = in_array('config', $permission->sources, true) ? [] : $own;
            }

            $row = ['label' => $permission->entityLabel ?? $permission->label, 'type' => 'custom', 'description' => $permission->description, 'package' => $this->packageOf($permission), 'boxes' => [['key' => (string) $key, 'label' => $permission->label, 'refused' => null]]];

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
            $sectionsIn[] = [__('fin-protector::editor.panel', ['panel' => Str::headline($id)]), $panel, Filament::getPanel($id)->isAuthorizationStrict(), (string) $id];
        }

        $sectionsIn[] = [__('fin-protector::editor.general'), $general, false, null];

        $details = [];
        $types = [];
        $packages = [];

        foreach ($sectionsIn as $sectionIndex => [$heading, $section, $isStrict, $panelId]) {
            if ($section['ungrouped'] === [] && $section['groups'] === []) {
                continue;
            }

            $groups = [];

            foreach ($section['groups'] as $label => $rows) {
                $groups[] = ['label' => (string) $label, 'rows' => $rows];
            }

            usort($groups, $byLabel);
            // The row that opens the panel is a group of its own, the first and with no heading: every layout draws a row of one box after its group's other rows.
            $opens = static fn (array $row): bool => $row['opens'] ?? false;
            array_unshift($groups, ['label' => null, 'rows' => array_values(array_filter($section['ungrouped'], static fn (array $row): bool => ! $opens($row)))]);
            array_unshift($groups, ['label' => null, 'rows' => array_values(array_filter($section['ungrouped'], $opens))]);

            $out = ['label' => $heading, 'panel' => $panelId, 'groups' => []];

            foreach ($groups as $groupIndex => $group) {
                if ($group['rows'] === []) {
                    continue;
                }

                usort($group['rows'], $byPackage);
                $rows = [];
                $size = 0;
                /** @var array<int, true> $columns */
                $columns = [];
                $labelled = array_count_values(array_map(fn (array $row): string => $row['label'], array_filter($group['rows'], fn (array $row): bool => isset($row['class']))));

                foreach ($group['rows'] as $row) {
                    $cells = $notes = [];

                    foreach ($row['boxes'] as $box) {
                        ['key' => $key, 'label' => $label, 'refused' => $refused] = $box;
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

                        // The lines of a widget's box are its own, not the row's.
                        if (($box['notes'] ?? []) !== []) {
                            $notes[count($cells) - 1] = $box['notes'];
                        }

                        $size++;
                    }

                    $line = ['label' => $row['label'], 'type' => $row['type'], 'boxes' => $cells];

                    // Where the boxes of the row's widgets begin, and the lines that stand under one of them. The script knows no type by name, so it is told this one.
                    if (isset($row['widgets'])) {
                        $line['widgets'] = ['type' => 'widget', 'from' => $row['widgets']];
                        $types['widget'] = true;
                    }

                    if ($notes !== []) {
                        $line['notes'] = $notes;
                    }

                    $types[$row['type']] = true;

                    // Only a resource row sits in the columns. A page, a widget or a custom permission has boxes of no ability of Filament's.
                    if ($row['type'] === 'resource') {
                        $line['places'] = $row['places'];

                        foreach ($row['places'] as $place) {
                            if ($place >= 0) {
                                $columns[$place] = true;
                            }
                        }
                    }
                    $packages[$row['package'] ?? ''] = true;

                    // The app's own row names no package, so the tree carries no name for it.
                    if (($row['package'] ?? null) !== null) {
                        $line['package'] = $row['package'];
                    }

                    if (is_string($row['description'] ?? null) && $row['description'] !== '') {
                        $line['description'] = $row['description'];
                    }

                    if (isset($row['class'])) {
                        $line['class'] = $row['class'];

                        // Two rows of one group under one label are told apart by their class names.
                        if ($labelled[$row['label']] > 1) {
                            $line['twin'] = true;
                        }
                    }

                    if (($row['policy'] ?? null) instanceof PolicyReport && $row['policy']->state !== PolicyState::Policy) {
                        $line['mark'] = $row['policy']->state === PolicyState::Custom ? 'custom' : ($isStrict ? 'none-strict' : 'none');
                        $detail = $this->detail($row['policy'], $row['abilityLabels']);

                        if ($detail !== []) {
                            $line['detail'] = count($details);
                            $details[] = $detail;
                        }
                    }

                    // Asked of the same report the check reads, so the mark and its finding stand for the same pages and widgets.
                    if (($row['access'] ?? null) instanceof AccessReport && $row['access']->isUnchecked()) {
                        $line['mark'] = 'unenforced';
                    }

                    // The row that opens the panel says so, for the line under it, and carries the mark while the user model does not ask for it.
                    if ($row['opens'] ?? false) {
                        $line['opens'] = true;

                        if ($row['unasked']) {
                            $line['mark'] = 'unenforced';
                        }
                    }

                    $rows[] = $line;
                }

                $boxes += $size;
                ksort($columns);
                $drawn = ['id' => 's'.$sectionIndex.'g'.$groupIndex, 'label' => $group['label'], 'size' => $size, 'columns' => array_keys($columns), 'rows' => $rows];
                $sources = array_unique(array_map(fn (array $line): string => $line['package'] ?? '', $rows));

                // A group with a heading whose every row comes from one package names it there, once. Its rows then need not.
                if ($group['label'] !== null && count($sources) === 1 && $sources[0] !== '') {
                    $drawn['package'] = $sources[0];
                }

                $out['groups'][] = $drawn;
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

        // The word over each of Filament's twelve columns, from the label resolver the config names, travels among the labels, once, as a box's label does.
        $heads = [];
        $words = $this->registry->standardAbilityLabels();

        foreach (array_keys(LabelResolver::ABILITIES) as $ability) {
            $heads[] = $labels[$words[$ability]] ??= count($labels);
        }

        $labels = array_map(strval(...), array_keys($labels));
        $sections = $this->shared($sections, $labels);

        // The app first, as an empty name, then the packages as the reader's language sorts them.
        $named = array_values(array_filter(array_map(strval(...), array_keys($packages)), fn (string $package): bool => $package !== ''));
        usort($named, fn (string $a, string $b): int => $collator->compare($a, $b) ?: strcmp($a, $b));
        $packages = [...(isset($packages['']) ? [''] : []), ...$named];
        $types = array_values(array_filter(['resource', 'page', 'widget', 'custom'], fn (string $type): bool => isset($types[$type])));

        return ['keys' => $keys, 'disabled' => $this->drawn($sections), 'labels' => $labels, 'sections' => $sections, 'plain' => $this->withoutDetail($sections), 'boxes' => $boxes, 'details' => $details, 'types' => $types, 'packages' => $packages, 'heads' => $heads];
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
     * @return array{label: string, type: string, package: string|null, boxes: list<array{key: string|null, label: string, refused: array{0: string, 1: string|null}|null}>, places: list<int>}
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
            'package' => $entry->entity->package,
            'description' => $entry->description,
            'class' => $entry->entity->class,
            'policy' => $entry->policy,
            'access' => $entry->access,
            'abilityLabels' => $entry->abilityLabels,
            'boxes' => array_map(fn (string $ability): array => isset($entry->keys[$ability])
                ? ['key' => $entry->keys[$ability], 'label' => $entry->abilityLabels[$ability], 'refused' => null]
                : ['key' => null, 'label' => $entry->refused[$ability]['label'], 'refused' => [$entry->refused[$ability]['reason'], $entry->refused[$ability]['key']]], $abilities),
            // For each box, the place of its ability among Filament's twelve, or -1 for an ability Filament does not have.
            'places' => array_map(fn (string $ability): int => $order[$ability] ?? -1, $abilities),
        ];
    }

    /**
     * The widgets that have no row: a widget only pages and resources show has
     * its boxes in the rows of those, with its name. One the panel shows as
     * well has a row, and so has one where none of those has a row.
     *
     * @param  array<int, EntityEntry>  $entries
     * @param  array<string, int>  $order
     *
     * @return array{of: array<string, list<array{key: string|null, label: string, refused: array{0: string, 1: string|null}|null, notes: array<string, string>}>>, drawn: array<string, true>} the boxes by panel and class of the row, and by panel and widget which of them are drawn there
     */
    private function widgetsInRows(array $entries, array $order): array
    {
        $rows = $in = $of = $drawn = [];

        foreach ($entries as $entry) {
            if ($entry->entity->type !== EntityType::Widget) {
                $rows[$entry->entity->panel."\0".$entry->entity->class] = true;
            }
        }

        foreach ($entries as $entry) {
            if ($entry->entity->type !== EntityType::Widget || $entry->entity->registeredPlainly) {
                continue;
            }

            foreach ([...$entry->entity->resources, ...$entry->entity->pages] as $class) {
                if (isset($rows[$entry->entity->panel."\0".$class])) {
                    $in[$entry->entity->panel."\0".$class][] = $entry;
                    $drawn[$entry->entity->panel."\0".$entry->entity->class] = true;
                }
            }
        }

        foreach ($in as $place => $widgets) {
            $named = array_count_values(array_map(fn (EntityEntry $entry): string => $entry->label, $widgets));

            foreach ($widgets as $entry) {
                // Two of one name are told apart by their classes, as two rows are.
                $name = $named[$entry->label] > 1 ? $entry->label.' ('.$entry->entity->class.')' : $entry->label;
                $row = $this->row($entry, $order);
                // What the widget says of itself is about its View box. A discovery class of the app's can take that one away, and then the first has it.
                $speaking = (int) array_search($order['view'], $row['places'], true);

                foreach ($row['boxes'] as $index => $box) {
                    // A widget with one permission reads its name alone. Where it has more, each box says its own.
                    $of[$place][] = [
                        ...$box,
                        'label' => count($row['boxes']) === 1 ? $name : $name.': '.$box['label'],
                        'notes' => $index !== $speaking ? [] : array_filter([
                            'description' => (string) $entry->description,
                            'mark' => $entry->access?->isUnchecked() ? 'unenforced' : '',
                        ], fn (string $note): bool => $note !== ''),
                    ];
                }
            }
        }

        return ['of' => $of, 'drawn' => $drawn];
    }

    /**
     * The package a custom permission's box comes from: none for a key the
     * config names, else the package of the first plugin that offers it on
     * one of its panels, or of the first class that builds it.
     */
    private function packageOf(Permission $permission): ?string
    {
        if (in_array('config', $permission->sources, true)) {
            return null;
        }

        $panels = Filament::getPanels();

        foreach ($permission->sources as $source) {
            if (! str_starts_with($source, 'plugin:')) {
                return class_exists($source) ? $this->packages->packageOf($source) : null;
            }

            $plugin = substr($source, strlen('plugin:'));

            foreach ($permission->panels as $panel) {
                if (isset($panels[$panel]) && $panels[$panel]->hasPlugin($plugin)) {
                    return $this->packages->packageOf($panels[$panel]->getPlugin($plugin)::class);
                }
            }
        }

        return null;
    }

    /**
     * What a policy leaves uncovered, as lines for the developer: its
     * class, the abilities by reason, and whether a before() may answer
     * first.
     *
     * @param  array<string, string>  $abilityLabels
     *
     * @return list<string>
     */
    private function detail(PolicyReport $policy, array $abilityLabels): array
    {
        $lines = $policy->policy === null ? [] : [$policy->policy];

        foreach ([PolicyGap::MissingMethod, PolicyGap::KeyNotNamed] as $gap) {
            $abilities = array_keys(array_filter($policy->gaps, fn (PolicyGap $found): bool => $found === $gap));

            if ($abilities !== []) {
                $lines[] = (string) __('fin-protector::editor.marks.detail.'.$gap->value, ['abilities' => implode(__('fin-protector::editor.collisions.list.glue'), array_map(fn (string $ability): string => $abilityLabels[$ability] ?? $ability, $abilities))]);
            }
        }

        if ($policy->hasBefore) {
            $lines[] = (string) __('fin-protector::editor.marks.detail.before');
        }

        return $lines;
    }

    /**
     * Says on each row which of its boxes other rows draw too: on another
     * panel of this guard, or in the same panel through a key two classes
     * claim. Worked out per key, from what is drawn, so a box nobody can
     * tick is part of neither. Each line names the panels or the rows, and
     * the abilities when only some of the row's boxes are meant.
     *
     * @param  list<array<string, mixed>>  $sections
     * @param  list<string>  $labels
     *
     * @return list<array<string, mixed>>
     */
    private function shared(array $sections, array $labels): array
    {
        /** @var array<int, array<int, array<string, true>>> $where the place of a key => section => the rows that draw it there */
        $where = [];
        /** @var array<string, array{0: string, 1: string|null}> $rows a row => its label and its class */
        $rows = [];

        foreach ($sections as $s => $section) {
            foreach ($section['groups'] as $g => $group) {
                foreach ($group['rows'] as $r => $row) {
                    $rows[$s.'.'.$g.'.'.$r] = [$row['label'], $row['class'] ?? null];

                    foreach ($row['boxes'] as $cell) {
                        if (! isset($cell[2])) {
                            $where[$cell[0]][$s][$s.'.'.$g.'.'.$r] = true;
                        }
                    }
                }
            }
        }

        $glue = (string) __('fin-protector::editor.collisions.list.glue');
        $last = (string) __('fin-protector::editor.collisions.list.last');

        foreach ($sections as $s => &$section) {
            foreach ($section['groups'] as $g => &$group) {
                foreach ($group['rows'] as $r => &$row) {
                    $self = $s.'.'.$g.'.'.$r;
                    $offered = 0;
                    /** @var array<string, list<string>> $elsewhere the other sections, joined => the abilities drawn there too */
                    $elsewhere = [];
                    /** @var array<string, list<string>> $beside the other rows of this section, joined => the abilities they draw too */
                    $beside = [];

                    foreach ($row['boxes'] as $cell) {
                        if (isset($cell[2])) {
                            continue;
                        }

                        $offered++;
                        $others = array_diff(array_keys($where[$cell[0]]), [$s]);

                        if ($others !== []) {
                            $elsewhere[implode(',', $others)][] = $labels[$cell[1]];
                        }

                        // The same key drawn by another row of this section: two classes with one key.
                        $twins = array_diff(array_keys($where[$cell[0]][$s]), [$self]);

                        if ($twins !== []) {
                            $beside[implode(',', $twins)][] = $labels[$cell[1]];
                        }
                    }

                    $lines = [];

                    // A key of PHP's array that looks like a number comes back as one.
                    foreach ($elsewhere as $signature => $abilities) {
                        $panels = Arr::join(array_map(fn (string $other): string => $sections[(int) $other]['label'], explode(',', (string) $signature)), $glue, $last);

                        $lines[] = count($abilities) === $offered
                            ? (string) __('fin-protector::editor.shared.all', ['panels' => $panels])
                            // The verb of the sentence follows the number of abilities it names.
                            : trans_choice('fin-protector::editor.shared.some', count($abilities), ['panels' => $panels, 'abilities' => Arr::join($abilities, $glue, $last)]);
                    }

                    foreach ($beside as $signature => $abilities) {
                        $twins = explode(',', (string) $signature);
                        $taken = array_count_values([$row['label'], ...array_map(fn (string $twin): string => $rows[$twin][0], $twins)]);
                        // A row named beside one of the same label is told apart by its class.
                        $names = Arr::join(array_map(fn (string $twin): string => $taken[$rows[$twin][0]] > 1 && $rows[$twin][1] !== null ? $rows[$twin][0].' ('.$rows[$twin][1].')' : $rows[$twin][0], $twins), $glue, $last);

                        $lines[] = count($abilities) === $offered
                            ? (string) __('fin-protector::editor.shared.same', ['names' => $names])
                            : (string) __('fin-protector::editor.shared.same_some', ['names' => $names, 'abilities' => implode($glue, $abilities)]);
                    }

                    if ($lines !== []) {
                        $row['shared'] = $lines;
                    }
                }
            }
        }

        unset($section, $group, $row);

        return $sections;
    }

    /**
     * The rows with no word of a detail: what goes to a page that was not
     * asked for it. A custom row then carries its mark and nothing else of
     * its policy.
     *
     * @param  list<array<string, mixed>>  $sections
     *
     * @return list<array<string, mixed>>
     */
    private function withoutDetail(array $sections): array
    {
        foreach ($sections as &$section) {
            foreach ($section['groups'] as &$group) {
                foreach ($group['rows'] as &$row) {
                    unset($row['detail']);
                }
            }
        }

        unset($section, $group, $row);

        return $sections;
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
