<?php

declare(strict_types=1);

use Acme\Audit\Pages\Reports\ActivityReport;
use Acme\Audit\Pages\Timeline;
use Acme\Audit\Resources\Entries\EntryResource;
use Acme\Audit\Resources\Entries\UserResource;
use Acme\Audit\Widgets\EntryCount;
use Filament\Facades\Filament;
use FinityLabs\FinProtector\Contracts\BuildsPermissionKeys;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Registry\KeyBuilder;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\MissingModel;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\PinnedRoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Pages\Reports\SalesReport;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Shop\OrderItems\OrderItemResource;
use FinityLabs\FinProtector\Tests\Fixtures\Staff\Resources\PostReviews\PostReviewResource;

/**
 * The classes the key rules are shown on, put on the staff panel.
 */
function finProtectorKeyClasses(): void
{
    Filament::getPanel('staff')
        ->resources([OrderItemResource::class, EntryResource::class, UserResource::class, RoleResource::class, PinnedRoleResource::class])
        ->pages([SalesReport::class, Timeline::class]);

    config()->set('fin-protector.overrides', [Timeline::class => []]);
}

/**
 * The key the package's own builder gives one ability of a class on the
 * staff panel.
 */
function finProtectorBuiltKey(string $class, string $ability): string
{
    return app(KeyBuilder::class)->key(finProtectorEntity(finProtectorDiscover(), $class, 'staff'), $ability);
}

