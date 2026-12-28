<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Data\Collision;
use FinityLabs\FinProtector\Data\EntityEntry;
use FinityLabs\FinProtector\Data\Permission;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Enums\CollisionType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Registry\LabelResolver;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\ColonKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\IntegerKeyDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;

/**
 * Every cell of a tree as [section, group, row, cell].
 *
 * @param  array<string, mixed>  $tree
 *
 * @return list<array{0: string, 1: string|null, 2: array<string, mixed>, 3: array<int, mixed>}>
 */
function finProtectorCells(array $tree): array
{
    $cells = [];

    foreach ($tree['sections'] as $section) {
        foreach ($section['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                foreach ($row['boxes'] as $cell) {
                    $cells[] = [$section['label'], $group['label'], $row, $cell];
                }
            }
        }
    }

    return $cells;
}

/**
 * Leaves the registry the one class named, or no class at all: every other
 * class and every custom key it holds now is excluded.
 */
function finProtectorKeepsOnly(?string $class = null): void
{
    $classes = array_map(fn (EntityEntry $entry): string => $entry->entity->class, FinProtector::entities());
    $custom = array_keys(array_filter(FinProtector::permissions(), fn (Permission $permission): bool => $permission->ability === null));

    config()->set('fin-protector.exclude', array_values(array_diff(array_unique([...$classes, ...array_map(strval(...), $custom)]), [$class])));
    FinProtector::forget();
}

it('offers a sorted list of strings with no duplicates, and names each offered key once', function (): void {
    $tree = app(PermissionTree::class)->for('web');
    $sorted = $tree['keys'];
    sort($sorted, SORT_STRING);

    expect($tree['keys'])->toBe($sorted)
        ->and($tree['keys'])->toBe(array_values(array_unique($tree['keys'])))
        ->and($tree['keys'])->each->toBeString()
        ->and($tree['keys'])->toBe(app(PermissionTree::class)->offered('web'));

    // The keys travel once: a cell names its key by its place in the list.
    $json = json_encode($tree, JSON_THROW_ON_ERROR);

    foreach ($tree['keys'] as $key) {
        expect(substr_count($json, json_encode($key, JSON_THROW_ON_ERROR)))->toBe(1, $key);
    }

    foreach (finProtectorCells($tree) as [, , , $cell]) {
        expect($cell)->toHaveCount(2)
            ->and($tree['keys'])->toHaveKey($cell[0])
            ->and($tree['labels'])->toHaveKey($cell[1]);
    }

    expect($tree['boxes'])->toBe(count(finProtectorCells($tree)));
});

it('heads a section with each panel on the guard in the order they were registered, and General last', function (): void {
    config()->set('fin-protector.custom', ['impersonate' => ['label' => 'Impersonate users', 'group' => 'Administration']]);

    $onWeb = array_values(array_filter(array_keys(Filament::getPanels()), fn (string $id): bool => Filament::getPanel($id)->getAuthGuard() === 'web'));
    $tree = app(PermissionTree::class)->for('web');

    expect($onWeb)->toBe(['admin', 'staff', 'roles'])
        ->and(array_column($tree['sections'], 'label'))->toBe(['Admin panel', 'Staff panel', 'Roles panel', 'General']);

    $general = $tree['sections'][3];

    expect(array_column($general['groups'], 'label'))->toBe(['Administration'])
        ->and($general['groups'][0]['rows'][0]['type'])->toBe('custom')
        ->and($tree['keys'][$general['groups'][0]['rows'][0]['boxes'][0][0]])->toBe('impersonate');
});

it('lists a panel\'s rows with no group first, then its groups by label, and rows by label', function (): void {
    $tree = app(PermissionTree::class)->for('web');

    foreach ($tree['sections'] as $section) {
        $labels = array_column($section['groups'], 'label');
        $named = array_values(array_filter($labels, fn (?string $label): bool => $label !== null));
        $sorted = $named;
        (new Collator('en'))->sort($sorted);

        expect(array_keys($labels, null, true))->toBeIn([[], [0]])
            ->and($named)->toBe($sorted);

        foreach ($section['groups'] as $group) {
            $rows = array_column($group['rows'], 'label');
            $sortedRows = $rows;
            (new Collator('en'))->sort($sortedRows);

            expect($rows)->toBe($sortedRows)
                ->and($group['size'])->toBe(array_sum(array_map(fn (array $row): int => count($row['boxes']), $group['rows'])));
        }
    }

    expect(array_column($tree['sections'][0]['groups'], 'label'))->toBe([null, 'Blog', 'Dashboard', 'Media', 'Reporting', 'Settings']);
});

