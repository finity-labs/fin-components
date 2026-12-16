<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Enums\EntityType;

it('gives a model the union of what its resources ended up with, in first-seen order', function (): void {
    $result = new DiscoveryResult(
        entities: [
            new Entity(type: EntityType::Resource, class: 'App\\PostResource', panel: 'admin', abilities: ['viewAny', 'view', 'publish'], model: 'App\\Post'),
            new Entity(type: EntityType::Resource, class: 'App\\PostResource', panel: 'staff', abilities: ['viewAny', 'view', 'publish'], model: 'App\\Post'),
            new Entity(type: EntityType::Resource, class: 'App\\PostReviewResource', panel: 'staff', abilities: ['viewAny', 'view', 'approve'], model: 'App\\Post'),
            new Entity(type: EntityType::Resource, class: 'App\\OrderResource', panel: 'staff', abilities: ['viewAny', 'refund'], model: 'App\\Order'),
            new Entity(type: EntityType::Resource, class: 'App\\GhostResource', panel: 'staff', abilities: ['viewAny', 'haunt']),
            new Entity(type: EntityType::Page, class: 'App\\Settings', panel: 'admin', abilities: ['view', 'save']),
        ],
        customPermissions: [],
        findings: [],
    );

    expect($result->abilitiesOfModel('App\\Post'))->toBe(['viewAny', 'view', 'publish', 'approve'])
        ->and($result->abilitiesOfModel('App\\Order'))->toBe(['viewAny', 'refund'])
        ->and($result->abilitiesOfModel('App\\Nobody'))->toBe([]);
});

it('leaves each resource with only the abilities it offers itself', function (): void {
    $posts = new Entity(type: EntityType::Resource, class: 'App\\PostResource', panel: 'admin', abilities: ['viewAny', 'publish'], model: 'App\\Post');
    $reviews = new Entity(type: EntityType::Resource, class: 'App\\PostReviewResource', panel: 'admin', abilities: ['viewAny', 'approve'], model: 'App\\Post');

    $result = new DiscoveryResult(entities: [$posts, $reviews], customPermissions: [], findings: []);

    expect($result->abilitiesOfModel('App\\Post'))->toBe(['viewAny', 'publish', 'approve'])
        ->and($result->entities[0]->abilities)->toBe(['viewAny', 'publish'])
        ->and($result->entities[1]->abilities)->toBe(['viewAny', 'approve']);
});

it('leaves what is no text out of a model\'s abilities, a whole number included, and throws nothing', function (): void {
    $result = new DiscoveryResult(
        entities: [
            new Entity(type: EntityType::Resource, class: 'App\\PostResource', panel: 'admin', abilities: ['viewAny', ['nested'], 1.5, 7, true, null, new stdClass, 'view'], model: 'App\\Post'),
            new Entity(type: EntityType::Resource, class: 'App\\PostReviewResource', panel: 'admin', abilities: ['viewAny', ['nested'], 'approve'], model: 'App\\Post'),
        ],
        customPermissions: [],
        findings: [],
    );

    expect($result->abilitiesOfModel('App\\Post'))->toBe(['viewAny', 'view', 'approve']);
});
