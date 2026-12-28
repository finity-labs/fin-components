<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Registry\LabelResolver;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Resources\Media\MediaResource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use FinityLabs\FinProtector\Tests\Fixtures\Policies\NamesSomePostKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\FailingLabels;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\RenamingDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\ShoutingLabels;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;
use Illuminate\Support\Facades\Gate;

/**
 * Every row of a tree as [the section's panel, the group's label, the row],
 * in the order the tree draws them.
 *
 * @param  array<string, mixed>  $tree
 *
 * @return list<array{0: string|null, 1: string|null, 2: array<string, mixed>}>
 */
function finProtectorPlacedRows(array $tree): array
{
    $rows = [];

    foreach ($tree['sections'] as $section) {
        foreach ($section['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                $rows[] = [$section['panel'], $group['label'], $row];
            }
        }
    }

    return $rows;
}

/**
 * The one row of a section's group under a label.
 *
 * @param  array<string, mixed>  $tree
 *
 * @return array<string, mixed>
 */
function finProtectorPlacedRow(array $tree, string $panel, ?string $group, string $label): array
{
    $found = array_values(array_filter(finProtectorPlacedRows($tree), fn (array $row): bool => $row[0] === $panel && $row[1] === $group && $row[2]['label'] === $label));

    expect($found)->toHaveCount(1);

    return $found[0][2];
}

it('gives each box of a resource row its place among Filament\'s twelve abilities, and -1 for an ability Filament does not have', function (): void {
    // Things add an ability of their own and one of Filament's, which takes its place among the twelve.
    config()->set('fin-protector.overrides', [ThingResource::class => ['add' => ['zebra', 'replicate']]]);

    $tree = app(PermissionTree::class)->for('web');
    $order = array_flip(array_keys(LabelResolver::ABILITIES));
    $abilityOf = [];

    foreach (FinProtector::entities() as $entry) {
        foreach ($entry->keys as $ability => $key) {
            $abilityOf[$entry->entity->panel][$key] = $ability;
        }
    }

    $checked = 0;

    foreach (finProtectorPlacedRows($tree) as [$panel, , $row]) {
        if ($row['type'] !== 'resource') {
            continue;
        }

        // The boxes of a resource's widgets come after its own, and have no place: no column is theirs.
        expect($row['places'])->toHaveCount($row['widgets']['from'] ?? count($row['boxes']));

        foreach ($row['boxes'] as $index => $cell) {
            // A box nobody can tick names no key by its place; the test after this one has such a box.
            if (isset($cell[2]) || ! isset($row['places'][$index])) {
                continue;
            }

            expect($row['places'][$index])->toBe($order[$abilityOf[$panel][$tree['keys'][$cell[0]]]] ?? -1);
            $checked++;
        }
    }

    expect($checked)->toBeGreaterThan(30)
        // Posts add publish, which Filament does not have.
        ->and(finProtectorPlacedRow($tree, 'admin', 'Blog', 'Posts')['places'])->toBe([0, 1, 2, 3, 4, 6, 7, 8, 9, -1])
        ->and(finProtectorPlacedRow($tree, 'admin', null, 'Things')['places'])->toBe([0, 1, 2, 3, 4, 5, 10, -1]);
});

it('gives a box nobody can tick its place too', function (): void {
    config()->set('fin-protector.overrides', [ThingResource::class => ['keys' => ['view' => '123']]]);

    $things = finProtectorPlacedRow(app(PermissionTree::class)->for('web'), 'admin', null, 'Things');

    expect($things['boxes'][1][2])->toBe('digits')
        ->and($things['places'])->toBe([0, 1, 2, 3, 4, 5]);
});

it('carries no places on a page, a widget or a custom row', function (): void {
    config()->set('fin-protector.custom', ['impersonate' => ['label' => 'Impersonate users']]);

    $types = [];

    foreach (finProtectorPlacedRows(app(PermissionTree::class)->for('web')) as [, , $row]) {
        $types[$row['type']] = ($types[$row['type']] ?? 0) + 1;

        if ($row['type'] === 'resource') {
            expect($row)->toHaveKey('places');
        } else {
            expect($row)->not->toHaveKey('places');
        }
    }

    expect(array_keys($types))->toContain('resource', 'page', 'widget', 'custom');
});

it('gives each group the places its resource rows have as its columns, each once and in Filament\'s order, and none where no resource row is', function (): void {
    // Media, the first row with no group, adds reorder, the last of the twelve, so the rows met in their order hold the columns out of order.
    config()->set('fin-protector.overrides', [MediaResource::class => ['add' => ['reorder']]]);

    $tree = app(PermissionTree::class)->for('web');

    foreach ($tree['sections'] as $section) {
        foreach ($section['groups'] as $group) {
            $places = [];

            foreach ($group['rows'] as $row) {
                if ($row['type'] === 'resource') {
                    $places = [...$places, ...array_filter($row['places'], fn (int $place): bool => $place >= 0)];
                }
            }

            $columns = array_values(array_unique($places));
            sort($columns);

            expect($group['columns'])->toBe($columns);
        }
    }

    expect(array_map(fn (array $group): array => [$group['label'], $group['columns']], $tree['sections'][0]['groups']))->toBe([
        [null, [0, 1, 2, 3, 4, 5, 10, 11]],
        // Posts' publish has no column.
        ['Blog', [0, 1, 2, 3, 4, 6, 7, 8, 9]],
        ['Dashboard', []],
        ['Media', []],
        ['Reporting', []],
        ['Settings', []],
    ]);
});