it('sorts groups and rows as the reader\'s language does, not byte by byte: small letters among capitals, and an accented letter next to its plain one', function (): void {
    // Byte by byte the order is Mixed, Zulu, alpha, élan.
    config()->set('fin-protector.custom', [
        'one' => ['label' => 'Zulu', 'group' => 'Zulu'],
        'two' => ['label' => 'élan', 'group' => 'élan'],
        'three' => ['label' => 'alpha', 'group' => 'alpha'],
        'four' => ['label' => 'Zulu', 'group' => 'Mixed'],
        'five' => ['label' => 'élan', 'group' => 'Mixed'],
        'six' => ['label' => 'alpha', 'group' => 'Mixed'],
    ]);

    $sections = app(PermissionTree::class)->for('web')['sections'];
    $general = $sections[count($sections) - 1];

    expect($general['label'])->toBe('General')
        ->and(array_column($general['groups'], 'label'))->toBe(['alpha', 'élan', 'Mixed', 'Zulu'])
        ->and(array_column($general['groups'][2]['rows'], 'label'))->toBe(['alpha', 'élan', 'Zulu']);
});

it('puts the abilities of every row in one order: Filament\'s twelve, then the added ones', function (): void {
    $tree = app(PermissionTree::class)->for('web');
    $order = array_flip(array_keys(LabelResolver::ABILITIES));
    $abilityOf = [];

    foreach (FinProtector::entities() as $entry) {
        foreach ($entry->keys as $ability => $key) {
            $abilityOf[$entry->entity->panel.'|'.$entry->label][$key] = $ability;
        }
    }

    $checked = 0;

    foreach ($tree['sections'] as $index => $section) {
        $panel = ['admin', 'staff', 'roles'][$index];

        foreach ($section['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                if ($row['type'] === 'custom') {
                    continue;
                }

                $ranks = array_map(fn (array $cell): int => $order[$abilityOf[$panel.'|'.$row['label']][$tree['keys'][$cell[0]]]] ?? PHP_INT_MAX, array_slice($row['boxes'], 0, $row['widgets']['from'] ?? null));
                $sorted = $ranks;
                sort($sorted);

                expect($ranks)->toBe($sorted);
                $checked++;
            }
        }
    }

    expect($checked)->toBeGreaterThan(5);
});

it('keeps the abilities a class added in the order it declares them, after Filament\'s twelve', function (): void {
    // Neither the alphabet nor the list read backwards gives this order.
    config()->set('fin-protector.overrides', [ThingResource::class => ['add' => ['zebra', 'apple', 'mango']]]);

    $tree = app(PermissionTree::class)->for('web');
    $things = array_values(array_filter($tree['sections'][0]['groups'][0]['rows'], fn (array $row): bool => $row['label'] === 'Things'))[0];

    expect(array_map(fn (array $cell): string => $tree['keys'][$cell[0]], $things['boxes']))->toBe([
        'thing.viewAny',
        'thing.view',
        'thing.create',
        'thing.update',
        'thing.delete',
        'thing.deleteAny',
        'thing.zebra',
        'thing.apple',
        'thing.mango',
    ]);
});

it('says which rows are pages and widgets', function (): void {
    $types = [];

    foreach (finProtectorCells(app(PermissionTree::class)->for('web')) as [, , $row]) {
        $types[$row['type']] = true;
    }

    expect(array_keys($types))->toContain('resource', 'page', 'widget', 'custom');
});

it('offers another guard only its own panels and General', function (): void {
    config()->set('fin-protector.custom', ['impersonate' => ['label' => 'Impersonate users']]);

    $tree = app(PermissionTree::class)->for('backoffice');

    expect(array_column($tree['sections'], 'label'))->toBe(['Backoffice panel', 'General'])
        ->and($tree['keys'])->toContain('impersonate')
        ->and($tree['keys'])->not->toContain('thing.view');
});

