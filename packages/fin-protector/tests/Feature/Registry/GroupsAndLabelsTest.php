<?php

declare(strict_types=1);

use Acme\Audit\Resources\Entries\EntryResource;
use Acme\Audit\Widgets\EntryCount;
use Filament\Facades\Filament;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Tests\Fixtures\Clusters\Settings\Pages\GeneralSettings;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\BrokenTexts;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\SecondStatsResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;
use FinityLabs\FinProtector\Tests\Fixtures\Widgets\RevenueChart;

it('gives every entry its group, its label and a label for each ability', function (): void {
    $posts = finProtectorEntry(PostResource::class, 'admin');
    $settings = finProtectorEntry(GeneralSettings::class, 'admin');

    expect([$posts->group, $posts->label, $posts->description])->toBe(['Blog', 'Posts', null])
        ->and($posts->abilityLabels)->toBe([
            'viewAny' => 'List',
            'view' => 'View',
            'create' => 'Create',
            'update' => 'Edit',
            'delete' => 'Delete',
            'restore' => 'Restore',
            'restoreAny' => 'Restore selected',
            'forceDelete' => 'Force delete',
            'forceDeleteAny' => 'Force delete selected',
            'publish' => 'Publish post',
        ])
        ->and([$settings->group, $settings->label])->toBe(['Settings', 'General Settings'])
        ->and($settings->abilityLabels)->toBe(['view' => 'View', 'save' => 'Save settings'])
        ->and(finProtectorEntry(OrderResource::class, 'staff')->group)->toBeNull();
});

it('puts a widget of the panel under Dashboard and a widget of a resource in that resource\'s group', function (): void {
    expect(finProtectorEntry(RevenueChart::class, 'admin')->group)->toBe('Dashboard')
        ->and(finProtectorEntry(PostStats::class, 'admin')->group)->toBe('Blog')
        ->and(finProtectorEntry(PostStats::class, 'admin')->entity->resources)->toBe([PostResource::class])
        ->and(finProtectorEntry(PostStats::class, 'admin')->entity->registeredPlainly)->toBeFalse();

    Filament::getPanel('admin')->widgets([PostStats::class]);
    FinProtector::forget();

    expect(finProtectorEntry(PostStats::class, 'admin')->group)->toBe('Dashboard')
        ->and(finProtectorEntry(PostStats::class, 'staff')->group)->toBe('Blog');

    config()->set('fin-protector.overrides', [PostStats::class => ['group' => 'Numbers'], PostResource::class => ['group' => 'Writing']]);
    FinProtector::forget();

    expect(finProtectorEntry(PostStats::class, 'staff')->group)->toBe('Numbers');

    config()->set('fin-protector.overrides', [PostResource::class => ['group' => 'Writing']]);
    FinProtector::forget();

    expect(finProtectorEntry(PostStats::class, 'staff')->group)->toBe('Writing');
});

it('puts a widget that two resources show in the group of the first one', function (): void {
    Filament::getPanel('staff')->resources([SecondStatsResource::class]);

    $stats = finProtectorEntry(PostStats::class, 'staff');

    expect($stats->entity->resources)->toBe([PostResource::class, SecondStatsResource::class])
        ->and(finProtectorEntry(SecondStatsResource::class, 'staff')->group)->toBe('Numbers')
        ->and($stats->group)->toBe('Blog');
});

it('puts a package\'s widget that only its resource shows in that resource\'s group, and on the panel\'s list under Dashboard with the package\'s name', function (): void {
    Filament::getPanel('staff')->resources([EntryResource::class]);

    expect(finProtectorEntry(EntryCount::class, 'staff')->group)->toBe('Help (audit)');

    Filament::getPanel('staff')->widgets([EntryCount::class]);
    FinProtector::forget();

    expect(finProtectorEntry(EntryCount::class, 'staff')->group)->toBe('Dashboard (audit)');
});

