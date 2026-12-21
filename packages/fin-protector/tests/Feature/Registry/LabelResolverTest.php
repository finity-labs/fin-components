<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Contracts\ResolvesLabels;
use FinityLabs\FinProtector\Data\CustomPermission;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Registry\LabelResolver;
use FinityLabs\FinProtector\Registry\PanelContext;
use FinityLabs\FinProtector\Tests\Fixtures\Clusters\Settings\Pages\GeneralSettings;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\MissingModel;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\AnnualSummary;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\UnusualResource;
use FinityLabs\FinProtector\Tests\Fixtures\Pages\Reports\SalesReport;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Shop\OrderItems\OrderItemResource;
use FinityLabs\FinProtector\Tests\Fixtures\Widgets\RevenueChart;

/**
 * One question to the package's own label resolver about one class on one
 * panel, asked the way the registry asks: with that panel current.
 *
 * @param  Closure(LabelResolver, Entity): mixed  $question
 */
function finProtectorLabelFrom(string $class, string $panel, Closure $question): mixed
{
    $entity = finProtectorEntity(finProtectorDiscover(), $class, $panel);

    return app(PanelContext::class)->within(Filament::getPanel($panel), fn (): mixed => $question(app(LabelResolver::class), $entity));
}

/**
 * The entry's own label.
 */
function finProtectorLabelOf(string $class, string $panel): string
{
    return finProtectorLabelFrom($class, $panel, fn (LabelResolver $labels, Entity $entity): string => $labels->label($entity));
}

/**
 * The label of each ability the entry offers.
 *
 * @return array<string, string>
 */
function finProtectorAbilityLabelsOf(string $class, string $panel): array
{
    return finProtectorLabelFrom($class, $panel, function (LabelResolver $labels, Entity $entity): array {
        $named = [];

        foreach ($entity->abilities as $ability) {
            $named[$ability] = $labels->abilityLabel($entity, $ability);
        }

        return $named;
    });
}

it('labels a resource by its plural model label, a page by its navigation label and a widget by its class', function (): void {
    Filament::getPanel('staff')->resources([OrderItemResource::class, UnusualResource::class, MissingModel::class])->pages([SalesReport::class]);

    expect(finProtectorLabelOf(OrderItemResource::class, 'staff'))->toBe('Order Items')
        ->and(finProtectorLabelOf(PostResource::class, 'admin'))->toBe('Posts')
        ->and(finProtectorLabelOf(SalesReport::class, 'staff'))->toBe('Sales Report')
        ->and(finProtectorLabelOf(GeneralSettings::class, 'admin'))->toBe('General Settings')
        ->and(finProtectorLabelOf(RevenueChart::class, 'admin'))->toBe('Revenue chart')
        ->and(finProtectorLabelOf(PostStats::class, 'admin'))->toBe('Post statistics')
        ->and(finProtectorLabelOf(UnusualResource::class, 'staff'))->toBe('Things')
        ->and(finProtectorLabelOf(MissingModel::class, 'staff'))->toBe('Missing model');
});

it('labels a page by the text its navigation label returns', function (): void {
    Filament::getPanel('staff')->pages([AnnualSummary::class]);

    expect(finProtectorLabelOf(AnnualSummary::class, 'staff'))->toBe('Year in review');
});

it('takes every one of the twelve ability labels from Filament', function (string $ability, string $line): void {
    $translated = __($line);

    expect($translated)->toBeString()
        ->and($translated)->not->toBe($line)
        ->and($translated)->not->toBe('');

    config()->set('fin-protector.overrides', [OrderResource::class => ['add' => [$ability]]]);

    expect(finProtectorAbilityLabelsOf(OrderResource::class, 'staff')[$ability])->toBe($translated);
})->with(array_map(fn (string $ability): array => [$ability, LabelResolver::ABILITIES[$ability][0]], array_keys(LabelResolver::ABILITIES)));

it('knows exactly the twelve abilities Filament checks', function (): void {
    expect(array_keys(LabelResolver::ABILITIES))->toBe(['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny', 'restore', 'restoreAny', 'forceDelete', 'forceDeleteAny', 'replicate', 'reorder']);
});

it('falls back to its own English word where Filament has no line', function (): void {
    app('translator')->setLoaded([]);
    app()->setLocale('xx');
    app('translator')->setFallback('xx');

    $labels = finProtectorAbilityLabelsOf(PostResource::class, 'admin');

    expect(__('filament-actions::edit.single.label'))->toBe('filament-actions::edit.single.label')
        ->and($labels['viewAny'])->toBe('List')
        ->and($labels['update'])->toBe('Edit')
        ->and($labels['forceDeleteAny'])->toBe('Force delete selected')
        ->and($labels['publish'])->toBe('Publish post');
});

it('has an English word of its own for each of the twelve', function (): void {
    app('translator')->setLoaded([]);
    app()->setLocale('xx');
    app('translator')->setFallback('xx');
    config()->set('fin-protector.overrides', [OrderResource::class => ['add' => array_keys(LabelResolver::ABILITIES)]]);

    expect(finProtectorAbilityLabelsOf(OrderResource::class, 'staff'))->toBe([
        'viewAny' => 'List',
        'view' => 'View',
        'create' => 'Create',
        'update' => 'Edit',
        'delete' => 'Delete',
        'deleteAny' => 'Delete selected',
        'restore' => 'Restore',
        'restoreAny' => 'Restore selected',
        'forceDelete' => 'Force delete',
        'forceDeleteAny' => 'Force delete selected',
        'replicate' => 'Replicate',
        'reorder' => 'Reorder records',
    ]);
});