it('draws a key spatie cannot use as a cell with its reason, and never offers it', function (): void {
    config()->set('fin-protector.custom', [
        'bad|key' => ['label' => 'A key with a pipe'],
        str_repeat('k', 300) => ['label' => 'A key too long for the column'],
        'fine' => ['label' => 'Fine'],
    ]);

    $tree = app(PermissionTree::class)->for('web', ['bad|key', 'fine']);
    $unsafe = array_values(array_filter(finProtectorCells($tree), fn (array $found): bool => count($found[3]) > 2));

    expect($tree['keys'])->toContain('fine')
        ->and($tree['keys'])->not->toContain('bad|key')
        ->and(array_map(fn (array $found): array => [$found[3][0] === 'bad|key' ? 'bad|key' : 'long', $found[3][2], $found[3][3]], $unsafe))->toEqualCanonicalizing([['bad|key', 'character', '|'], ['long', 'length', 255]])
        ->and($tree['held'])->toBe(['bad|key'])
        ->and(array_keys(app(PermissionTree::class)->disabled('web')))->toHaveCount(2);
});

it('says one reason for a key that has two, the first the registry recorded: a character before the length', function (): void {
    $long = str_repeat('k', 300).'|';

    config()->set('fin-protector.custom', [
        $long => ['label' => 'Too long for the column, and with a pipe'],
        'a|b,c' => ['label' => 'A pipe and a comma'],
    ]);

    $disabled = app(PermissionTree::class)->disabled('web');

    // The registry looks for the comma before the pipe, and for both before it measures the key.
    expect(array_keys($disabled))->toEqualCanonicalizing([$long, 'a|b,c'])
        ->and($disabled[$long])->toBe(['character', '|'])
        ->and($disabled['a|b,c'])->toBe(['character', ',']);
});

it('draws an ability whose key came out empty or made only of digits as a box nobody can tick, in its place in the row', function (): void {
    // This builder answers delete with nothing and throws for deleteAny. The override pins view to a number.
    config()->set('fin-protector.resolvers', ['keys' => ColonKeys::class]);
    config()->set('fin-protector.overrides', [ThingResource::class => ['keys' => ['view' => '123']]]);

    $tree = app(PermissionTree::class)->for('web', ['123']);
    $things = array_values(array_filter($tree['sections'][0]['groups'][0]['rows'], fn (array $row): bool => $row['label'] === 'Things'))[0];
    $place = array_flip($tree['keys']);
    $label = array_flip($tree['labels']);

    expect($things['boxes'])->toBe([
        [$place['ViewAny:Thing'], $label['List']],
        ['123', $label['View'], 'digits', '123'],
        [$place['Create:Thing'], $label['Create']],
        [$place['Update:Thing'], $label['Edit']],
        [null, $label['Delete'], 'empty', null],
    ])
        // Neither is offered. A number is still a name a role can hold from before, so its box shows ticked for this role and the name counts as drawn. An empty answer has no name to hold.
        ->and($tree['keys'])->not->toContain('123', '')
        ->and($tree['held'])->toBe(['123'])
        ->and(app(PermissionTree::class)->for('web')['held'])->toBe([])
        ->and(array_map(strval(...), array_keys(app(PermissionTree::class)->disabled('web'))))->toBe(['123'])
        ->and(array_values(app(PermissionTree::class)->disabled('web')))->toBe([['digits', '123']])
        ->and($tree['boxes'])->toBe(count(finProtectorCells($tree)));
});

it('draws an exact key that a host\'s discovery handed over as a number under its name, ticked for a role that holds it', function (): void {
    config()->set('fin-protector.resolvers.discovery', IntegerKeyDiscovery::class);

    $tree = app(PermissionTree::class)->for('web', ['123']);
    $things = array_values(array_filter($tree['sections'][0]['groups'][0]['rows'], fn (array $row): bool => $row['label'] === 'Things'))[0];
    $label = array_flip($tree['labels']);

    // The name is text in the cell and among the held names, so the browser finds the one in the other.
    expect($things['boxes'][1])->toBe(['123', $label['View'], 'digits', '123'])
        ->and($tree['held'])->toBe(['123'])
        ->and($tree['keys'])->not->toContain('123')
        ->and(array_map(strval(...), array_keys(app(PermissionTree::class)->disabled('web'))))->toBe(['123'])
        ->and(array_values(app(PermissionTree::class)->disabled('web')))->toBe([['digits', '123']]);
});

