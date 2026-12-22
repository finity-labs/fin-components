<?php

declare(strict_types=1);

use Acme\Audit\Widgets\EntryCount;
use Filament\Facades\Filament;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Pages\AuditLog;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Resources\Media\MediaResource;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\ByAttribute;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\OddAndConfiguredWidgets;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\ThrowingPages;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Pages\PostAnalytics;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;
use FinityLabs\FinProtector\Tests\Fixtures\Staff\Resources\PostReviews\PostReviewResource;
use FinityLabs\FinProtector\Tests\Fixtures\Widgets\Reports;

/**
 * ByAttribute on the staff panel is the worked example the layer rule was
 * chosen on: convention gives six, the class says except delete and add
 * publish, and the host's entry under overrides acts on what that left.
 *
 * @param  array<string, mixed>|null  $override
 */
function finProtectorWorkedExample(?array $override = null): Entity
{
    Filament::getPanel('staff')->resources([ByAttribute::class]);

    if ($override !== null) {
        config()->set('fin-protector.overrides', [ByAttribute::class => $override]);
    }

    return finProtectorEntity(finProtectorDiscover(), ByAttribute::class, 'staff');
}

it('takes the base from default_abilities', function (): void {
    config()->set('fin-protector.default_abilities', ['viewAny', 'view']);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, OrderResource::class, 'staff')->abilities)->toBe(['viewAny', 'view'])
        ->and(finProtectorEntity($result, MediaResource::class, 'admin')->abilities)->toBe(['viewAny', 'view'])
        ->and(finProtectorEntity($result, PostResource::class, 'admin')->abilities)->toBe(['viewAny', 'view', 'restore', 'restoreAny', 'forceDelete', 'forceDeleteAny', 'publish']);
});

it('applies the class to what convention gives', function (): void {
    $entity = finProtectorWorkedExample();

    expect($entity->abilities)->toBe(['viewAny', 'view', 'create', 'update', 'deleteAny', 'publish'])
        ->and($entity->declaredOnClass)->toBeTrue()
        ->and($entity->namedInConfig)->toBeFalse();
});

it('applies the overrides entry to what the class ended up with, and never brings back what the class removed', function (): void {
    $entity = finProtectorWorkedExample(['except' => ['deleteAny']]);

    expect($entity->abilities)->toBe(['viewAny', 'view', 'create', 'update', 'publish'])
        ->and($entity->abilities)->not->toContain('delete')
        ->and($entity->abilityLabels)->toBe(['publish' => 'Publish post'])
        ->and($entity->declaredOnClass)->toBeTrue()
        ->and($entity->namedInConfig)->toBeTrue()
        ->and(finProtectorFindings(finProtectorDiscover(), ByAttribute::class))->toBe([]);
});

it('lets the host drop an ability the class added, and its label with it', function (): void {
    $entity = finProtectorWorkedExample(['except' => ['publish']]);

    expect($entity->abilities)->toBe(['viewAny', 'view', 'create', 'update', 'deleteAny'])
        ->and($entity->abilityLabels)->toBe([]);
});

it('lets the host narrow everything with only, and add after it', function (): void {
    $entity = finProtectorWorkedExample(['only' => ['viewAny', 'view'], 'add' => ['export' => 'Export posts']]);

    expect($entity->abilities)->toBe(['viewAny', 'view', 'export'])
        ->and($entity->abilityLabels)->toBe(['export' => 'Export posts']);
});

it('lets the overrides entry replace a text field and keeps the others from the class', function (): void {
    $entity = finProtectorWorkedExample(['group' => 'Content', 'label' => 'Articles and news']);

    expect($entity->group)->toBe('Content')
        ->and($entity->label)->toBe('Articles and news')
        ->and($entity->description)->toBe('Articles')
        ->and($entity->key)->toBe('post');
});

it('changes a vendor resource from the config', function (): void {
    config()->set('fin-protector.overrides', [
        MediaResource::class => ['group' => 'Content', 'label' => 'Media library', 'except' => ['deleteAny'], 'add' => ['purge' => 'Purge']],
    ]);

    $result = finProtectorDiscover();
    $media = finProtectorEntity($result, MediaResource::class, 'admin');

    expect($media->abilities)->toBe(['viewAny', 'view', 'create', 'update', 'delete', 'purge'])
        ->and($media->abilityLabels)->toBe(['purge' => 'Purge'])
        ->and($media->group)->toBe('Content')
        ->and($media->label)->toBe('Media library')
        ->and($media->declaredOnClass)->toBeFalse()
        ->and($media->namedInConfig)->toBeTrue()
        ->and(finProtectorFindings($result, MediaResource::class))->toBe([]);
});