it('builds a resource\'s key from its model: folders, the model, the ability', function (): void {
    finProtectorKeyClasses();

    $keys = array_map(fn (string $ability): string => finProtectorBuiltKey(OrderItemResource::class, $ability), ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny']);

    expect($keys)->toBe(['shop.order-item.viewAny', 'shop.order-item.view', 'shop.order-item.create', 'shop.order-item.update', 'shop.order-item.delete', 'shop.order-item.deleteAny'])
        ->and(finProtectorBuiltKey(OrderResource::class, 'update'))->toBe('order.update');
});

it('builds a page\'s and a widget\'s key from its folders and class', function (): void {
    finProtectorKeyClasses();

    expect(finProtectorBuiltKey(SalesReport::class, 'view'))->toBe('reports.sales-report.view')
        ->and(finProtectorBuiltKey(PostStats::class, 'view'))->toBe('post-stats.view');
});

it('prefixes a key with the package of the model, and a page\'s or widget\'s with the package of its class', function (): void {
    finProtectorKeyClasses();

    expect(finProtectorBuiltKey(EntryResource::class, 'viewAny'))->toBe('audit.entry.viewAny')
        ->and(finProtectorBuiltKey(UserResource::class, 'viewAny'))->toBe('fixtures.user.viewAny')
        ->and(finProtectorBuiltKey(RoleResource::class, 'viewAny'))->toBe('laravel-permission.role.viewAny')
        ->and(finProtectorBuiltKey(Timeline::class, 'view'))->toBe('audit.timeline.view')
        ->and(finProtectorBuiltKey(EntryCount::class, 'view'))->toBe('audit.entry-count.view');
});

it('puts a pinned base where prefix, folders and model would go, as written', function (): void {
    finProtectorKeyClasses();
    config()->set('fin-protector.overrides', [OrderItemResource::class => ['key' => 'Warehouse.Lines']]);

    expect(finProtectorBuiltKey(PinnedRoleResource::class, 'viewAny'))->toBe('role.viewAny')
        ->and(finProtectorBuiltKey(OrderItemResource::class, 'update'))->toBe('Warehouse.Lines.update');
});

it('builds the key of a resource whose model was not found from the resource\'s own class', function (): void {
    Filament::getPanel('staff')->resources([MissingModel::class]);

    expect(finProtectorBuiltKey(MissingModel::class, 'viewAny'))->toBe('fixtures.declarations.missing-model.viewAny');
});

it('takes the folders of a resource whose model was not found from below Resources, not from the root', function (): void {
    // The entry discovery gives such a resource: its class, and no model.
    $entity = new Entity(type: EntityType::Resource, class: OrderItemResource::class, panel: 'staff', abilities: ['viewAny']);

    expect(app(KeyBuilder::class)->key($entity, 'viewAny'))->toBe('shop.order-items.order-item-resource.viewAny');
});

it('counts a model\'s folders from the last Models folder when its namespace has two', function (): void {
    $entity = new Entity(type: EntityType::Resource, class: 'Northwind\\Filament\\Resources\\InvoiceResource', panel: 'staff', abilities: ['viewAny'], model: 'Northwind\\Models\\Legacy\\Models\\Billing\\Invoice');

    expect(app(KeyBuilder::class)->key($entity, 'viewAny'))->toBe('billing.invoice.viewAny');
});

it('gives a class under no root that Composer knows no folders', function (): void {
    $entity = new Entity(type: EntityType::Page, class: 'Legacy\\Admin\\Screens\\AuditTrail', panel: 'staff', abilities: ['view']);

    expect(app(KeyBuilder::class)->key($entity, 'view'))->toBe('audit-trail.view');
});

it('changes the case of folders and names, and never of the ability', function (string $case, string $orderItem, string $page, string $vendor): void {
    finProtectorKeyClasses();
    config()->set('fin-protector.keys.case', $case);

    expect(finProtectorBuiltKey(OrderItemResource::class, 'viewAny'))->toBe($orderItem)
        ->and(finProtectorBuiltKey(SalesReport::class, 'view'))->toBe($page)
        ->and(finProtectorBuiltKey(RoleResource::class, 'deleteAny'))->toBe($vendor)
        ->and(finProtectorBuiltKey(PinnedRoleResource::class, 'deleteAny'))->toBe('role.deleteAny');
})->with([
    'kebab' => ['kebab', 'shop.order-item.viewAny', 'reports.sales-report.view', 'laravel-permission.role.deleteAny'],
    'snake' => ['snake', 'shop.order_item.viewAny', 'reports.sales_report.view', 'laravel_permission.role.deleteAny'],
    'camel' => ['camel', 'shop.orderItem.viewAny', 'reports.salesReport.view', 'laravelPermission.role.deleteAny'],
    'pascal' => ['pascal', 'Shop.OrderItem.viewAny', 'Reports.SalesReport.view', 'LaravelPermission.Role.deleteAny'],
]);

it('builds from the template, and drops the separator of a part that is empty', function (string $format, string $case, string $orderItem, string $order, string $pinned): void {
    finProtectorKeyClasses();
    config()->set('fin-protector.keys', ['format' => $format, 'case' => $case]);

    expect(finProtectorBuiltKey(OrderItemResource::class, 'viewAny'))->toBe($orderItem)
        ->and(finProtectorBuiltKey(OrderResource::class, 'viewAny'))->toBe($order)
        ->and(finProtectorBuiltKey(PinnedRoleResource::class, 'viewAny'))->toBe($pinned)
        ->and(app(KeyBuilder::class)->problems())->toBe([]);
})->with([
    'the default' => ['{folders}.{model}.{ability}', 'kebab', 'shop.order-item.viewAny', 'order.viewAny', 'role.viewAny'],
    'ability first' => ['{ability}:{model}', 'pascal', 'viewAny:OrderItem', 'viewAny:Order', 'viewAny:role'],
    'folders last' => ['{model}.{ability}@{folders}', 'kebab', 'order-item.viewAny@shop', 'order.viewAny', 'role.viewAny'],
    'text around it' => ['can:{folders}/{model}/{ability}', 'snake', 'can:shop/order_item/viewAny', 'can:order/viewAny', 'can:role/viewAny'],
]);

it('joins folders with the text that follows them in the template, or the text before them when the template ends with them', function (string $format, string $case, string $twoFolders, string $packageFolders, string $pinned): void {
    Filament::getPanel('staff')->resources([MissingModel::class, PinnedRoleResource::class])->pages([ActivityReport::class]);
    config()->set('fin-protector.overrides', [ActivityReport::class => []]);
    config()->set('fin-protector.keys', ['format' => $format, 'case' => $case]);

    expect(finProtectorBuiltKey(MissingModel::class, 'viewAny'))->toBe($twoFolders)
        ->and(finProtectorBuiltKey(ActivityReport::class, 'view'))->toBe($packageFolders)
        ->and(finProtectorBuiltKey(PinnedRoleResource::class, 'viewAny'))->toBe($pinned)
        ->and(app(KeyBuilder::class)->problems())->toBe([]);
})->with([
    'the default' => ['{folders}.{model}.{ability}', 'kebab', 'fixtures.declarations.missing-model.viewAny', 'audit.reports.activity-report.view', 'role.viewAny'],
    'a slash' => ['{folders}/{model}/{ability}', 'kebab', 'fixtures/declarations/missing-model/viewAny', 'audit/reports/activity-report/view', 'role/viewAny'],
    'text around it' => ['can:{folders}/{model}:{ability}', 'snake', 'can:fixtures/declarations/missing_model:viewAny', 'can:audit/reports/activity_report:view', 'can:role:viewAny'],
    'more than one character' => ['{folders}::{model}.{ability}', 'kebab', 'fixtures::declarations::missing-model.viewAny', 'audit::reports::activity-report.view', 'role.viewAny'],
    'folders last' => ['{model}.{ability}@{folders}', 'kebab', 'missing-model.viewAny@fixtures@declarations', 'activity-report.view@audit@reports', 'role.viewAny'],
    'folders last, with text after them' => ['{model}.{ability}[{folders}]', 'kebab', 'missing-model.viewAny[fixtures]declarations]', 'activity-report.view[audit]reports]', 'role.viewAny]'],
    'nothing between folders and model' => ['{ability}:{folders}{model}', 'pascal', 'viewAny:FixturesDeclarationsMissingModel', 'view:AuditReportsActivityReport', 'viewAny:role'],
    'folders twice' => ['{folders}.{model}.{ability}@{folders}', 'kebab', 'fixtures.declarations.missing-model.viewAny@fixtures@declarations', 'audit.reports.activity-report.view@audit@reports', 'role.viewAny'],
    'no folders' => ['{model}:{ability}', 'kebab', 'missing-model:viewAny', 'activity-report:view', 'role:viewAny'],
]);

it('leaves the dots of a pinned base alone, whatever joins the folders', function (): void {
    finProtectorKeyClasses();
    config()->set('fin-protector.overrides', [OrderItemResource::class => ['key' => 'Warehouse.Lines']]);
    config()->set('fin-protector.keys', ['format' => '{folders}/{model}/{ability}']);

    expect(finProtectorBuiltKey(OrderItemResource::class, 'update'))->toBe('Warehouse.Lines/update');
});

it('puts the package\'s prefix first among the folders, so a template without folders has neither', function (): void {
    Filament::getPanel('staff')->resources([EntryResource::class]);
    config()->set('fin-protector.keys', ['format' => '{model}:{ability}']);

    expect(finProtectorBuiltKey(EntryResource::class, 'view'))->toBe('entry:view');
});

it('leads the folders with the package\'s prefix when a package\'s class sits in a sub-folder', function (): void {
    Filament::getPanel('staff')->pages([ActivityReport::class]);
    config()->set('fin-protector.overrides', [ActivityReport::class => []]);

    expect(finProtectorBuiltKey(ActivityReport::class, 'view'))->toBe('audit.reports.activity-report.view');
});

it('says what is wrong with a template or a case that cannot work, and builds with the default', function (mixed $keys, array $fields): void {
    finProtectorKeyClasses();
    config()->set('fin-protector.keys', $keys);

    expect(finProtectorBuiltKey(OrderItemResource::class, 'viewAny'))->toBe('shop.order-item.viewAny')
        ->and(array_column(app(KeyBuilder::class)->problems(), 0))->toBe($fields);
})->with([
    'no ability' => [['format' => '{folders}.{model}'], ['keys.format']],
    'no model' => [['format' => '{folders}.{ability}'], ['keys.format']],
    'an unknown placeholder' => [['format' => '{folder}.{model}.{ability}'], ['keys.format']],
    'not a string' => [['format' => ['{model}.{ability}'], 'case' => 'SCREAMING'], ['keys.format', 'keys.case']],
    'a host file that sets only the case, wrongly' => [['case' => 'Kebab'], ['keys.case']],
    'both cases wrongly, each said' => [['case' => 'PASCAL', 'ability_case' => 'PASCAL'], ['keys.case', 'keys.ability_case']],
    'the whole block replaced by a string' => ['{model}.{ability}', ['keys']],
]);

it('reads each of the three settings by itself, so a host file may set only one', function (array $keys, string $expected): void {
    finProtectorKeyClasses();
    config()->set('fin-protector.keys', $keys);

    expect(finProtectorBuiltKey(OrderItemResource::class, 'viewAny'))->toBe($expected)
        ->and(app(KeyBuilder::class)->problems())->toBe([]);
})->with([
    'the format' => [['format' => '{model}:{ability}'], 'order-item:viewAny'],
    'the case of names' => [['case' => 'snake'], 'shop.order_item.viewAny'],
    'the case of the ability' => [['ability_case' => 'snake'], 'shop.order-item.view_any'],
]);

it('gives the ability a case of its own, apart from the case of folders and names', function (string $abilityCase, string $resource, string $page, string $vendor): void {
    finProtectorKeyClasses();
    config()->set('fin-protector.keys', ['format' => '{ability}:{model}', 'case' => 'pascal', 'ability_case' => $abilityCase]);

    expect(finProtectorBuiltKey(PostReviewResource::class, 'viewAny'))->toBe($resource)
        ->and(finProtectorBuiltKey(SalesReport::class, 'view'))->toBe($page)
        ->and(finProtectorBuiltKey(RoleResource::class, 'forceDeleteAny'))->toBe($vendor)
        ->and(app(KeyBuilder::class)->problems())->toBe([]);
})->with([
    'kebab' => ['kebab', 'view-any:Post', 'view:SalesReport', 'force-delete-any:Role'],
    'snake' => ['snake', 'view_any:Post', 'view:SalesReport', 'force_delete_any:Role'],
    'camel' => ['camel', 'viewAny:Post', 'view:SalesReport', 'forceDeleteAny:Role'],
    'pascal' => ['pascal', 'ViewAny:Post', 'View:SalesReport', 'ForceDeleteAny:Role'],
]);

it('leaves the ability as Laravel writes it when its case is left out or null, whatever the case of names', function (array $keys, string $expected): void {
    finProtectorKeyClasses();
    config()->set('fin-protector.keys', $keys);

    expect(finProtectorBuiltKey(OrderItemResource::class, 'viewAny'))->toBe($expected)
        ->and(app(KeyBuilder::class)->problems())->toBe([]);
})->with([
    'left out' => [['format' => '{ability}:{model}', 'case' => 'pascal'], 'viewAny:OrderItem'],
    'null' => [['format' => '{ability}:{model}', 'case' => 'pascal', 'ability_case' => null], 'viewAny:OrderItem'],
    'left out, default format' => [['case' => 'snake'], 'shop.order_item.viewAny'],
    'the format and the case of names as shipped, the ability\'s case left out' => [['format' => '{folders}.{model}.{ability}', 'case' => 'kebab'], 'shop.order-item.viewAny'],
    'the block as shipped, read from the config file' => [(require dirname(__DIR__, 3).'/config/fin-protector.php')['keys'], 'shop.order-item.viewAny'],
]);

it('changes the ability alone and leaves folders and names to their own case', function (): void {
    finProtectorKeyClasses();
    config()->set('fin-protector.keys', ['ability_case' => 'kebab', 'case' => 'pascal']);

    expect(finProtectorBuiltKey(OrderItemResource::class, 'viewAny'))->toBe('Shop.OrderItem.view-any');

    config()->set('fin-protector.keys', ['ability_case' => 'pascal']);

    expect(finProtectorBuiltKey(OrderItemResource::class, 'viewAny'))->toBe('shop.order-item.ViewAny');
});

it('gives the ability its case under a pinned base too, and leaves the base as written', function (): void {
    finProtectorKeyClasses();
    config()->set('fin-protector.overrides', [OrderItemResource::class => ['key' => 'Warehouse.Lines']]);
    config()->set('fin-protector.keys', ['format' => '{ability}:{model}', 'case' => 'kebab', 'ability_case' => 'pascal']);

    expect(finProtectorBuiltKey(PinnedRoleResource::class, 'viewAny'))->toBe('ViewAny:role')
        ->and(finProtectorBuiltKey(OrderItemResource::class, 'deleteAny'))->toBe('DeleteAny:Warehouse.Lines');
});

it('cases an ability that is not written in camel case by its words: a dot and a colon stay where they are and break no word, and every capital starts one', function (string $ability, string $kebab, string $snake, string $camel, string $pascal): void {
    $entity = new Entity(type: EntityType::Resource, class: OrderResource::class, panel: 'staff', abilities: [$ability], key: 'order');
    $built = [];

    foreach (KeyBuilder::CASES as $case) {
        config()->set('fin-protector.keys', ['format' => '{model}|{ability}', 'ability_case' => $case]);
        $built[] = app(KeyBuilder::class)->key($entity, $ability);
    }

    expect($built)->toBe(['order|'.$kebab, 'order|'.$snake, 'order|'.$camel, 'order|'.$pascal]);
})->with([
    'camel case' => ['sendTest', 'send-test', 'send_test', 'sendTest', 'SendTest'],
    'snake case' => ['send_test', 'send-test', 'send_test', 'sendTest', 'SendTest'],
    'kebab case' => ['view-any', 'view-any', 'view_any', 'viewAny', 'ViewAny'],
    'pascal case' => ['ViewAny', 'view-any', 'view_any', 'viewAny', 'ViewAny'],
    'one word' => ['view', 'view', 'view', 'view', 'View'],
    'a digit' => ['export2fa', 'export2fa', 'export2fa', 'export2fa', 'Export2fa'],
    'a digit before a capital' => ['viewV2', 'view-v2', 'view_v2', 'viewV2', 'ViewV2'],
    'capitals in a row' => ['exportPDF', 'export-p-d-f', 'export_p_d_f', 'exportPDF', 'ExportPDF'],
    'a dot' => ['reports.export', 'reports.export', 'reports.export', 'reports.export', 'Reports.export'],
    'a dot and a capital' => ['reports.exportAll', 'reports.export-all', 'reports.export_all', 'reports.exportAll', 'Reports.exportAll'],
    'a space' => ['send test', 'send-test', 'send_test', 'sendTest', 'SendTest'],
    'capitals only' => ['VIEW', 'v-i-e-w', 'v_i_e_w', 'vIEW', 'VIEW'],
    'a colon' => ['export:pdf', 'export:pdf', 'export:pdf', 'export:pdf', 'Export:pdf'],
]);

it('keeps an ability with no word in it as written, since its case would leave nothing of it', function (string $ability): void {
    $entity = new Entity(type: EntityType::Resource, class: OrderResource::class, panel: 'staff', abilities: [$ability], key: 'order');
    $built = [];

    foreach (KeyBuilder::CASES as $case) {
        config()->set('fin-protector.keys', ['format' => '{model}|{ability}', 'ability_case' => $case]);
        $built[] = app(KeyBuilder::class)->key($entity, $ability);
    }

    expect($built)->toBe(array_fill(0, 4, 'order|'.$ability));
})->with(['_', '-', '__', ' ']);

it('says what is wrong with an ability case that is none of the four, and leaves the ability as written', function (mixed $abilityCase): void {
    finProtectorKeyClasses();
    config()->set('fin-protector.keys', ['format' => '{ability}:{model}', 'case' => 'pascal', 'ability_case' => $abilityCase]);

    expect(finProtectorBuiltKey(OrderItemResource::class, 'viewAny'))->toBe('viewAny:OrderItem')
        ->and(app(KeyBuilder::class)->problems())->toBe([['keys.ability_case', 'kebab, snake, camel, pascal']]);
})->with([
    'another spelling' => ['Pascal'],
    'a case this version does not have' => ['upper_snake'],
    'an empty string' => [''],
    'a number' => [1],
    'true' => [true],
    'a list' => [['pascal']],
]);

it('is a final class behind the contract a host\'s builder implements', function (): void {
    expect(app(KeyBuilder::class))->toBeInstanceOf(BuildsPermissionKeys::class)
        ->and((new ReflectionClass(KeyBuilder::class))->isFinal())->toBeTrue();
});
