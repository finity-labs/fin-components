<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\ClosedStats;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\LazyStats;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Testing\TestResponse;

/**
 * What the browser posts to fetch a lazy widget, as the page's HTML has it.
 */
function finProtectorLazyLoadOf(TestResponse $page): string
{
    preg_match('/__lazyLoad\(&#039;([^&]+)&#039;\)/', (string) $page->getContent(), $found);

    return $found[1] ?? '';
}

it('draws a widget for whoever holds its key, and the open one beside it for everybody', function (string $path, string $pageKey, string $key, string $text): void {
    $this->actingAs($this->holderOf([$pageKey]))->get($path)
        ->assertOk()->assertDontSee($text)->assertSee('open-stats-drawn');

    $this->nextRequest()->actingAs($this->holderOf([$pageKey, $key]))->get($path)
        ->assertOk()->assertSee($text)->assertSee('open-stats-drawn');
})->with([
    'on the dashboard' => ['/office', 'home.view', 'closed-stats.view', 'closed-stats-drawn'],
    'above a page' => ['/office/sales-report', 'sales-report.view', 'closed-stats.view', 'closed-stats-drawn'],
    'below a page' => ['/office/sales-report', 'sales-report.view', 'footer-stats.view', 'footer-stats-drawn'],
    'on a resource\'s list' => ['/office/plain-things', 'thing.viewAny', 'resource-stats.view', 'resource-stats-drawn'],
]);

it('draws a widget with a second rule only where the permission and the rule both say yes', function (string $widget, string $text, bool $holdsKey, bool $rule, bool $drawn): void {
    config()->set('page-trait.rule', $rule);

    $page = $this->actingAs($this->holderOf(['home.view', ...($holdsKey ? [$widget.'.view'] : [])]))->get('/office')->assertOk();

    expect(str_contains((string) $page->getContent(), $text))->toBe($drawn);
})->with([
    'the widget\'s own rule' => ['strict-stats', 'strict-stats-drawn'],
    'the parent\'s rule' => ['child-of-ruled-stats', 'ruled-stats-drawn'],
])->with([
    'key and rule' => [true, true, true],
    'the key alone' => [true, false, false],
    'the rule alone' => [false, true, false],
    'neither' => [false, false, false],
]);

it('closes the page whose view names a widget by hand, and leaves it out where the view asks first', function (): void {
    $none = $this->holderOf([]);
    $holder = $this->holderOf(['loose-stats.view']);

    $this->actingAs($none)->get('/office/hand-page')->assertForbidden();
    $this->nextRequest()->actingAs($none)->get('/office/hand-guarded-page')->assertOk()->assertSee('hand-page-drawn')->assertDontSee('loose-stats-drawn');

    foreach (['/office/hand-page', '/office/hand-guarded-page'] as $path) {
        $this->nextRequest()->actingAs($holder)->get($path)->assertOk()->assertSee('hand-page-drawn')->assertSee('loose-stats-drawn');
    }
});

it('answers a posted update and a lazy load of a widget only while its key is held', function (): void {
    $user = $this->holderOf(['sales-report.view', 'closed-stats.view', 'lazy-stats.view']);
    $page = $this->actingAs($user)->get('/office/sales-report')->assertOk()->assertDontSee('lazy-stats-drawn');
    $closed = $this->snapshotOf($page, ClosedStats::class);
    $lazy = $this->snapshotOf($page, LazyStats::class);
    $load = finProtectorLazyLoadOf($page);

    $this->nextRequest()->actingAs($user)->postUpdate($closed, 'click')->assertOk();
    $drawn = $this->nextRequest()->actingAs($user)->postUpdate($lazy, '__lazyLoad', [$load])->assertOk();

    expect(Thing::query()->count())->toBe(1)
        ->and((string) $drawn->json('components.0.effects.html'))->toContain('lazy-stats-drawn');

    $user->roles->first()->syncPermissions(['sales-report.view']);
    $user = User::query()->find($user->getKey());

    $this->nextRequest()->actingAs($user)->postUpdate($closed, 'click')->assertForbidden();
    $this->nextRequest()->actingAs($user)->postUpdate($lazy, '__lazyLoad', [$load])->assertForbidden()->assertDontSee('lazy-stats-drawn');

    // Signed out, the panel answers before the widget is asked.
    $this->nextRequest()->postUpdate($closed, 'click')->assertUnauthorized();

    expect(Thing::query()->count())->toBe(1);
});

it('lets the browser call none of the trait\'s methods on a widget, with the key as well', function (string $method): void {
    $user = $this->holderOf(['sales-report.view', 'closed-stats.view']);
    $snapshot = $this->snapshotOf($this->actingAs($user)->get('/office/sales-report')->assertOk(), ClosedStats::class);

    $this->nextRequest()->actingAs($user)->postUpdate($snapshot, $method)->assertForbidden();
})->with(['canAccess', 'canView', 'hasPermission', 'permissionKey', 'bootRequiresPermission']);
