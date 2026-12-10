<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Data\Declaration;
use FinityLabs\FinProtector\Data\Finding;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Registry\AbilityResolver;

/**
 * What convention gives a resource whose model has no soft deletes.
 *
 * @return list<string>
 */
function finProtectorSixAbilities(): array
{
    return ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'];
}

/**
 * @param  list<Finding>  $findings
 *
 * @return list<array{0: FindingType, 1: string, 2: array<string, mixed>}>
 */
function finProtectorFindingRows(array $findings): array
{
    return array_map(fn (Finding $finding): array => [$finding->type, $finding->subject, $finding->details], $findings);
}

it('gives back what convention gives when no layer says anything', function (): void {
    $resolved = (new AbilityResolver)->resolve(EntityType::Resource, 'App\\PostResource', finProtectorSixAbilities(), ['class' => new Declaration]);

    expect($resolved)->toBe(['abilities' => finProtectorSixAbilities(), 'labels' => [], 'keys' => [], 'findings' => []]);
});

it('walks the worked example: convention, then the class, then the config', function (): void {
    $resolver = new AbilityResolver;
    $class = new Declaration(declared: true, add: ['publish' => null], except: ['delete']);

    $afterClass = $resolver->resolve(EntityType::Resource, 'App\\PostResource', finProtectorSixAbilities(), ['class' => $class]);

    expect($afterClass['abilities'])->toBe(['viewAny', 'view', 'create', 'update', 'deleteAny', 'publish']);

    $afterConfig = $resolver->resolve(EntityType::Resource, 'App\\PostResource', finProtectorSixAbilities(), [
        'class' => $class,
        'config' => new Declaration(declared: true, except: ['deleteAny']),
    ]);

    expect($afterConfig['abilities'])->toBe(['viewAny', 'view', 'create', 'update', 'publish'])
        ->and($afterConfig['abilities'])->not->toContain('delete')
        ->and($afterConfig['findings'])->toBe([]);
});

it('applies only, then except, then add inside one layer', function (): void {
    $layer = new Declaration(
        declared: true,
        add: ['update' => 'Edit', 'export' => null],
        only: ['viewAny', 'view', 'update'],
        except: ['update'],
    );

    $resolved = (new AbilityResolver)->resolve(EntityType::Resource, 'App\\PostResource', finProtectorSixAbilities(), ['class' => $layer]);

    expect($resolved['abilities'])->toBe(['viewAny', 'view', 'update', 'export'])
        ->and($resolved['labels'])->toBe(['update' => 'Edit'])
        ->and($resolved['findings'])->toBe([]);
});

it('lets the config drop an ability the class added, and its label with it', function (): void {
    $resolved = (new AbilityResolver)->resolve(EntityType::Resource, 'App\\PostResource', finProtectorSixAbilities(), [
        'class' => new Declaration(declared: true, add: ['publish' => 'Publish'], except: ['delete']),
        'config' => new Declaration(declared: true, except: ['publish']),
    ]);

    expect($resolved['abilities'])->toBe(['viewAny', 'view', 'create', 'update', 'deleteAny'])
        ->and($resolved['labels'])->toBe([]);
});

it('lets the config narrow everything with only', function (): void {
    $resolved = (new AbilityResolver)->resolve(EntityType::Resource, 'App\\PostResource', finProtectorSixAbilities(), [
        'class' => new Declaration(declared: true, add: ['publish' => null], except: ['delete']),
        'config' => new Declaration(declared: true, only: ['viewAny', 'view']),
    ]);

    expect($resolved['abilities'])->toBe(['viewAny', 'view']);
});

it('lets a later layer relabel an ability an earlier one added', function (): void {
    $resolved = (new AbilityResolver)->resolve(EntityType::Resource, 'App\\PostResource', finProtectorSixAbilities(), [
        'class' => new Declaration(declared: true, add: ['publish' => 'Publish post']),
        'config' => new Declaration(declared: true, add: ['publish' => 'Go live']),
    ]);

    expect($resolved['abilities'])->toBe([...finProtectorSixAbilities(), 'publish'])
        ->and($resolved['labels'])->toBe(['publish' => 'Go live']);
});

it('keeps an ability that is added again in its place, with its label and no finding', function (): void {
    $resolved = (new AbilityResolver)->resolve(EntityType::Resource, 'App\\PostResource', finProtectorSixAbilities(), [
        'class' => new Declaration(declared: true, add: ['view' => 'Open']),
    ]);

    expect($resolved)->toBe(['abilities' => finProtectorSixAbilities(), 'labels' => ['view' => 'Open'], 'keys' => [], 'findings' => []]);
});

it('takes an empty only literally and lets add build the list', function (): void {
    $resolved = (new AbilityResolver)->resolve(EntityType::Resource, 'App\\PostResource', finProtectorSixAbilities(), [
        'class' => new Declaration(declared: true, add: ['export' => null], only: []),
    ]);

    expect($resolved['abilities'])->toBe(['export'])
        ->and($resolved['findings'])->toBe([]);
});

it('records an ability in only or except that the class does not have, and applies the rest', function (): void {
    $resolved = (new AbilityResolver)->resolve(EntityType::Resource, 'App\\PostResource', finProtectorSixAbilities(), [
        'class' => new Declaration(declared: true, only: ['viewAny', 'restore'], except: ['publsh']),
    ]);

    expect($resolved['abilities'])->toBe(['viewAny'])
        ->and(finProtectorFindingRows($resolved['findings']))->toBe([
            [FindingType::UnknownAbility, 'App\\PostResource', ['layer' => 'class', 'field' => 'only', 'ability' => 'restore']],
            [FindingType::UnknownAbility, 'App\\PostResource', ['layer' => 'class', 'field' => 'except', 'ability' => 'publsh']],
        ]);
});

it('says which layer an unknown ability came from', function (): void {
    $resolved = (new AbilityResolver)->resolve(EntityType::Resource, 'App\\PostResource', finProtectorSixAbilities(), [
        'class' => new Declaration(declared: true, except: ['delete']),
        'config' => new Declaration(declared: true, except: ['delete']),
    ]);

    expect(finProtectorFindingRows($resolved['findings']))->toBe([
        [FindingType::UnknownAbility, 'App\\PostResource', ['layer' => 'config', 'field' => 'except', 'ability' => 'delete']],
    ]);
});

it('records only and except on a page or widget and still adds', function (EntityType $type): void {
    $resolved = (new AbilityResolver)->resolve($type, 'App\\Settings', ['view'], [
        'class' => new Declaration(declared: true, add: ['save' => 'Save settings'], only: ['view'], except: ['view']),
    ]);

    expect($resolved['abilities'])->toBe(['view', 'save'])
        ->and($resolved['labels'])->toBe(['save' => 'Save settings'])
        ->and(finProtectorFindingRows($resolved['findings']))->toBe([
            [FindingType::IneffectiveField, 'App\\Settings', ['layer' => 'class', 'field' => 'only']],
            [FindingType::IneffectiveField, 'App\\Settings', ['layer' => 'class', 'field' => 'except']],
        ]);
})->with([
    'a page' => [EntityType::Page],
    'a widget' => [EntityType::Widget],
]);

it('drops a repeat from the base', function (): void {
    $resolved = (new AbilityResolver)->resolve(EntityType::Resource, 'App\\PostResource', ['viewAny', 'view', 'viewAny'], []);

    expect($resolved['abilities'])->toBe(['viewAny', 'view']);
});
