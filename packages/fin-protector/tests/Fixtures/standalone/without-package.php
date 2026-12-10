<?php

declare(strict_types=1);

// Runs in its own PHP process, started by a test. It loads and uses classes
// that carry the declaration while this package's own classes cannot be
// loaded, the way they could not in an app that never installed it.
//
// With --instantiate as the second argument it also builds the attribute
// object, which does need the attribute's class. That run has to fail: it
// shows that the autoloader below refuses what it should.

use FinityLabs\FinProtector\Tests\Fixtures\Acme\AcmePlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Clusters\Settings\Pages\GeneralSettings;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Pages\PostAnalytics;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Staff\Resources\PostReviews\PostReviewResource;
use FinityLabs\FinProtector\Tests\Fixtures\Widgets\RevenueChart;

// Standard output carries the JSON and nothing else, whatever the ini file says.
ini_set('display_errors', 'stderr');

require $argv[1];

$prefix = 'FinityLabs\\FinProtector\\';

spl_autoload_register(static function (string $class) use ($prefix): void {
    if (str_starts_with($class, $prefix) && ! str_starts_with($class, $prefix.'Tests\\')) {
        throw new LogicException("The package class [{$class}] was asked for.");
    }
}, true, true);

$attribute = (new ReflectionClass(PostResource::class))->getAttributes()[0];

if (($argv[2] ?? null) === '--instantiate') {
    $attribute->newInstance();
}

echo json_encode([
    'model' => PostResource::getModel(),
    'pages' => array_map(static fn ($registration): string => $registration->getPage(), PostResource::getPages()),
    'methods' => PostReviewResource::getPermissionAdd(),
    'loaded' => [class_exists(GeneralSettings::class), class_exists(RevenueChart::class), class_exists(PostAnalytics::class)],
    'plugin' => array_keys((new AcmePlugin)->getCustomPermissions()),
    'attribute' => $attribute->getName(),
    'arguments' => $attribute->getArguments(),
    'packageClassesLoaded' => array_values(array_filter(get_declared_classes(), static fn (string $class): bool => str_starts_with($class, $prefix) && ! str_starts_with($class, $prefix.'Tests\\'))),
], JSON_THROW_ON_ERROR);