it('records a mistake in an overrides entry and reads the rest of it', function (): void {
    config()->set('fin-protector.overrides', [
        MediaResource::class => ['colour' => 'red', 'group' => ['Content'], 'except' => ['deleteAny', 'publsh'], 'label' => 'Media'],
    ]);

    $result = finProtectorDiscover();
    $media = finProtectorEntity($result, MediaResource::class, 'admin');

    expect($media->abilities)->toBe(['viewAny', 'view', 'create', 'update', 'delete'])
        ->and($media->label)->toBe('Media')
        ->and($media->group)->toBeNull()
        ->and(finProtectorFindings($result, MediaResource::class))->toBe([
            [FindingType::UnknownArgument, ['layer' => 'config', 'argument' => 'colour'], 'admin'],
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'group', 'expected' => 'string'], 'admin'],
            [FindingType::UnknownAbility, ['layer' => 'config', 'field' => 'except', 'ability' => 'publsh'], 'admin'],
        ]);
});

it('leaves an excluded class out of the registry and out of its model\'s abilities', function (): void {
    expect(finProtectorDiscover()->abilitiesOfModel(Post::class))->toContain('approve');

    config()->set('fin-protector.exclude', [PostReviewResource::class]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, PostReviewResource::class, 'staff'))->toBeNull()
        ->and($result->abilitiesOfModel(Post::class))->not->toContain('approve')
        ->and($result->abilitiesOfModel(Post::class))->toContain('publish')
        ->and(finProtectorFindings($result, PostReviewResource::class))->toBe([]);
});

it('leaves an excluded class out with no finding, also when an excluded resource throws while it is asked which pages and widgets it shows', function (): void {
    Filament::getPanel('staff')->resources([ThrowingPages::class]);
    config()->set('fin-protector.exclude', [PostResource::class, ThrowingPages::class]);
    config()->set('fin-protector.overrides', [PostResource::class => ['label' => 'Articles']]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, PostResource::class, 'admin'))->toBeNull()
        ->and(finProtectorEntity($result, PostResource::class, 'staff'))->toBeNull()
        ->and(finProtectorEntity($result, PostStats::class, 'admin'))->toBeNull()
        ->and(finProtectorFindings($result, PostAnalytics::class))->toBe([])
        ->and(finProtectorFindings($result, ThrowingPages::class))->toBe([])
        ->and($result->findings)->toBe([]);
});

it('matches an exclude entry exactly as written', function (): void {
    config()->set('fin-protector.exclude', ['\\'.PostReviewResource::class]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, PostReviewResource::class, 'staff'))->not->toBeNull()
        ->and(finProtectorFindings($result, '\\'.PostReviewResource::class))->toBe([
            [FindingType::UnmatchedConfigEntry, ['key' => 'exclude'], null],
        ]);
});

it('records an overrides or exclude entry that matches nothing on any panel', function (): void {
    config()->set('fin-protector.overrides', [
        'Vendor\\Gone\\Resource' => ['group' => 'Content'],
        MediaResource::class => ['group' => 'Content'],
    ]);
    config()->set('fin-protector.exclude', ['Vendor\\Gone\\Page', PostReviewResource::class]);

    $result = finProtectorDiscover();

    expect(finProtectorFindings($result, 'Vendor\\Gone\\Resource'))->toBe([[FindingType::UnmatchedConfigEntry, ['key' => 'overrides'], null]])
        ->and(finProtectorFindings($result, 'Vendor\\Gone\\Page'))->toBe([[FindingType::UnmatchedConfigEntry, ['key' => 'exclude'], null]])
        ->and(finProtectorFindings($result, MediaResource::class))->toBe([])
        ->and(finProtectorFindings($result, PostReviewResource::class))->toBe([]);
});

it('counts an exclude entry for a widget or a page as matched when the only resource that shows it is left out', function (): void {
    config()->set('fin-protector.exclude', [PostResource::class, PostStats::class, PostAnalytics::class]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, PostResource::class, 'admin'))->toBeNull()
        ->and(finProtectorEntity($result, PostStats::class, 'admin'))->toBeNull()
        ->and(finProtectorFindings($result, PostResource::class))->toBe([])
        ->and(finProtectorFindings($result, PostStats::class))->toBe([])
        ->and(finProtectorFindings($result, PostAnalytics::class))->toBe([]);
});

it('records an overrides entry for a widget or a page when the only resource that shows it is left out, since the entry then lists nothing', function (): void {
    config()->set('fin-protector.exclude', [PostResource::class]);
    config()->set('fin-protector.overrides', [PostStats::class => ['label' => 'Statistics'], PostAnalytics::class => ['label' => 'Analytics']]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, PostStats::class, 'admin'))->toBeNull()
        ->and(finProtectorEntity($result, PostStats::class, 'staff'))->toBeNull()
        ->and(finProtectorFindings($result, PostStats::class))->toBe([[FindingType::UnmatchedConfigEntry, ['key' => 'overrides'], null]])
        ->and(finProtectorFindings($result, PostAnalytics::class))->toBe([[FindingType::UnmatchedConfigEntry, ['key' => 'overrides'], null]])
        ->and(finProtectorFindings($result, PostResource::class))->toBe([]);

    // Left out by name as well, the entry is for a class the host left out, like an entry for the resource itself.
    config()->set('fin-protector.exclude', [PostResource::class, PostStats::class, PostAnalytics::class]);

    expect(finProtectorDiscover()->findings)->toBe([]);
});

