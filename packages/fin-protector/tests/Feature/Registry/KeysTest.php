<?php

declare(strict_types=1);

use Acme\Audit\Pages\Timeline;
use Acme\Audit\Resources\Entries\EntryResource;
use Acme\Audit\Resources\Entries\UserResource;
use Filament\Facades\Filament;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\BadKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\KeysByMethod;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\PinnedRoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Pages\Reports\SalesReport;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Shop\OrderItems\OrderItemResource;
use FinityLabs\FinProtector\Tests\Fixtures\Staff\Resources\PostReviews\PostReviewResource;

/**
 * The classes the key rules are shown on, put on the staff panel.
 */
function finProtectorKeyFixtures(): void
{
    Filament::getPanel('staff')
        ->resources([OrderItemResource::class, EntryResource::class, UserResource::class, RoleResource::class])
        ->pages([SalesReport::class, Timeline::class]);

    config()->set('fin-protector.overrides', [Timeline::class => []]);
}

it('gives an entry the key of every ability it offers, in the entry\'s order', function (): void {
    finProtectorKeyFixtures();

    expect(finProtectorEntry(OrderItemResource::class, 'staff')->keys)->toBe([
        'viewAny' => 'shop.order-item.viewAny',
        'view' => 'shop.order-item.view',
        'create' => 'shop.order-item.create',
        'update' => 'shop.order-item.update',
        'delete' => 'shop.order-item.delete',
        'deleteAny' => 'shop.order-item.deleteAny',
    ])
        ->and(finProtectorEntry(OrderResource::class, 'staff')->keys['update'])->toBe('order.update')
        ->and(finProtectorEntry(SalesReport::class, 'staff')->keys)->toBe(['view' => 'reports.sales-report.view'])
        ->and(finProtectorEntry(EntryResource::class, 'staff')->keys['viewAny'])->toBe('audit.entry.viewAny')
        ->and(finProtectorEntry(RoleResource::class, 'staff')->keys['viewAny'])->toBe('laravel-permission.role.viewAny')
        ->and(FinProtector::keys())->toContain('shop.order-item.deleteAny', 'audit.timeline.view', 'fixtures.user.viewAny');
});

it('gives two resources on one model the same keys', function (): void {
    expect(finProtectorEntry(PostReviewResource::class, 'staff')->keys['viewAny'])->toBe('post.viewAny')
        ->and(finProtectorEntry(PostResource::class, 'staff')->keys['viewAny'])->toBe('post.viewAny')
        ->and(FinProtector::find('post.viewAny')->sources)->toBe([PostResource::class, PostReviewResource::class])
        ->and(FinProtector::find('post.viewAny')->panels)->toBe(['admin', 'staff'])
        ->and(FinProtector::collisions())->toBe([]);
});

it('pins the base with key, and single abilities with keys', function (): void {
    Filament::getPanel('staff')->resources([PinnedRoleResource::class]);

    expect(finProtectorEntry(PinnedRoleResource::class, 'staff')->keys)->toBe([
        'viewAny' => 'role.viewAny',
        'view' => 'role.view',
        'create' => 'role.create',
        'update' => 'role.update',
        'delete' => 'role.delete',
        'deleteAny' => 'roles:purge',
    ])
        ->and(finProtectorRegistryFindings(PinnedRoleResource::class))->toBe([
            [FindingType::UnknownAbility, ['layer' => 'class', 'field' => 'keys', 'ability' => 'export'], 'staff'],
        ]);
});

it('keeps an exact key as written, whatever the template and the case', function (): void {
    Filament::getPanel('staff')->resources([PinnedRoleResource::class]);
    config()->set('fin-protector.keys', ['format' => '{ability}:{model}', 'case' => 'pascal']);

    expect(finProtectorEntry(PinnedRoleResource::class, 'staff')->keys['deleteAny'])->toBe('roles:purge')
        ->and(finProtectorEntry(PinnedRoleResource::class, 'staff')->keys['viewAny'])->toBe('viewAny:role')
        ->and(finProtectorEntry(OrderResource::class, 'staff')->keys['viewAny'])->toBe('viewAny:Order');
});