it('labels a custom permission by its label, or by its key as words', function (): void {
    config()->set('fin-protector.custom', ['impersonate-users' => [], 'reports.export.all' => ['group' => 'Reporting', 'description' => 'Everything']]);

    expect(FinProtector::find('impersonate-users')->label)->toBe('Impersonate Users')
        ->and(FinProtector::find('reports.export.all')->label)->toBe('Reports Export All')
        ->and(FinProtector::find('reports.export.all')->group)->toBe('Reporting')
        ->and(FinProtector::find('reports.export.all')->description)->toBe('Everything')
        ->and(FinProtector::find('acme.purge')->label)->toBe('Purge the media library')
        ->and(FinProtector::find('acme.purge')->ability)->toBeNull();
});

it('records a wrong entry in the map of ability labels, and reads the rest', function (): void {
    config()->set('fin-protector.ability_labels', ['viewAny' => 'Browse', 'delete' => 7]);

    $labels = finProtectorEntry(OrderResource::class, 'staff')->abilityLabels;

    expect($labels['viewAny'])->toBe('Browse')
        ->and($labels['delete'])->toBe('Delete')
        ->and(finProtectorRegistryFindings('ability_labels'))->toBe([
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'ability_labels', 'expected' => 'ability => label'], null],
        ]);
});

it('builds every text in the language of the moment it is read', function (): void {
    app('translator')->addLines(['permissions.blog' => 'Blog posts', 'permissions.publish' => 'Publish'], 'en');
    app('translator')->addLines(['permissions.blog' => 'Articles de blog', 'permissions.publish' => 'Publier'], 'fr');
    config()->set('fin-protector.overrides', [PostResource::class => ['group' => 'permissions.blog', 'label' => 'permissions.blog', 'description' => 'permissions.blog', 'add' => ['publish' => 'permissions.publish']]]);
    config()->set('fin-protector.custom', ['impersonate-users' => ['label' => 'permissions.publish', 'group' => 'permissions.blog']]);

    // Filament's own two lines, read in each language. Its wording is not pinned here, only that it has one per language.
    $edit = fn (string $locale): string => __('filament-actions::edit.single.label', [], $locale);
    $dashboard = fn (string $locale): string => __('filament-panels::pages/dashboard.title', [], $locale);

    expect($edit('fr'))->not->toBe($edit('en'))
        ->and($dashboard('fr'))->not->toBe($dashboard('en'));

    $english = finProtectorEntry(PostResource::class, 'admin');
    $englishDashboard = finProtectorEntry(RevenueChart::class, 'admin')->group;

    app()->setLocale('fr');

    $french = finProtectorEntry(PostResource::class, 'admin');

    expect([$english->group, $english->label, $english->description, $english->abilityLabels['publish'], $english->abilityLabels['update']])->toBe(['Blog posts', 'Blog posts', 'Blog posts', 'Publish', $edit('en')])
        ->and([$french->group, $french->label, $french->description, $french->abilityLabels['publish'], $french->abilityLabels['update']])->toBe(['Articles de blog', 'Articles de blog', 'Articles de blog', 'Publier', $edit('fr')])
        ->and($englishDashboard)->toBe($dashboard('en'))
        ->and(finProtectorEntry(RevenueChart::class, 'admin')->group)->toBe($dashboard('fr'))
        ->and(FinProtector::find('impersonate-users')->label)->toBe('Publier')
        ->and(FinProtector::find('impersonate-users')->group)->toBe('Articles de blog')
        ->and($french->keys)->toBe($english->keys);

    app()->setLocale('en');

    expect(finProtectorEntry(PostResource::class, 'admin'))->toBe($english);
});

it('records a class that throws when asked where it sits or what it is called, and still lists it', function (): void {
    Filament::getPanel('staff')->pages([BrokenTexts::class]);

    $entry = finProtectorEntry(BrokenTexts::class, 'staff');

    expect($entry->group)->toBeNull()
        ->and($entry->label)->toBe('Broken Texts')
        ->and($entry->description)->toBe('validation')
        ->and($entry->keys)->toBe(['view' => 'fixtures.keys.broken-texts.view'])
        ->and(finProtectorRegistryFindings(BrokenTexts::class))->toBe([
            [FindingType::ClassFailed, ['method' => 'label', 'message' => 'label failed'], 'staff'],
            [FindingType::ClassFailed, ['method' => 'group', 'message' => 'group failed'], 'staff'],
        ])
        ->and(finProtectorEntry(OrderResource::class, 'staff'))->not->toBeNull();
});
