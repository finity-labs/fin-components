<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\SalesReport;
use Illuminate\Support\Facades\Gate;

it('runs an action for whoever holds the key of its ability, and for nobody else', function (string $action, string $label, array $keys, bool $runs): void {
    $user = $this->holderOf($keys);
    $page = $this->actingAs($user)->get('/office/sales-report')->assertOk();

    expect(str_contains((string) $page->getContent(), $label))->toBe($runs);

    // A hidden or refused action answers 200 too, so what counts is what ran.
    $this->nextRequest()->actingAs($user)->postUpdate($this->snapshotOf($page, SalesReport::class), 'mountAction', [$action]);

    expect(Thing::query()->pluck('name')->all())->toBe($runs ? [$action] : []);
})->with([
    'visible() asks hasPermission()' => ['export', 'Export now'],
    'authorize() is given permissionKey()' => ['send', 'Send now'],
])->with([
    'the page\'s key alone' => [['sales-report.view'], false],
    'the ability\'s key too' => [['sales-report.view', 'sales-report.export'], true],
]);

it('throws for an ability the class does not have, whoever asks', function (string $method, bool $signedIn): void {
    $this->usesPanel('office', $signedIn ? $this->holderOf(['sales-report.view', 'sales-report.export']) : null);

    expect(static fn () => SalesReport::{$method}('exprot'))
        ->toThrow(new InvalidArgumentException(SalesReport::class.' has no ability [exprot]. It has: view, export.'));
})->with(['hasPermission', 'permissionKey'])->with([
    'nobody signed in' => [false],
    'a holder of both keys' => [true],
]);

it('does not ask a method of the page\'s own that has the helper\'s name', function (): void {
    $this->actingAs($this->holderOf([]))->get('/office/own-helper')->assertForbidden();
    $this->nextRequest()->actingAs($this->holderOf(['own-helper.view']))->get('/office/own-helper')->assertOk();
});

it('keeps a page closed to the holder of a key its description names', function (): void {
    $this->actingAs($this->holderOf(['sales-report.view']))->get('/office/payroll')->assertForbidden();
    $this->nextRequest()->actingAs($this->holderOf(['payroll.view']))->get('/office/payroll')->assertOk();
});

it('leaves the order of an app\'s own Gate rules to Laravel', function (Closure $rule, array $keys, int $status): void {
    $rule();

    $this->actingAs($this->holderOf($keys))->get('/office/strict-page')->assertStatus($status);
})->with([
    // Laravel asks each before() in the order it was added and takes the first answer. spatie's was added first and says yes to a holder or nothing.
    'a before() that says yes' => [fn () => Gate::before(static fn (): bool => true), [], 200],
    'a before() that says no, a holder' => [fn () => Gate::before(static fn (): bool => false), ['strict-page.view'], 200],
    // A definition is asked where no before() answered.
    'a definition of the key that says yes' => [fn () => Gate::define('strict-page.view', static fn (): bool => true), [], 200],
    'a definition of the key that says no' => [fn () => Gate::define('strict-page.view', static fn (): bool => false), [], 403],
    // An after() is asked last, and its answer counts where nothing else gave one.
    'an after() that says yes' => [fn () => Gate::after(static fn (): bool => true), [], 200],
]);

it('opens nothing for a row in another spelling', function (string $row): void {
    $this->actingAs($this->holderOf([$row]))->get('/office/sales-report')->assertForbidden();
})->with(['Sales-Report.view', 'sáles-report.view']);