it('still draws a row when every one of its keys was refused', function (): void {
    config()->set('fin-protector.overrides', [ThingResource::class => ['keys' => ['viewAny' => '1', 'view' => '2', 'create' => '3', 'update' => '4', 'delete' => '5', 'deleteAny' => '6']]]);

    $tree = app(PermissionTree::class)->for('web');
    $things = array_values(array_filter($tree['sections'][0]['groups'][0]['rows'], fn (array $row): bool => $row['label'] === 'Things'))[0];

    expect(array_map(fn (array $cell): array => [$cell[0], $cell[2], $cell[3]], $things['boxes']))->toBe([
        ['1', 'digits', '1'],
        ['2', 'digits', '2'],
        ['3', 'digits', '3'],
        ['4', 'digits', '4'],
        ['5', 'digits', '5'],
        ['6', 'digits', '6'],
    ]);
});

it('draws two keys that differ only by case as boxes nobody can tick, each naming the other, and offers neither', function (): void {
    // thing.viewAny, and Thing.ViewAny for the ability next to it.
    config()->set('fin-protector.overrides', [ThingResource::class => ['keys' => ['view' => 'Thing.ViewAny']]]);

    $tree = app(PermissionTree::class)->for('web', ['Thing.ViewAny', 'thing.update']);
    $things = array_values(array_filter($tree['sections'][0]['groups'][0]['rows'], fn (array $row): bool => $row['label'] === 'Things'))[0];
    $place = array_flip($tree['keys']);
    $label = array_flip($tree['labels']);

    expect(array_slice($things['boxes'], 0, 4))->toBe([
        ['thing.viewAny', $label['List'], 'case', 'Thing.ViewAny'],
        ['Thing.ViewAny', $label['View'], 'case', 'thing.viewAny'],
        [$place['thing.create'], $label['Create']],
        [$place['thing.update'], $label['Edit']],
    ])
        ->and($tree['keys'])->not->toContain('thing.viewAny', 'Thing.ViewAny')
        // A role that holds one of the two from before sees that box ticked, and the other not.
        ->and($tree['held'])->toBe(['Thing.ViewAny'])
        ->and(app(PermissionTree::class)->disabled('web'))->toBe(['thing.viewAny' => ['case', 'Thing.ViewAny'], 'Thing.ViewAny' => ['case', 'thing.viewAny']])
        ->and($tree['boxes'])->toBe(count(finProtectorCells($tree)));
});

it('names every other spelling on each box when three or more keys differ only by case', function (): void {
    config()->set('fin-protector.custom', ['Export' => [], 'export' => [], 'EXPORT' => [], 'import' => []]);

    $tree = app(PermissionTree::class);
    $disabled = $tree->disabled('web');
    ksort($disabled, SORT_STRING);

    expect($disabled)->toBe([
        'EXPORT' => ['case', 'Export, export'],
        'Export' => ['case', 'EXPORT, export'],
        'export' => ['case', 'EXPORT, Export'],
    ])
        ->and($tree->offered('web'))->toContain('import')
        ->and($tree->offered('web'))->not->toContain('EXPORT', 'Export', 'export');
});

it('takes a custom permission and a class\'s key that differ only by case for such a pair, each drawn where it belongs', function (): void {
    config()->set('fin-protector.custom', ['Thing.View' => ['label' => 'See things']]);

    $tree = app(PermissionTree::class)->for('web');
    $label = array_flip($tree['labels']);
    $drawn = [];

    foreach (finProtectorCells($tree) as [$section, , $row, $cell]) {
        if (($cell[2] ?? null) === 'case') {
            $drawn[] = [$section, $row['type'], $cell];
        }
    }

    expect($drawn)->toBe([
        ['Admin panel', 'resource', ['thing.view', $label['View'], 'case', 'Thing.View']],
        ['General', 'custom', ['Thing.View', $label['See things'], 'case', 'thing.view']],
    ])
        ->and($tree['keys'])->not->toContain('thing.view', 'Thing.View')
        ->and($tree['keys'])->toContain('thing.viewAny');
});

