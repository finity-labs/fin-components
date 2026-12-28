<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Officer;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\SalesReport;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\ListWithTrait;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\TraitPageResource;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\TraitResource;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * The paths the menu of a page leads to: the panel's navigation, and beside
 * a page in a cluster the cluster's own.
 *
 * @return list<string>
 */
function finProtectorPageTraitMenu(TestResponse $page): array
{
    $document = new DOMDocument;
    @$document->loadHTML((string) $page->getContent());
    $paths = [];

    foreach ((new DOMXPath($document))->query('//a[contains(@class, "fi-sidebar-item-btn")]/@href') as $address) {
        $paths[] = (string) parse_url((string) $address->nodeValue, PHP_URL_PATH);
    }

    return $paths;
}

/**
 * Every address of the office panel the trait closes, and what somebody
 * gets there who may open it: a cluster leads on to its first page.
 *
 * @return array<string, int>
 */
function finProtectorPageTraitClosedAddresses(): array
{
    return [
        '/office' => 200,
        '/office/sales-report' => 200,
        '/office/strict-page' => 200,
        '/office/child-of-ruled' => 200,
        '/office/first-of-shared' => 200,
        '/office/second-of-shared' => 200,
        '/office/hub' => 302,
        '/office/hub/inside-closed' => 200,
        '/office/trait-things' => 200,
        '/office/trait-page-things' => 200,
    ];
}

it('answers a page and lists it in the navigation for whoever holds its key', function (string $path, array $keys, int $status, bool $inMenu): void {
    $user = $this->holderOf($keys);

    $this->actingAs($user)->get($path)->assertStatus($status);

    // A page in the cluster that is open to everybody: the panel's navigation is there, and the cluster's.
    $open = $this->nextRequest()->actingAs($user)->get('/office/hub/inside-open')->assertOk();

    expect(in_array($path, finProtectorPageTraitMenu($open), true))->toBe($inMenu);
})->with([
    'a page, no role' => ['/office/sales-report', [], 403, false],
    'a page, another page\'s key' => ['/office/sales-report', ['strict-page.view'], 403, false],
    'a page, the key of its added ability alone' => ['/office/sales-report', ['sales-report.export'], 403, false],
    'a page, its key' => ['/office/sales-report', ['sales-report.view'], 200, true],
    'the dashboard, another page\'s key' => ['/office', ['sales-report.view'], 403, false],
    'the dashboard, its key' => ['/office', ['home.view'], 200, true],
    'a page in the cluster, the cluster\'s key' => ['/office/hub/inside-closed', ['hub-cluster.view'], 403, false],
    'a page in the cluster, its key' => ['/office/hub/inside-closed', ['inside-closed.view'], 200, true],
    'the first page of a shared base, the second one\'s key' => ['/office/first-of-shared', ['second-of-shared.view'], 403, false],
    'the first page of a shared base, its key' => ['/office/first-of-shared', ['first-of-shared.view'], 200, true],
    'the second page of a shared base, the first one\'s key' => ['/office/second-of-shared', ['first-of-shared.view'], 403, false],
    'the second page of a shared base, the base\'s key' => ['/office/second-of-shared', ['shared-base.view'], 403, false],
    'the cluster, no role' => ['/office/hub', [], 403, false],
    'the cluster, the key of a page in it' => ['/office/hub', ['inside-closed.view'], 403, false],
    'the cluster, its key' => ['/office/hub', ['hub-cluster.view'], 302, true],
    'a page without the trait in the closed cluster, no role' => ['/office/hub/inside-open', [], 200, true],
    'a page without the trait, no role' => ['/office/open-page', [], 200, true],
]);

it('opens a page with a second rule only where the permission and the rule both say yes', function (string $page, bool $holdsKey, bool $rule, int $status): void {
    config()->set('page-trait.rule', $rule);

    $user = $this->holderOf($holdsKey ? [$page.'.view'] : []);

    $this->actingAs($user)->get('/office/'.$page)->assertStatus($status);

    $open = $this->nextRequest()->actingAs($user)->get('/office/open-page')->assertOk();

    expect(in_array('/office/'.$page, finProtectorPageTraitMenu($open), true))->toBe($status === 200);
})->with([
    'the page\'s own rule' => ['strict-page'],
    'the parent\'s rule' => ['child-of-ruled'],
])->with([
    'key and rule' => [true, true, 200],
    'the key alone' => [true, false, 403],
    'the rule alone' => [false, true, 403],
    'neither' => [false, false, 403],
]);

