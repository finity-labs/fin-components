<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Pages\AuditLog;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Resources\Media\MediaResource;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\ByAttribute;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\ThrowingPages;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Pages\PostAnalytics;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;
use FinityLabs\FinProtector\Tests\Fixtures\Staff\Resources\PostReviews\PostReviewResource;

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

it('asks nothing of an excluded class', function (): void {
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

it('counts an entry for a widget or a page as matched when the only resource that shows it is left out', function (): void {
    config()->set('fin-protector.exclude', [PostResource::class, PostStats::class, PostAnalytics::class]);

    $result = finProtectorDiscover();

    expect(finProtectorEntity($result, PostResource::class, 'admin'))->toBeNull()
        ->and(finProtectorEntity($result, PostStats::class, 'admin'))->toBeNull()
        ->and(finProtectorFindings($result, PostResource::class))->toBe([])
        ->and(finProtectorFindings($result, PostStats::class))->toBe([])
        ->and(finProtectorFindings($result, PostAnalytics::class))->toBe([]);

    config()->set('fin-protector.exclude', [PostResource::class]);
    config()->set('fin-protector.overrides', [PostStats::class => ['label' => 'Statistics']]);

    expect(finProtectorFindings(finProtectorDiscover(), PostStats::class))->toBe([]);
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

it('records a config key that does not hold an array, and reads it as empty', function (string $key, mixed $value, array $orderAbilities): void {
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
    'default_abilities as one ability' => ['default_abilities', 'viewAny', []],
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