it('takes two keys that differ only by case for a pair only where one guard is offered both', function (): void {
    // Things, on the web guard, get Shop.Order-Item.View. Order items, with shop.order-item.view, are on the backoffice guard alone, and a permission row belongs to one guard.
    config()->set('fin-protector.overrides', [ThingResource::class => ['keys' => ['view' => 'Shop.Order-Item.View']]]);

    $tree = app(PermissionTree::class);

    expect(array_map(fn (Collision $collision): array => [$collision->type, $collision->keys], FinProtector::collisions()))->toBe([[CollisionType::CaseOnly, ['Shop.Order-Item.View', 'shop.order-item.view']]])
        ->and($tree->offered('web'))->toContain('Shop.Order-Item.View')
        ->and($tree->offered('web'))->not->toContain('shop.order-item.view')
        ->and($tree->disabled('web'))->toBe([])
        ->and($tree->offered('backoffice'))->toContain('shop.order-item.view')
        ->and($tree->offered('backoffice'))->not->toContain('Shop.Order-Item.View')
        ->and($tree->disabled('backoffice'))->toBe([]);

    // A custom permission has no panel, so every guard is offered it, and each guard has a pair of its own.
    config()->set('fin-protector.custom', ['SHOP.ORDER-ITEM.VIEW' => []]);
    FinProtector::forget();

    expect($tree->disabled('web'))->toBe(['Shop.Order-Item.View' => ['case', 'SHOP.ORDER-ITEM.VIEW'], 'SHOP.ORDER-ITEM.VIEW' => ['case', 'Shop.Order-Item.View']])
        ->and($tree->disabled('backoffice'))->toBe(['shop.order-item.view' => ['case', 'SHOP.ORDER-ITEM.VIEW'], 'SHOP.ORDER-ITEM.VIEW' => ['case', 'shop.order-item.view']]);
});

it('takes a letter beyond a to z in upper and in lower case for one letter too, as the registry does', function (): void {
    config()->set('fin-protector.custom', ['Übersicht' => [], 'übersicht' => []]);

    $disabled = app(PermissionTree::class)->disabled('web');
    ksort($disabled, SORT_STRING);

    expect($disabled)->toBe(['Übersicht' => ['case', 'übersicht'], 'übersicht' => ['case', 'Übersicht']])
        ->and(array_map(fn (Collision $collision): CollisionType => $collision->type, FinProtector::collisions()))->toBe([CollisionType::CaseOnly]);
});

it('says the character and not the case for two keys that differ only by case and that spatie cannot use either', function (): void {
    config()->set('fin-protector.custom', ['a|b' => [], 'A|B' => [], 'fine' => []]);

    $disabled = app(PermissionTree::class)->disabled('web');
    ksort($disabled, SORT_STRING);

    expect($disabled)->toBe(['A|B' => ['character', '|'], 'a|b' => ['character', '|']]);
});

it('draws a custom key that a class also builds in that class\'s row, and not a second time', function (): void {
    config()->set('fin-protector.custom', ['post.publish' => ['label' => 'Publish everything', 'group' => 'Administration']]);

    $tree = app(PermissionTree::class)->for('web');
    $place = array_flip($tree['keys'])['post.publish'];
    $drawn = array_values(array_filter(finProtectorCells($tree), fn (array $found): bool => count($found[3]) === 2 && $found[3][0] === $place));

    expect(array_map(fn (array $found): array => [$found[0], $found[2]['type'], $found[2]['label']], $drawn))->toBe([
        ['Admin panel', 'resource', 'Posts'],
        ['Staff panel', 'resource', 'Posts'],
    ]);
});

it('follows the registry when it forgets within one request: a key that arrived is offered, a key that left is not', function (): void {
    config()->set('fin-protector.custom', ['going.away' => ['label' => 'Going away']]);

    $tree = app(PermissionTree::class);

    expect($tree->offered('web'))->toContain('going.away')
        ->and($tree->offered('web'))->not->toContain('brand.new');

    config()->set('fin-protector.custom', ['brand.new' => ['label' => 'Brand new']]);
    FinProtector::forget();

    // The tree someone already holds, and the one the container hands out now.
    expect($tree->offered('web'))->toContain('brand.new')
        ->and($tree->offered('web'))->not->toContain('going.away')
        ->and($tree->for('web')['keys'])->toBe($tree->offered('web'))
        ->and(app(PermissionTree::class)->offered('web'))->toBe($tree->offered('web'));
});