it('keeps a resource closed that has the trait, or whose page has it, with every key the editor offers for its model', function (): void {
    $keys = array_values(finProtectorEntry(TraitResource::class, 'office')->keys);
    $user = $this->holderOf($keys);

    expect($keys)->toContain('thing.viewAny')
        ->and(array_values(finProtectorEntry(TraitPageResource::class, 'office')->keys))->toBe($keys)
        ->and(finProtectorEntry(ListWithTrait::class, 'office'))->toBeNull();

    // The same model on a resource without the trait, so it is the trait that closes the other two.
    $this->nextRequest()->actingAs($user)->get('/office/plain-things')->assertOk();
    $this->nextRequest()->actingAs($user)->get('/office/trait-things')->assertForbidden();
    $this->nextRequest()->actingAs($user)->get('/office/trait-page-things')->assertForbidden();
});

it('opens everything for a super admin, who holds no key', function (): void {
    config()->set('fin-protector.super_admin.role', 'super_admin');

    $user = $this->holderOf([])->assignRole(Role::create(['name' => 'super_admin', 'guard_name' => 'web']));
    $answers = [];

    foreach (array_keys(finProtectorPageTraitClosedAddresses()) as $path) {
        $answers[$path] = $this->nextRequest()->actingAs($user)->get($path)->getStatusCode();
    }

    expect($answers)->toBe(finProtectorPageTraitClosedAddresses())
        ->and(Permission::query()->count())->toBe(0);
});

it('reads a wildcard of spatie as spatie reads it', function (array $keys, array $statuses): void {
    config()->set('permission.enable_wildcard_permission', true);

    $user = $this->holderOf($keys);
    $answers = [];

    foreach (array_keys($statuses) as $path) {
        $answers[$path] = $this->nextRequest()->actingAs($user)->get($path)->getStatusCode();
    }

    expect($answers)->toBe($statuses);
})->with([
    'every ability of one page' => [['sales-report.*'], ['/office/sales-report' => 200, '/office/strict-page' => 403, '/office/trait-things' => 403, '/office/trait-page-things' => 403]],
    'everything there is' => [['*'], ['/office/sales-report' => 200, '/office/strict-page' => 200, '/office/trait-things' => 200, '/office/trait-page-things' => 200]],
]);

it('sends whoever is not signed in to the login', function (): void {
    foreach (array_keys(finProtectorPageTraitClosedAddresses()) as $path) {
        $this->nextRequest()->get($path)->assertRedirect('/office/login');
    }
});

it('runs a posted update only while the key is held', function (): void {
    $user = $this->holderOf(['sales-report.view']);
    $snapshot = $this->snapshotOf($this->actingAs($user)->get('/office/sales-report')->assertOk(), SalesReport::class);

    $this->nextRequest()->actingAs($user)->postUpdate($snapshot, 'click')->assertOk();

    expect(Thing::query()->count())->toBe(1);

    $user->roles->first()->syncPermissions([]);

    $this->nextRequest()->actingAs(User::query()->find($user->getKey()))->postUpdate($snapshot, 'click')->assertForbidden();

    // Signed out, the panel answers before the page is asked.
    $this->nextRequest()->postUpdate($snapshot, 'click')->assertUnauthorized();

    expect(Thing::query()->count())->toBe(1);
});

it('lets the browser call none of the trait\'s methods on a page, with the key as well', function (string $method): void {
    $user = $this->holderOf(['sales-report.view', 'sales-report.export']);
    $snapshot = $this->snapshotOf($this->actingAs($user)->get('/office/sales-report')->assertOk(), SalesReport::class);

    $this->nextRequest()->actingAs($user)->postUpdate($snapshot, $method)->assertForbidden();
})->with(['canAccess', 'canView', 'hasPermission', 'permissionKey', 'bootRequiresPermission']);

it('asks the user of the panel the page is on', function (bool $userHolds, bool $officerHolds): void {
    // One id, and a user of each of the two models: a role of the one is no role of the other.
    $user = $this->holderOf($userHolds ? ['sales-report.view'] : []);
    $officer = Officer::query()->findOrFail($user->getKey());

    if ($officerHolds) {
        $officer->assignRole(tap(
            Role::create(['name' => 'officer', 'guard_name' => 'backoffice']),
            static fn (Role $role) => $role->givePermissionTo(Permission::findOrCreate('sales-report.view', 'backoffice')),
        ));
    }

    // Both are signed in, as in one browser with both panels open.
    $signIn = fn () => $this->nextRequest()->actingAs($user)->actingAs($officer, 'backoffice');

    $signIn()->get('/office/sales-report')->assertStatus($userHolds ? 200 : 403);
    $signIn()->get('/backoffice/sales-report')->assertStatus($officerHolds ? 200 : 403);
})->with([
    'the user alone holds the key' => [true, false],
    'the officer alone holds the key' => [false, true],
    'both hold it' => [true, true],
]);
