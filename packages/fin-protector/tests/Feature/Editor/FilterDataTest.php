<?php

declare(strict_types=1);

use Acme\Audit\AuditPlugin;
use Acme\Audit\Pages\Reports\ActivityReport;
use Acme\Audit\Pages\Timeline;
use Acme\Audit\Resources\Entries\EntryResource;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use FinityLabs\FinProtector\Data\EntityEntry;
use FinityLabs\FinProtector\Data\Permission;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\RoleFormResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;

/**
 * The rows of one section of a tree, as "group / label / type" => the row.
 *
 * @param  array<string, mixed>  $tree
 *
 * @return array<string, array<string, mixed>>
 */
function finProtectorSectionRows(array $tree, ?string $panel): array
{
    $rows = [];

    foreach ($tree['sections'] as $section) {
        if ($section['panel'] !== $panel) {
            continue;
        }

        foreach ($section['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                $rows[($group['label'] ?? '-').' / '.$row['label'].' / '.$row['type']] = $row;
            }
        }
    }

    return $rows;
}

it('names the panel of each section, and General none', function (): void {
    config()->set('fin-protector.custom', ['impersonate' => ['label' => 'Impersonate users']]);

    expect(array_column(app(PermissionTree::class)->for('web')['sections'], 'panel'))->toBe(['admin', 'staff', 'roles', null])
        ->and(array_column(app(PermissionTree::class)->for('backoffice')['sections'], 'panel'))->toBe(['backoffice', null]);
});

it('names the package a row\'s class comes from, and no package for the app\'s own class', function (): void {
    Filament::getPanel('staff')->resources([EntryResource::class])->pages([Timeline::class]);
    config()->set('fin-protector.overrides', [Timeline::class => []]);
    FinProtector::forget();

    $rows = finProtectorSectionRows(app(PermissionTree::class)->for('web'), 'staff');

    // A package's class sits in its navigation group, as the app's own: Entries in Help, and Timeline, which has none, among the rows with no group.
    expect($rows['Help / Entries / resource']['package'] ?? null)->toBe('audit')
        ->and($rows['- / Timeline / page']['package'] ?? null)->toBe('audit')
        ->and($rows['- / Posts / resource'])->not->toHaveKey('package')
        ->and(finProtectorSectionRows(app(PermissionTree::class)->for('web'), 'admin')['Dashboard / Revenue chart / widget'])->not->toHaveKey('package');
});

it('puts a group\'s rows of the app first, then each package\'s together, the packages in the Package filter\'s order, each by label', function (): void {
    Filament::getPanel('staff')->resources([EntryResource::class])->pages([Timeline::class, ActivityReport::class]);
    // Filament's own dashboard page, listed by the host, is a class of the package filament.
    config()->set('fin-protector.overrides', [Timeline::class => [], ActivityReport::class => [], Dashboard::class => []]);
    FinProtector::forget();

    $tree = app(PermissionTree::class)->for('web');
    $ungrouped = array_values(array_filter(array_merge(...array_column(array_filter($tree['sections'], fn (array $section): bool => $section['panel'] === 'staff'), 'groups')), fn (array $group): bool => $group['label'] === null))[0] ?? ['rows' => []];

    // By label alone "Activity Report" and "Dashboard" would stand before the app's "Orders".
    expect(array_map(fn (array $row): string => $row['label'].' '.($row['package'] ?? '(app)'), $ungrouped['rows']))->toBe(['Orders (app)', 'Posts (app)', 'Activity Report audit', 'Timeline audit', 'Dashboard filament'])
        ->and($tree['packages'])->toBe(['', 'audit', 'filament']);
});

