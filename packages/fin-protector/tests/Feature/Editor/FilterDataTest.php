<?php

declare(strict_types=1);

use Acme\Audit\AuditPlugin;
use Acme\Audit\Pages\Timeline;
use Acme\Audit\Resources\Entries\EntryResource;
use Filament\Facades\Filament;
use FinityLabs\FinProtector\Data\EntityEntry;
use FinityLabs\FinProtector\Data\Permission;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Facades\FinProtector;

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

    expect($rows['Help (audit) / Entries / resource']['package'] ?? null)->toBe('audit')
        ->and($rows['audit / Timeline / page']['package'] ?? null)->toBe('audit')
        ->and($rows['- / Posts / resource'])->not->toHaveKey('package')
        ->and($rows['Blog / Post statistics / widget'])->not->toHaveKey('package');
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