it('lets each later source of an ability label win', function (): void {
    config()->set('fin-protector.overrides', [OrderResource::class => ['add' => ['archive', 'approve']]]);

    $labels = finProtectorAbilityLabelsOf(OrderResource::class, 'staff');

    expect($labels['archive'])->toBe('Archive')
        ->and($labels['approve'])->toBe('Approve')
        ->and($labels['viewAny'])->toBe('List')
        ->and(app(LabelResolver::class)->problems())->toBe([]);

    config()->set('fin-protector.ability_labels', ['viewAny' => 'Browse', 'approve' => 'Sign off', 'update' => 'validation', 'delete' => 7]);

    $labels = finProtectorAbilityLabelsOf(OrderResource::class, 'staff');

    expect($labels['viewAny'])->toBe('Browse')
        ->and($labels['approve'])->toBe('Sign off')
        ->and($labels['update'])->toBe('validation')
        ->and($labels['delete'])->toBe('Delete')
        ->and($labels['archive'])->toBe('Archive')
        ->and(app(LabelResolver::class)->problems())->toBe([['ability_labels', 'ability => label']]);

    config()->set('fin-protector.overrides', [OrderResource::class => ['add' => ['archive', 'approve' => 'Approve the order', 'viewAny' => 'See all']]]);

    $labels = finProtectorAbilityLabelsOf(OrderResource::class, 'staff');

    expect($labels['approve'])->toBe('Approve the order')
        ->and($labels['viewAny'])->toBe('See all');
});

it('finds the configured label of an ability whose name has a dot', function (): void {
    config()->set('fin-protector.overrides', [OrderResource::class => ['add' => ['reports.export']]]);
    config()->set('fin-protector.ability_labels', ['reports.export' => 'Export the reports']);

    expect(finProtectorAbilityLabelsOf(OrderResource::class, 'staff')['reports.export'])->toBe('Export the reports')
        ->and(app(LabelResolver::class)->problems())->toBe([]);
});

it('reports a key of the map made only of digits, and does not use its label', function (): void {
    config()->set('fin-protector.ability_labels', ['2024' => 'Year', 'viewAny' => 'Browse']);

    // PHP keeps such a key as a number, so the entry is no ability => label. The ability of that name gets its name as words.
    $labels = finProtectorLabelFrom(OrderResource::class, 'staff', fn (LabelResolver $labels, Entity $entity): array => [
        $labels->abilityLabel($entity, '2024'),
        $labels->abilityLabel($entity, 'viewAny'),
    ]);

    expect($labels)->toBe(['2024', 'Browse'])
        ->and(app(LabelResolver::class)->problems())->toBe([['ability_labels', 'ability => label']]);
});

it('translates a configured ability label that is a translation key', function (): void {
    app('translator')->addLines(['permissions.browse' => 'Browse all'], 'en');
    config()->set('fin-protector.ability_labels', ['viewAny' => 'permissions.browse']);

    expect(finProtectorAbilityLabelsOf(OrderResource::class, 'staff')['viewAny'])->toBe('Browse all');
});

it('reads the map of ability labels as empty when the host file does not have one, and says so when it is no array', function (): void {
    config()->set('fin-protector.ability_labels', null);

    expect(finProtectorAbilityLabelsOf(OrderResource::class, 'staff')['viewAny'])->toBe('List')
        ->and(app(LabelResolver::class)->problems())->toBe([['ability_labels', 'array']]);
});

it('labels a custom permission by its label, or by its key as words', function (): void {
    $labels = app(LabelResolver::class);

    expect($labels->customLabel(new CustomPermission(key: 'impersonate-users')))->toBe('Impersonate users')
        ->and($labels->customLabel(new CustomPermission(key: 'reports.export.all')))->toBe('Reports export all')
        ->and($labels->customLabel(new CustomPermission(key: 'acme.purge', label: 'Purge the media library')))->toBe('Purge the media library');
});

it('translates a declared label and description, and keeps each as written when the translator does not hand back a string', function (): void {
    app('translator')->addLines(['permissions.blog' => 'Blog posts'], 'en');
    config()->set('fin-protector.overrides', [
        PostResource::class => ['label' => 'permissions.blog', 'description' => 'permissions.blog'],
        OrderResource::class => ['label' => 'auth', 'description' => 'pagination'],
    ]);

    expect(finProtectorLabelOf(PostResource::class, 'admin'))->toBe('Blog posts')
        ->and(finProtectorLabelFrom(PostResource::class, 'admin', fn (LabelResolver $labels, Entity $entity): ?string => $labels->description($entity)))->toBe('Blog posts')
        ->and(finProtectorLabelOf(OrderResource::class, 'staff'))->toBe('auth')
        ->and(finProtectorLabelFrom(OrderResource::class, 'staff', fn (LabelResolver $labels, Entity $entity): ?string => $labels->description($entity)))->toBe('pagination')
        ->and(finProtectorLabelFrom(RevenueChart::class, 'admin', fn (LabelResolver $labels, Entity $entity): ?string => $labels->description($entity)))->toBeNull();
});

it('is a final class behind the contract a host\'s class implements', function (): void {
    expect(app(LabelResolver::class))->toBeInstanceOf(ResolvesLabels::class)
        ->and((new ReflectionClass(LabelResolver::class))->isFinal())->toBeTrue();
});