it('reads which widgets an excluded resource shows through a configuration, and past what is no class name', function (): void {
    Filament::getPanel('staff')->resources([OddAndConfiguredWidgets::class]);
    config()->set('fin-protector.exclude', [OddAndConfiguredWidgets::class, Reports::class, EntryCount::class]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, OddAndConfiguredWidgets::class, 'staff'))->toBeNull()
        ->and(finProtectorFindings($result, Reports::class))->toBe([])
        ->and(finProtectorFindings($result, EntryCount::class))->toBe([])
        ->and(finProtectorFindings($result, OddAndConfiguredWidgets::class))->toBe([]);
});

it('records an entry in default_abilities that is not a string, once for the run, and keeps the rest', function (): void {
    config()->set('fin-protector.default_abilities', ['viewAny', 7, 'view']);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, OrderResource::class, 'staff')->abilities)->toBe(['viewAny', 'view'])
        ->and(finProtectorEntity($result, MediaResource::class, 'admin')->abilities)->toBe(['viewAny', 'view'])
        ->and(finProtectorFindings($result, 'default_abilities'))->toBe([
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'default_abilities', 'expected' => 'list of abilities'], null],
        ]);
});

it('records an entry made only of blanks in default_abilities, exclude and exclude_panels like an empty one, and builds no key that ends in a blank', function (string $blank): void {
    config()->set('fin-protector.default_abilities', ['viewAny', $blank, 'view']);
    config()->set('fin-protector.exclude', [$blank]);
    config()->set('fin-protector.exclude_panels', [$blank]);

    $result = finProtectorDiscover();
    $invalid = fn (string $key, string $expected): array => [[FindingType::InvalidValue, ['layer' => 'config', 'field' => $key, 'expected' => $expected], null]];

    expect(finProtectorEntity($result, OrderResource::class, 'staff')->abilities)->toBe(['viewAny', 'view'])
        ->and(finProtectorFindings($result, 'default_abilities'))->toBe($invalid('default_abilities', 'list of abilities'))
        ->and(finProtectorFindings($result, 'exclude'))->toBe($invalid('exclude', 'list of class names and keys'))
        ->and(finProtectorFindings($result, 'exclude_panels'))->toBe($invalid('exclude_panels', 'list of panel ids'))
        ->and(array_filter(FinProtector::keys(), fn (string $key): bool => $key !== trim($key)))->toBe([]);
})->with(['empty' => [''], 'one space' => [' '], 'a tab and a line end' => ["\t\n"]]);

it('builds no key from an ability made only of blanks that the config adds to a class, and says so as for an empty one', function (string $blank): void {
    config()->set('fin-protector.overrides', [OrderResource::class => ['add' => [$blank, 'ship']]]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, OrderResource::class, 'staff')->abilities)->toContain('ship')->not->toContain($blank)
        ->and(finProtectorFindings($result, OrderResource::class))->toBe([
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'add', 'expected' => 'ability or ability => label'], 'staff'],
        ])
        ->and(array_filter(FinProtector::keys(), fn (string $key): bool => $key !== trim($key)))->toBe([]);
})->with(['empty' => [''], 'one space' => [' '], 'a tab and a line end' => ["\t\n"]]);

it('records an entry in exclude that is not a string, and keeps the rest', function (): void {
    config()->set('fin-protector.exclude', [PostReviewResource::class, 42, [OrderResource::class]]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, PostReviewResource::class, 'staff'))->toBeNull()
        ->and(finProtectorEntity($result, OrderResource::class, 'staff'))->not->toBeNull()
        ->and(finProtectorFindings($result, 'exclude'))->toBe([
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'exclude', 'expected' => 'list of class names and keys'], null],
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'exclude', 'expected' => 'list of class names and keys'], null],
        ]);
});

it('records a config key that does not hold an array, and reads it as if it were left out', function (string $key, mixed $value, array $orderAbilities): void {
    config()->set('fin-protector.'.$key, $value);

    $result = finProtectorDiscover();

    expect(finProtectorFindings($result, $key))->toBe([
        [FindingType::InvalidValue, ['layer' => 'config', 'field' => $key, 'expected' => 'array'], null],
    ])
        ->and(finProtectorEntity($result, OrderResource::class, 'staff')->abilities)->toBe($orderAbilities);
})->with([
    'exclude as one class name' => ['exclude', OrderResource::class, ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny']],
    'exclude as null' => ['exclude', null, ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny']],
    'overrides as a string' => ['overrides', 'none', ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny']],
    'default_abilities as one ability' => ['default_abilities', 'viewAny', ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny']],
    'default_abilities as null' => ['default_abilities', null, ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny']],
]);

it('records an overrides entry written without its class as the key, under the class it names', function (): void {
    config()->set('fin-protector.overrides', [
        AuditLog::class,
        MediaResource::class => ['label' => 'Media library'],
    ]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, AuditLog::class, 'admin'))->toBeNull()
        ->and(finProtectorEntity($result, MediaResource::class, 'admin')->label)->toBe('Media library')
        ->and(finProtectorFindings($result, AuditLog::class))->toBe([
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'overrides', 'expected' => 'class => fields'], null],
        ])
        ->and(finProtectorFindings($result, '0'))->toBe([]);
});
