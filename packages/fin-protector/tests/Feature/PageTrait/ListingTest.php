<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\FirstOfShared;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\HubCluster;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\InsideOpen;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\OpenPage;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\SalesReport;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\SecondOfShared;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\SharedBase;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Pages\StrictPage;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\RenamingDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\ListDeclared;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\ListWithTrait;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\ThingsResource;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\TraitPageResource;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\TraitResource;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\ClosedStats;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Widgets\OpenStats;

it('lists a class for the trait alone, with one box', function (string $class, EntityType $type, string $key): void {
    $entry = finProtectorEntry($class, 'office');

    expect($entry?->entity->type)->toBe($type)
        ->and($entry->keys)->toBe(['view' => $key])
        ->and(finProtectorRegistryFindings($class))->toBe([]);
})->with([
    'a page' => [StrictPage::class, EntityType::Page, 'strict-page.view'],
    'a widget' => [ClosedStats::class, EntityType::Widget, 'closed-stats.view'],
    'a cluster' => [HubCluster::class, EntityType::Page, 'hub-cluster.view'],
    // The trait is the base's. Each page that extends it has a box and a key of its own.
    'the first page of a shared base' => [FirstOfShared::class, EntityType::Page, 'first-of-shared.view'],
    'the second page of a shared base' => [SecondOfShared::class, EntityType::Page, 'second-of-shared.view'],
]);

it('lists nothing that has neither the trait nor a declaration', function (string $class): void {
    expect(finProtectorEntry($class, 'office'))->toBeNull();
})->with([OpenPage::class, InsideOpen::class, OpenStats::class, SharedBase::class]);

it('reads a declaration on a class that has the trait', function (string $class, array $overrides, array $keys, string $label, string $group): void {
    config()->set('fin-protector.overrides', $overrides);

    $entry = finProtectorEntry($class, 'office');

    expect($entry->keys)->toBe($keys)
        ->and([$entry->label, $entry->group])->toBe([$label, $group]);
})->with([
    'the attribute' => [SalesReport::class, [], ['view' => 'sales-report.view', 'export' => 'sales-report.export'], 'Sales', 'Reports'],
    'an entry under overrides' => [StrictPage::class, [StrictPage::class => ['label' => 'Strict', 'group' => 'Rules', 'key' => 'strict', 'add' => ['print']]], ['view' => 'strict.view', 'print' => 'strict.print'], 'Strict', 'Rules'],
]);

it('takes a declaration on a resource\'s own page for misplaced, and the trait there for none', function (): void {
    Filament::getPanel('office')->pages([ListDeclared::class]);

    expect(finProtectorRegistryFindings(ListWithTrait::class))->toBe([])
        ->and(finProtectorRegistryFindings(ListDeclared::class))->toBe([[FindingType::MisplacedDeclaration, ['resource' => null], 'office']])
        ->and(finProtectorEntry(ListWithTrait::class, 'office'))->toBeNull()
        ->and(finProtectorEntry(ListDeclared::class, 'office'))->toBeNull();
});

it('gives a resource with the trait the boxes it has without it', function (): void {
    $plain = finProtectorEntry(ThingsResource::class, 'office')->keys;

    expect($plain)->toHaveKey('viewAny')
        ->and(finProtectorEntry(TraitResource::class, 'office')->keys)->toBe($plain)
        ->and(finProtectorEntry(TraitPageResource::class, 'office')->keys)->toBe($plain);
});

it('has no box for a page the config leaves out, and still opens it for a role that holds its key', function (string $setting, string $entry, bool $holdsKey, int $status): void {
    config()->set('fin-protector.'.$setting, [$entry]);

    $this->actingAs($this->holderOf($holdsKey ? ['strict-page.view'] : []))->get('/office/strict-page')->assertStatus($status);

    expect(finProtectorEntry(StrictPage::class, 'office'))->toBeNull();
})->with([
    'the class under exclude' => ['exclude', StrictPage::class],
    'its one panel under exclude_panels' => ['exclude_panels', 'office'],
])->with([
    'a role that holds the key' => [true, 200],
    'no role' => [false, 403],
]);

it('asks for the key of the class and the config where the app\'s discovery gives another', function (): void {
    config()->set('fin-protector.resolvers.discovery', RenamingDiscovery::class);

    $this->actingAs($this->holderOf(['strict-page.view']))->get('/office/strict-page')->assertOk();
    $this->nextRequest()->actingAs($this->holderOf(['view_strict_page']))->get('/office/strict-page')->assertForbidden();

    expect(finProtectorEntry(StrictPage::class, 'office')->keys)->toBe(['view' => 'view_strict_page']);
});
