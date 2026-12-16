<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Data\Finding;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;

/**
 * The classes discovery listed, as "class@panel".
 *
 * @param  list<Entity>  $entities
 *
 * @return list<string>
 */
function finProtectorPanelClasses(array $entities, ?string $panel = null): array
{
    $listed = [];

    foreach ($entities as $entity) {
        if ($panel === null || $entity->panel === $panel) {
            $listed[] = $entity->class.'@'.$entity->panel;
        }
    }

    return $listed;
}

it('reads nothing of a panel whose id the config lists, and every other panel as before', function (): void {
    $before = finProtectorDiscover();

    config()->set('fin-protector.exclude_panels', ['staff']);

    $after = finProtectorDiscover();

    expect(finProtectorPanelClasses($before->entities, 'staff'))->not->toBe([])
        ->and(finProtectorPanelClasses($after->entities, 'staff'))->toBe([])
        ->and(finProtectorPanelClasses($after->entities))->toBe(finProtectorPanelClasses($before->entities, 'admin'))
        ->and(array_values(array_filter($after->findings, fn (Finding $finding): bool => $finding->panel === 'staff')))->toBe([])
        ->and(count(array_filter($before->findings, fn (Finding $finding): bool => $finding->panel === 'staff')))->toBeGreaterThan(0);
});

it('lists no permission that only the skipped panel had', function (): void {
    $before = array_keys(FinProtector::permissions());

    config()->set('fin-protector.exclude_panels', ['staff']);
    FinProtector::forget();

    $after = array_keys(FinProtector::permissions());

    expect(array_values(array_diff($after, $before)))->toBe([])
        ->and(array_values(array_diff($before, $after)))->not->toBe([])
        ->and(finProtectorEntry(PostResource::class, 'admin'))->not->toBeNull()
        ->and(finProtectorEntry(PostResource::class, 'staff'))->toBeNull();
});

it('records an id that is no panel and still skips the ones that are', function (): void {
    config()->set('fin-protector.exclude_panels', ['nowhere', 'staff']);

    $result = finProtectorDiscover();

    expect(finProtectorFindings($result, 'nowhere'))->toBe([[FindingType::UnmatchedConfigEntry, ['key' => 'exclude_panels'], null]])
        ->and(finProtectorFindings($result, 'staff'))->toBe([])
        ->and(finProtectorPanelClasses($result->entities, 'staff'))->toBe([]);
});

it('records a value that is no list of ids, skips nothing for it and never throws', function (mixed $value, array $findings, bool $skipsStaff): void {
    config()->set('fin-protector.exclude_panels', $value);

    $result = finProtectorDiscover();

    expect(finProtectorFindings($result, 'exclude_panels'))->toBe($findings)
        ->and(finProtectorPanelClasses($result->entities, 'staff') === [])->toBe($skipsStaff);
})->with([
    'a string' => ['staff', [[FindingType::InvalidValue, ['layer' => 'config', 'field' => 'exclude_panels', 'expected' => 'array'], null]], false],
    'null' => [null, [[FindingType::InvalidValue, ['layer' => 'config', 'field' => 'exclude_panels', 'expected' => 'array'], null]], false],
    'a list with a number in it' => [['staff', 7], [[FindingType::InvalidValue, ['layer' => 'config', 'field' => 'exclude_panels', 'expected' => 'list of panel ids'], null]], true],
]);
