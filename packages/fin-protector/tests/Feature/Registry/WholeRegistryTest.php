<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Pages\AuditLog;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Resources\Media\MediaResource;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\Widgets\StorageUsage;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Pages\PostAnalytics;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Staff\Resources\PostReviews\PostReviewResource;
use Illuminate\Support\Facades\DB;

/**
 * Every entry as one line, "type panel Class: abilities", sorted, so the
 * whole result reads as a table and the order Filament lists classes in
 * does not matter.
 *
 * @return list<string>
 */
function finProtectorTable(DiscoveryResult $result): array
{
    $rows = [];

    foreach ($result->entities as $entity) {
        $rows[] = $entity->type->value.' '.$entity->panel.' '.class_basename($entity->class).': '.implode(' ', $entity->abilities);
    }

    sort($rows);

    return $rows;
}

it('returns the whole registry for the test panels with the shipped config', function (): void {
    $result = finProtectorDiscover();

    expect(finProtectorTable($result))->toBe([
        'page admin GeneralSettings: view save',
        'page admin Reports: view',
        'resource admin MediaResource: viewAny view create update delete deleteAny',
        'resource admin PostResource: viewAny view create update delete restore restoreAny forceDelete forceDeleteAny publish',
        'resource admin RoleResource: viewAny view create update delete replicate',
        'resource admin ThingResource: viewAny view create update delete deleteAny',
        'resource staff OrderResource: viewAny view create update delete deleteAny',
        'resource staff PostResource: viewAny view create update delete restore restoreAny forceDelete forceDeleteAny publish',
        'resource staff PostReviewResource: viewAny view approve',
        'widget admin PostStats: view',
        'widget admin RevenueChart: view',
        'widget staff PostStats: view',
    ])
        ->and(array_keys($result->customPermissions))->toBe(['acme.purge', 'acme.export'])
        ->and(finProtectorFindings($result, PostAnalytics::class))->toBe([
            [FindingType::MisplacedDeclaration, ['resource' => PostResource::class], 'admin'],
            [FindingType::MisplacedDeclaration, ['resource' => PostResource::class], 'staff'],
        ])
        ->and($result->findings)->toHaveCount(2);
});

it('returns the whole registry with the host\'s config on top', function (): void {
    config()->set('fin-protector.overrides', [
        MediaResource::class => ['group' => 'Content', 'label' => 'Media library', 'except' => ['deleteAny'], 'add' => ['purge' => 'Purge']],
        AuditLog::class => ['label' => 'Audit log', 'add' => ['export' => 'Export the log']],
        StorageUsage::class => ['label' => 'Storage usage'],
    ]);
    config()->set('fin-protector.custom', [
        'acme.purge' => ['group' => 'Administration'],
        'impersonate-users' => ['label' => 'Impersonate users'],
    ]);
    config()->set('fin-protector.exclude', [PostReviewResource::class, 'acme.export']);

    $result = finProtectorDiscover();

    expect(finProtectorTable($result))->toBe([
        'page admin AuditLog: view export',
        'page admin GeneralSettings: view save',
        'page admin Reports: view',
        'resource admin MediaResource: viewAny view create update delete purge',
        'resource admin PostResource: viewAny view create update delete restore restoreAny forceDelete forceDeleteAny publish',
        'resource admin RoleResource: viewAny view create update delete replicate',
        'resource admin ThingResource: viewAny view create update delete deleteAny',
        'resource staff OrderResource: viewAny view create update delete deleteAny',
        'resource staff PostResource: viewAny view create update delete restore restoreAny forceDelete forceDeleteAny publish',
        'widget admin PostStats: view',
        'widget admin RevenueChart: view',
        'widget admin StorageUsage: view',
        'widget staff PostStats: view',
    ])
        ->and(array_keys($result->customPermissions))->toBe(['acme.purge', 'impersonate-users'])
        ->and($result->customPermissions['acme.purge']->group)->toBe('Administration')
        ->and($result->customPermissions['acme.purge']->label)->toBe('Purge the media library')
        ->and($result->abilitiesOfModel(Post::class))->not->toContain('approve')
        ->and($result->findings)->toHaveCount(2);
});

it('runs no query', function (): void {
    DB::enableQueryLog();

    finProtectorDiscover();

    expect(DB::getQueryLog())->toBe([]);
});

it('builds from the config as it is at each call', function (): void {
    $before = finProtectorDiscover();

    config()->set('fin-protector.exclude', [OrderResource::class]);

    $after = finProtectorDiscover();

    expect(finProtectorEntity($before, OrderResource::class, 'staff'))->not->toBeNull()
        ->and(finProtectorEntity($after, OrderResource::class, 'staff'))->toBeNull();
});