it('follows the registry when only its permissions are others: with no class listed, a custom key that arrived is offered', function (): void {
    finProtectorKeepsOnly();
    config()->set('fin-protector.custom', ['going.away' => []]);
    FinProtector::forget();

    $tree = app(PermissionTree::class);

    expect(FinProtector::entities())->toBe([])
        ->and($tree->offered('web'))->toBe(['going.away']);

    config()->set('fin-protector.custom', ['brand.new' => []]);
    FinProtector::forget();

    expect(FinProtector::entities())->toBe([])
        ->and($tree->offered('web'))->toBe(['brand.new']);
});

it('follows the registry when only its classes are others: with no permission at all, a row that was renamed is drawn under its new label', function (): void {
    $digits = ['viewAny' => '1', 'view' => '2', 'create' => '3', 'update' => '4', 'delete' => '5', 'deleteAny' => '6'];
    $tree = app(PermissionTree::class);
    $rows = fn (): array => array_values(array_unique(array_map(fn (array $found): string => $found[2]['label'], finProtectorCells($tree->for('web')))));

    config()->set('fin-protector.overrides', [ThingResource::class => ['keys' => $digits]]);
    finProtectorKeepsOnly(ThingResource::class);

    expect(FinProtector::permissions())->toBe([])
        ->and($rows())->toBe(['Things']);

    config()->set('fin-protector.overrides', [ThingResource::class => ['keys' => $digits, 'label' => 'Gadgets']]);
    FinProtector::forget();

    expect(FinProtector::permissions())->toBe([])
        ->and($rows())->toBe(['Gadgets']);
});

it('keeps its copy by the language the registry reads in, which is the translator\'s', function (): void {
    config()->set('fin-protector.custom', ['impersonate' => ['label' => 'Impersonate users']]);
    app('translator')->addLines(['editor.general' => 'Allgemein'], 'de', 'fin-protector');

    $tree = app(PermissionTree::class);

    expect(array_column($tree->for('web')['sections'], 'label'))->toContain('General');

    // Only the translator changes its language, as a package that sets the language of one mail or one job does.
    app('translator')->setLocale('de');

    expect(app()->getLocale())->toBe('en')
        ->and(array_column($tree->for('web')['sections'], 'label'))->toContain('Allgemein')
        ->and(array_column($tree->for('web')['sections'], 'label'))->not->toContain('General');

    app('translator')->setLocale('en');

    expect(array_column($tree->for('web')['sections'], 'label'))->toContain('General');
});

it('sorts in the language its texts come in, which is the translator\'s, when the app\'s is another', function (string $app, string $translator, array $sorted): void {
    // In Swedish "Ö" is a letter of its own and comes after "Z". In English it sorts with "O".
    config()->set('fin-protector.custom', [
        'one' => ['label' => 'Zebra', 'group' => 'Zebra'],
        'two' => ['label' => 'Öl', 'group' => 'Öl'],
    ]);

    // The app's language first: setting it sets the translator's too. Then the translator's alone, as a package that sets the language of one mail or one job does.
    app()->setLocale($app);
    app('translator')->setLocale($translator);

    $sections = app(PermissionTree::class)->for('web')['sections'];

    expect(app()->getLocale())->toBe($app)
        ->and(array_column($sections[count($sections) - 1]['groups'], 'label'))->toBe($sorted);
})->with([
    'the translator alone speaks Swedish' => ['en', 'sv', ['Zebra', 'Öl']],
    'the app alone speaks Swedish' => ['sv', 'en', ['Öl', 'Zebra']],
]);

it('builds once for a guard and a language in one request', function (): void {
    $tree = app(PermissionTree::class);
    $first = $tree->for('web');
    $before = count(FinProtector::findings());

    expect($tree->for('web'))->toBe($first)
        ->and(app(PermissionTree::class))->toBe($tree)
        ->and(count(FinProtector::findings()))->toBe($before);
});