it('reads keys from the attribute, the static method and the config, the later layer winning per ability', function (): void {
    Filament::getPanel('staff')->resources([PinnedRoleResource::class])->pages([KeysByMethod::class, Timeline::class]);
    config()->set('fin-protector.overrides', [
        Timeline::class => ['keys' => ['view' => 'view-audit-log']],
        PinnedRoleResource::class => ['add' => ['export'], 'keys' => ['deleteAny' => 'roles.wipe', 'view' => 'roles.show']],
    ]);

    $pinned = finProtectorEntry(PinnedRoleResource::class, 'staff');

    expect(finProtectorEntry(KeysByMethod::class, 'staff')->keys)->toBe(['view' => 'reports.sales'])
        ->and(finProtectorEntry(Timeline::class, 'staff')->keys)->toBe(['view' => 'view-audit-log'])
        ->and($pinned->keys['deleteAny'])->toBe('roles.wipe')
        ->and($pinned->keys['view'])->toBe('roles.show')
        ->and($pinned->keys['export'])->toBe('never-offered')
        ->and($pinned->keys['update'])->toBe('role.update')
        ->and($pinned->entity->keys)->toBe(['deleteAny' => 'roles.wipe', 'export' => 'never-offered', 'view' => 'roles.show'])
        ->and(finProtectorRegistryFindings(PinnedRoleResource::class))->toBe([]);
});

it('records an entry under keys that is not ability => key', function (): void {
    Filament::getPanel('staff')->pages([BadKeys::class]);

    expect(finProtectorEntry(BadKeys::class, 'staff')->keys)->toBe(['view' => 'fixtures.keys.bad-keys.view', 'export' => 'audit.export'])
        ->and(finProtectorRegistryFindings(BadKeys::class))->toBe([
            [FindingType::InvalidValue, ['layer' => 'class', 'field' => 'keys', 'expected' => 'ability => key'], 'staff'],
            [FindingType::InvalidValue, ['layer' => 'class', 'field' => 'keys', 'expected' => 'ability => key'], 'staff'],
            [FindingType::InvalidValue, ['layer' => 'class', 'field' => 'keys', 'expected' => 'ability => key'], 'staff'],
        ]);
});

it('records a template or a case that cannot work, and builds with the default', function (mixed $keys, array $subjects): void {
    finProtectorKeyFixtures();
    config()->set('fin-protector.keys', $keys);

    expect(finProtectorEntry(OrderItemResource::class, 'staff')->keys['viewAny'])->toBe('shop.order-item.viewAny');

    foreach ($subjects as $subject) {
        expect(array_column(finProtectorRegistryFindings($subject), 0))->toBe([FindingType::InvalidValue]);
    }
})->with([
    'no ability' => [['format' => '{folders}.{model}'], ['keys.format']],
    'no model' => [['format' => '{folders}.{ability}'], ['keys.format']],
    'an unknown placeholder' => [['format' => '{folder}.{model}.{ability}'], ['keys.format']],
    'not a string' => [['format' => ['{model}.{ability}'], 'case' => 'SCREAMING'], ['keys.format', 'keys.case']],
    'a host file that sets only the case, wrongly' => [['case' => 'Kebab'], ['keys.case']],
    'the whole block replaced by a string' => ['{model}.{ability}', ['keys']],
]);

it('offers every built key in the ability\'s case, and keeps an exact key and a custom key as written', function (): void {
    Filament::getPanel('staff')->resources([PinnedRoleResource::class])->pages([SalesReport::class]);
    config()->set('fin-protector.keys', ['format' => '{ability}:{model}', 'case' => 'pascal', 'ability_case' => 'pascal']);
    config()->set('fin-protector.custom', ['exportEverything' => ['label' => 'Export everything']]);
    config()->set('fin-protector.overrides', [SalesReport::class => ['add' => ['send_test'], 'keys' => ['view' => 'view.sales']]]);

    expect(finProtectorEntry(PostReviewResource::class, 'staff')->keys['viewAny'])->toBe('ViewAny:Post')
        ->and(finProtectorEntry(PinnedRoleResource::class, 'staff')->keys)->toBe([
            'viewAny' => 'ViewAny:role',
            'view' => 'View:role',
            'create' => 'Create:role',
            'update' => 'Update:role',
            'delete' => 'Delete:role',
            'deleteAny' => 'roles:purge',
        ])
        ->and(finProtectorEntry(SalesReport::class, 'staff')->keys)->toBe(['view' => 'view.sales', 'send_test' => 'SendTest:SalesReport'])
        ->and(array_keys(finProtectorEntry(SalesReport::class, 'staff')->abilityLabels))->toBe(['view', 'send_test'])
        ->and(FinProtector::find('exportEverything'))->not->toBeNull()
        ->and(FinProtector::find('ExportEverything'))->toBeNull()
        ->and(FinProtector::keys())->toContain('ViewAny:Post', 'SendTest:SalesReport', 'roles:purge', 'view.sales', 'exportEverything')
        ->and(finProtectorRegistryFindings('keys.ability_case'))->toBe([]);
});

