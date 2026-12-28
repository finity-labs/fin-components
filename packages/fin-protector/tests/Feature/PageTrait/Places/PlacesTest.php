<?php

declare(strict_types=1);

use Filament\Auth\Pages\Login;
use Filament\Exceptions\NoDefaultPanelSetException;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\PanelRegistry;
use FinityLabs\FinProtector\Concerns\RequiresPermission;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Officer;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\SalesReport;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\SharedBase;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\PlainComponent;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\TeamMember;
use FinityLabs\FinProtector\Tests\HttpTestCase;

/**
 * Signs in on a panel's own login page, as a person does, and follows where
 * that leads.
 *
 * @return list<array{string, int}> every address on the way with its answer
 */
function finProtectorSignInOn(HttpTestCase $test, string $panel, string $email): array
{
    $login = $test->get('/'.$panel.'/login')->assertOk();
    $answer = $test->nextRequest()->postUpdate($test->snapshotOf($login, Login::class), 'authenticate', updates: ['data.email' => $email, 'data.password' => 'secret'])->assertOk();
    $next = $answer->json('components.0.effects.redirect');
    $way = [];

    // Six is more than any way here takes, and it ends one that goes round in a circle.
    while (is_string($next) && count($way) < 6) {
        $page = $test->nextRequest()->get($next);
        $way[] = [(string) parse_url($next, PHP_URL_PATH), $page->getStatusCode()];
        $next = $page->headers->get('Location');
    }

    return $way;
}

afterEach(fn () => Filament::getPanel('admin')->default());

it('closes a login and a registration page that has the trait to everybody', function (string $path): void {
    $this->get('/door/'.$path)->assertForbidden();
    $this->nextRequest()->actingAs($this->holderOf(['sales-report.view']))->get('/door/'.$path)->assertForbidden();

    // The login of another panel, which is Filament's own.
    $this->nextRequest()->get('/office/login')->assertOk();
})->with(['login', 'register']);

it('opens a profile page for whoever holds its key', function (): void {
    $this->actingAs($this->holderOf([]))->get('/door/profile')->assertForbidden();
    $this->nextRequest()->actingAs($this->holderOf(['closed-profile.view']))->get('/door/profile')->assertOk();
});

it('asks on a panel with tenants as on any other', function (): void {
    $tenant = Thing::create(['name' => 'tenant'])->getKey();
    $none = $this->holderOf([], 'members', TeamMember::class);
    $member = $this->holderOf(['closed-tenant-registration.view', 'closed-tenant-profile.view', 'sales-report.view'], 'members', TeamMember::class);

    // Filament answers a tenant's profile that may not be seen with a 404.
    foreach (['/team/new' => 403, '/team/'.$tenant.'/profile' => 404, '/team/'.$tenant.'/sales-report' => 403] as $path => $refused) {
        $this->nextRequest()->actingAs($none, 'members')->get($path)->assertStatus($refused);
        $this->nextRequest()->actingAs($member, 'members')->get($path)->assertOk();
    }

    $page = $this->nextRequest()->actingAs($member, 'members')->get('/team/'.$tenant.'/sales-report');
    $snapshot = $this->snapshotOf($page, SalesReport::class);

    $this->nextRequest()->actingAs($member, 'members')->postUpdate($snapshot, 'click')->assertOk();

    $member->roles->first()->syncPermissions([]);

    $this->nextRequest()->actingAs(TeamMember::query()->find($member->getKey()), 'members')->postUpdate($snapshot, 'click')->assertForbidden();

    expect(Thing::query()->where('name', 'click')->count())->toBe(1);
});

it('leads whoever signs in to the dashboard, or past it where it was moved from the panel\'s root', function (string $panel, array $keys, array $way): void {
    $user = $this->holderOf($keys);
    $user->update(['password' => bcrypt('secret')]);

    expect(finProtectorSignInOn($this, $panel, $user->email))->toBe($way);
})->with([
    'at the root, another page\'s key' => ['front', ['sales-report.view'], [['/front', 403]]],
    'at the root, its key' => ['front', ['front-dashboard.view'], [['/front', 200]]],
    'moved, another page\'s key' => ['aside', ['sales-report.view'], [['/aside', 302], ['/aside/sales-report', 200]]],
    'moved, its key' => ['aside', ['aside-dashboard.view'], [['/aside', 302], ['/aside/dashboard', 200]]],
]);

it('gives a route outside every panel the key it asks for', function (): void {
    $this->get('/export')->assertForbidden();
    $this->nextRequest()->actingAs($this->holderOf(['sales-report.view']))->get('/export')->assertForbidden();
    $this->nextRequest()->actingAs($this->holderOf(['sales-report.export']))->get('/export')->assertOk()->assertSee('exported');
});

it('asks the user of the default panel outside every panel', function (bool $userHolds, bool $officerHolds, string $says): void {
    $user = $this->holderOf($userHolds ? ['sales-report.view'] : []);
    $officer = $this->holderOf($officerHolds ? ['sales-report.view'] : [], 'backoffice', Officer::class);

    // The guard signed in on last is the one auth() asks when none is named.
    $this->actingAs($user)->actingAs($officer, 'backoffice')->get('/may-see-sales')->assertOk()->assertSeeText($says);
    $this->nextRequest()->get('/may-see-sales')->assertOk()->assertSeeText('no');
})->with([
    'the default panel\'s user holds the key' => [true, false, 'yes'],
    'another guard\'s user holds it' => [false, true, 'no'],
]);

it('refuses outside every panel in an app that has no default one, and asks on a panel as before', function (): void {
    Filament::getPanel('admin')->default(false);

    // Filament remembers the default panel it once found.
    app(PanelRegistry::class)->defaultPanel = null;

    expect(fn () => Filament::getDefaultPanel())->toThrow(NoDefaultPanelSetException::class)
        ->and(SalesReport::permissionKey('export'))->toBe('sales-report.export');

    $holder = $this->holderOf(['sales-report.view']);

    $this->nextRequest()->actingAs($holder)->get('/may-see-sales')->assertOk()->assertSeeText('no');
    $this->nextRequest()->actingAs($holder)->get('/office/sales-report')->assertOk();
    $this->nextRequest()->actingAs($this->holderOf([]))->get('/office/sales-report')->assertForbidden();
});

it('closes a component of the app\'s own that has an address of its own', function (): void {
    $this->get('/plain')->assertForbidden();
    $this->nextRequest()->actingAs($this->holderOf([]))->get('/plain')->assertForbidden();
    $this->nextRequest()->actingAs($this->holderOf([PlainComponent::permissionKey()]))->get('/plain')->assertOk()->assertSee('plain-component-drawn');
});

it('says no for an abstract base and for a class without a name', function (): void {
    $nameless = new class extends Page
    {
        use RequiresPermission;
    };

    $this->actingAs($this->holderOf(['sales-report.view', 'first-of-shared.view']));

    expect(SharedBase::canAccess())->toBeFalse()
        ->and($nameless::canAccess())->toBeFalse();
});
