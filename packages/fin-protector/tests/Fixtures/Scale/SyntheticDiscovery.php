<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Scale;

use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Data\CustomPermission;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Order;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Thing;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;

/**
 * A made-up registry of about $permissions permissions, shaped like an app:
 * resources of ten abilities in groups of six, a description on every
 * third, the models of three kinds in turn (so a test that registers the
 * two fixture policies gets rows with no policy, with a custom one and
 * with one that names every key), every tenth row also on the staff panel
 * with two of its abilities, every fifteenth there whole, two rows under
 * one label, a page, a widget and three custom permissions.
 */
final class SyntheticDiscovery implements DiscoversPermissions
{
    public static int $permissions = 500;

    private const ABILITIES = ['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny', 'restore', 'restoreAny', 'forceDelete', 'forceDeleteAny'];

    private const WORDS = ['Invoice', 'Customer', 'Shipment', 'Article', 'Ticket', 'Supplier', 'Contract', 'Payment', 'Warehouse', 'Product', 'Campaign', 'Employee'];

    private const AREAS = ['Billing', 'Sales', 'Logistics', 'Content', 'Support', 'Purchasing', 'Legal', 'Finance', 'Stock', 'Catalog', 'Marketing', 'People'];

    public function discover(): DiscoveryResult
    {
        $rows = intdiv(self::$permissions, 10);
        $groups = max(1, (int) round($rows / 6));
        $entities = [];

        for ($index = 0; $index < $rows; $index++) {
            $area = self::AREAS[($index % $groups) % 12].(intdiv($index % $groups, 12) ?: '');
            $word = self::WORDS[$index % 12].($index >= 12 ? intdiv($index, 12) : '');
            $class = $this->classFor($area, $word);
            $base = strtolower($area).'.'.strtolower($word);
            $keys = array_combine(self::ABILITIES, array_map(fn (string $ability): string => $base.'.'.$ability, self::ABILITIES));
            // Two rows of the first group stand under one label.
            $label = $index % $groups === 0 && $index >= $groups && $index < 3 * $groups ? 'Records' : $word.'s';
            $shared = ['type' => EntityType::Resource, 'class' => $class, 'group' => $area, 'label' => $label, 'model' => [Post::class, Order::class, Thing::class][$index % 3]];

            $entities[] = new Entity(...$shared, panel: 'admin', abilities: self::ABILITIES, keys: $keys, description: $index % 3 === 0 ? 'Every '.strtolower($word).' of the '.strtolower($area).' area, with its drafts and its history' : null);

            if ($index % 15 === 7) {
                $entities[] = new Entity(...$shared, panel: 'staff', abilities: self::ABILITIES, keys: $keys);
            } elseif ($index % 10 === 3) {
                $entities[] = new Entity(...$shared, panel: 'staff', abilities: ['viewAny', 'view'], keys: array_slice($keys, 0, 2, true));
            }
        }

        $entities[] = new Entity(type: EntityType::Page, class: ThingResource::class, panel: 'admin', abilities: ['view'], group: 'Billing', label: 'Sales report', keys: ['view' => 'reports.sales-report.view']);
        $entities[] = new Entity(type: EntityType::Widget, class: ThingResource::class, panel: 'admin', abilities: ['view'], label: 'Revenue chart', keys: ['view' => 'revenue-chart.view']);

        return new DiscoveryResult($entities, [
            'impersonate' => new CustomPermission(key: 'impersonate', label: 'Impersonate users', group: 'Administration', description: 'Sign in as another user from the user list'),
            'export.everything' => new CustomPermission(key: 'export.everything', label: 'Export everything', group: 'Administration'),
            'loose' => new CustomPermission(key: 'loose', label: 'No group at all'),
        ], []);
    }

    /**
     * A class under a name an app would give it, so a class name in what
     * the page gets has the length it has in an app.
     *
     * @return class-string
     */
    private function classFor(string $area, string $word): string
    {
        $namespace = 'App\\Filament\\Resources\\'.$area.'\\'.$word.'s';
        $class = $namespace.'\\'.$word.'Resource';

        if (! class_exists($class, false)) {
            eval('namespace '.$namespace.'; class '.$word.'Resource extends \\'.ThingResource::class.' {}');
        }

        return $class;
    }
}