it('records an ability case that is none of the four, and builds with the ability as written', function (): void {
    finProtectorKeyFixtures();
    config()->set('fin-protector.keys', ['format' => '{ability}:{model}', 'case' => 'pascal', 'ability_case' => 'studly']);

    expect(finProtectorEntry(OrderItemResource::class, 'staff')->keys['viewAny'])->toBe('viewAny:OrderItem')
        ->and(finProtectorRegistryFindings('keys.ability_case'))->toBe([
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'keys.ability_case', 'expected' => 'kebab, snake, camel, pascal'], null],
        ]);
});

it('records a name under keys that is none of the three, and nothing for the three it reads', function (array $keys, string $built, array $findings): void {
    finProtectorKeyFixtures();
    config()->set('fin-protector.keys', $keys);

    expect(finProtectorEntry(OrderItemResource::class, 'staff')->keys['viewAny'])->toBe($built)
        ->and(finProtectorRegistryFindings('keys'))->toBe($findings);
})->with([
    'a misspelt name' => [['format' => '{ability}:{model}', 'case' => 'pascal', 'abilty_case' => 'pascal'], 'viewAny:OrderItem', [[FindingType::UnknownArgument, ['layer' => 'config', 'argument' => 'abilty_case'], null]]],
    'two misspelt names, each recorded, in the block\'s order' => [['format' => '{ability}:{model}', 'case' => 'pascal', 'abilty_case' => 'pascal', 'seperator' => ':'], 'viewAny:OrderItem', [
        [FindingType::UnknownArgument, ['layer' => 'config', 'argument' => 'abilty_case'], null],
        [FindingType::UnknownArgument, ['layer' => 'config', 'argument' => 'seperator'], null],
    ]],
    'the three it reads' => [['format' => '{ability}:{model}', 'case' => 'pascal', 'ability_case' => 'pascal'], 'ViewAny:OrderItem', []],
]);

it('lets a host file set one of the three settings and keeps the default of the others', function (): void {
    finProtectorKeyFixtures();
    config()->set('fin-protector.keys', ['case' => 'snake']);

    expect(finProtectorEntry(OrderItemResource::class, 'staff')->keys['viewAny'])->toBe('shop.order_item.viewAny')
        ->and(FinProtector::findings())->toHaveCount(2);
});

it('builds the same keys from a config that went through a cache file', function (): void {
    finProtectorKeyFixtures();
    config()->set('fin-protector.keys', ['format' => '{ability}@{folders}.{model}', 'case' => 'snake']);
    config()->set('fin-protector.custom', ['impersonate-users' => ['label' => 'Impersonate users']]);

    $before = FinProtector::keys();

    // The form the framework's config cache command writes: an exported array in a file that is required back.
    $bare = tempnam(sys_get_temp_dir(), 'config');
    $file = $bare.'.php';

    try {
        file_put_contents($file, '<?php return '.var_export(['fin-protector' => config('fin-protector')], true).';'.PHP_EOL);
        $cached = require $file;
    } finally {
        foreach ([$file, $bare] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    config()->set('fin-protector', $cached['fin-protector']);
    FinProtector::forget();

    expect($cached['fin-protector'])->toBe(config('fin-protector'))
        ->and(FinProtector::keys())->toBe($before)
        ->and($before)->toContain('viewAny@shop.order_item', 'impersonate-users');
});
