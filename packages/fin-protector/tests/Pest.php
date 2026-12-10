<?php

use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

/**
 * One discovery run over the test panels, with whatever the test put in the
 * config and on the panels before calling.
 */
function finProtectorDiscover(): DiscoveryResult
{
    return app(PanelDiscovery::class)->discover();
}

/**
 * The entry of one class on one panel, or null when discovery did not list
 * it there.
 */
function finProtectorEntity(DiscoveryResult $result, string $class, string $panel): ?Entity
{
    foreach ($result->entities as $entity) {
        if ($entity->class === $class && $entity->panel === $panel) {
            return $entity;
        }
    }

    return null;
}

/**
 * The findings about one subject as [type, details, panel] rows, in the
 * order they were recorded.
 *
 * @return list<array{0: FindingType, 1: array<string, mixed>, 2: string|null}>
 */
function finProtectorFindings(DiscoveryResult $result, string $subject): array
{
    $rows = [];

    foreach ($result->findings as $finding) {
        if ($finding->subject === $subject) {
            $rows[] = [$finding->type, $finding->details, $finding->panel];
        }
    }

    return $rows;
}