it('heads each of Filament\'s twelve columns with Filament\'s word for its ability, among the labels', function (): void {
    $tree = app(PermissionTree::class)->for('web');
    // Filament's own lines in the current language, its English word where a line is missing. Its wording is not pinned here.
    $words = array_map(function (array $ability): string {
        $translated = __($ability[0]);

        return is_string($translated) && $translated !== $ability[0] ? $translated : $ability[1];
    }, array_values(LabelResolver::ABILITIES));

    expect($tree['heads'])->toHaveCount(12)
        ->and($tree['heads'])->each->toBeInt()
        ->and(array_map(fn (int $head): string => $tree['labels'][$head], $tree['heads']))->toBe($words)
        ->and($tree['labels'][$tree['heads'][3]])->toBe(__(LabelResolver::ABILITIES['update'][0]))
        ->and(app(LabelResolver::class)->standardAbilityLabel('update'))->toBe(__(LabelResolver::ABILITIES['update'][0]));
});

it('heads a column with the word the config gives its ability', function (): void {
    config()->set('fin-protector.ability_labels', ['update' => 'Modify']);
    FinProtector::forget();

    $tree = app(PermissionTree::class)->for('web');

    expect($tree['labels'][$tree['heads'][3]])->toBe('Modify')
        ->and($tree['labels'][$tree['heads'][1]])->toBe(__(LabelResolver::ABILITIES['view'][0]))
        ->and(app(LabelResolver::class)->standardAbilityLabel('update'))->toBe('Modify')
        // The box under that column reads the same word.
        ->and($tree['labels'][finProtectorPlacedRow($tree, 'admin', 'Blog', 'Posts')['boxes'][3][1]])->toBe('Modify');
});

it('heads each of Filament\'s twelve columns with the word of the label resolver the config names', function (): void {
    config()->set('fin-protector.resolvers.labels', ShoutingLabels::class);
    FinProtector::forget();

    $tree = app(PermissionTree::class)->for('web');
    $words = array_map(fn (string $ability): string => mb_strtoupper(app(LabelResolver::class)->standardAbilityLabel($ability)), array_keys(LabelResolver::ABILITIES));

    expect(array_map(fn (int $head): string => $tree['labels'][$head], $tree['heads']))->toBe($words)
        ->and($tree['labels'][$tree['heads'][3]])->toBe(mb_strtoupper(__(LabelResolver::ABILITIES['update'][0])))
        ->and($tree['labels'][$tree['heads'][3]])->not->toBe(app(LabelResolver::class)->standardAbilityLabel('update'));
});

it('heads a column with the package\'s word where the host\'s label resolver throws for it, and records it', function (): void {
    config()->set('fin-protector.resolvers.labels', FailingLabels::class);
    FinProtector::forget();

    $tree = app(PermissionTree::class)->for('web');
    $words = array_map(fn (string $ability): string => app(LabelResolver::class)->standardAbilityLabel($ability), array_keys(LabelResolver::ABILITIES));

    expect(array_map(fn (int $head): string => $tree['labels'][$head], $tree['heads']))->toBe($words)
        ->and($tree['labels'][$tree['heads'][11]])->toBe(app(LabelResolver::class)->standardAbilityLabel('reorder'))
        ->and(finProtectorRegistryFindings(FailingLabels::class))->toBe([
            [FindingType::ClassFailed, ['method' => 'standardAbilityLabel', 'message' => 'standard ability label failed'], null],
        ]);
});

it('asks the label resolver for the words over the columns once per build, however many trees are drawn', function (): void {
    config()->set('fin-protector.resolvers', ['discovery' => RenamingDiscovery::class, 'labels' => FailingLabels::class]);
    RenamingDiscovery::$runs = 0;
    FinProtector::forget();

    $heads = fn (array $tree): array => array_map(fn (int $head): string => $tree['labels'][$head], $tree['heads']);
    $first = $heads(app(PermissionTree::class)->for('web'));
    $other = $heads(app(PermissionTree::class)->for('backoffice'));
    $again = $heads(app(PermissionTree::class)->for('web', [], true));

    expect(RenamingDiscovery::$runs)->toBe(1)
        ->and(finProtectorRegistryFindings(FailingLabels::class))->toHaveCount(1)
        ->and($other)->toBe($first)
        ->and($again)->toBe($first);
});

it('sends the places, the columns and the heads with and without the detail, the same', function (): void {
    Gate::policy(Post::class, NamesSomePostKeys::class);
    FinProtector::forget();

    $plain = app(PermissionTree::class)->for('web');
    $detailed = app(PermissionTree::class)->for('web', [], true);
    $placed = fn (array $tree): array => [
        $tree['heads'],
        array_map(fn (array $section): array => array_map(fn (array $group): array => [$group['columns'], array_map(fn (array $row): ?array => $row['places'] ?? null, $group['rows'])], $section['groups']), $tree['sections']),
    ];

    // The two trees differ, by the detail of the custom policy.
    expect($plain['sections'])->not->toBe($detailed['sections'])
        ->and($plain['heads'])->toHaveCount(12)
        ->and($placed($plain))->toBe($placed($detailed));
});