it('names the package of a group with a heading whose every row comes from it, and none where the app\'s rows or another package\'s stand beside them, or where no heading is', function (): void {
    $groupsOf = function (string $panel): array {
        $groups = [];

        foreach (app(PermissionTree::class)->for('web')['sections'] as $section) {
            foreach ($section['panel'] === $panel ? $section['groups'] : [] as $group) {
                $groups[$group['label'] ?? '-'] = $group;
            }
        }

        return $groups;
    };

    Filament::getPanel('staff')->resources([EntryResource::class])->pages([Timeline::class]);
    config()->set('fin-protector.overrides', [Timeline::class => []]);
    FinProtector::forget();

    // Help holds the package's resource and its widget alone. The rows with no group hold the app's and the package's.
    expect($groupsOf('staff')['Help']['package'] ?? null)->toBe('audit')
        ->and($groupsOf('staff')['Blog'])->not->toHaveKey('package')
        ->and($groupsOf('staff')['-'])->not->toHaveKey('package');

    // Filament's page put into Help: two packages there now.
    config()->set('fin-protector.overrides', [Timeline::class => [], Dashboard::class => ['group' => 'Help']]);
    FinProtector::forget();

    expect($groupsOf('staff')['Help'])->not->toHaveKey('package');

    // The app's resource put into Help: the app's and a package's.
    config()->set('fin-protector.overrides', [Timeline::class => [], PostResource::class => ['group' => 'Help']]);
    FinProtector::forget();

    expect($groupsOf('staff')['Help'])->not->toHaveKey('package');

    // On the roles panel, with its Roles row put into a group, the package's page stands alone among the rows with no group: no heading names it there.
    Filament::getPanel('roles')->pages([Timeline::class]);
    config()->set('fin-protector.overrides', [Timeline::class => [], RoleFormResource::class => ['group' => 'Access']]);
    FinProtector::forget();

    expect(array_map(fn (array $row): string => $row['label'].' '.($row['package'] ?? '(app)'), $groupsOf('roles')['-']['rows']))->toBe(['Timeline audit'])
        ->and($groupsOf('roles')['-'])->not->toHaveKey('package');
});

it('puts a plugin\'s custom permission under the plugin\'s package, and the app\'s plugin and the config under the app', function (): void {
    Filament::getPanel('staff')->plugins([new AuditPlugin]);
    config()->set('fin-protector.custom', ['impersonate' => ['label' => 'Impersonate users']]);
    FinProtector::forget();

    $tree = app(PermissionTree::class)->for('web');

    expect(finProtectorSectionRows($tree, 'staff')['- / Export the audit log / custom']['package'] ?? null)->toBe('audit')
        ->and(finProtectorSectionRows($tree, 'admin')['Media / Purge the media library / custom'])->not->toHaveKey('package')
        ->and(finProtectorSectionRows($tree, null)['- / Impersonate users / custom'])->not->toHaveKey('package');
});

it('lists the types its rows have in one order, and the packages with the app first as an empty name', function (): void {
    Filament::getPanel('staff')->resources([EntryResource::class])->plugins([new AuditPlugin]);
    config()->set('fin-protector.custom', ['impersonate' => ['label' => 'Impersonate users']]);
    FinProtector::forget();

    $web = app(PermissionTree::class)->for('web');
    $office = app(PermissionTree::class)->for('backoffice');

    expect($web['types'])->toBe(['resource', 'page', 'widget', 'custom'])
        ->and($web['packages'])->toBe(['', 'audit'])
        ->and($office['types'])->toBe(['resource', 'custom'])
        ->and($office['packages'])->toBe(['']);
});

it('lists no app where every row comes from a package, and no type that no row has', function (): void {
    Filament::getPanel('staff')->resources([EntryResource::class]);
    FinProtector::forget();

    $classes = array_map(fn (EntityEntry $entry): string => $entry->entity->class, FinProtector::entities());
    $custom = array_keys(array_filter(FinProtector::permissions(), fn (Permission $permission): bool => $permission->ability === null));
    config()->set('fin-protector.exclude', array_values(array_diff(array_unique([...$classes, ...array_map(strval(...), $custom)]), [EntryResource::class])));
    FinProtector::forget();

    $tree = app(PermissionTree::class)->for('web');

    expect($tree['types'])->toBe(['resource'])
        ->and($tree['packages'])->toBe(['audit']);
});
