<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Attributes\Permissions;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Data\Finding;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Registry\DeclarationReader;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\BadAddEntries;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\DigitWidgets;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\MissingWidget;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\OddWidgets;
use FinityLabs\FinProtector\Tests\Fixtures\Declarations\ThrowingSort;
use FinityLabs\FinProtector\Tests\Fixtures\Plugins\ArrayTypedPlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Plugins\CallbackPlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;
use FinityLabs\FinProtector\Tests\Fixtures\Widgets\RevenueChart;

/**
 * Runs $callback while asking for $class makes the autoloader throw, the way
 * a file that does not parse does. Every other name loads as before, and the
 * loader is taken out again whatever the callback does.
 *
 * @template TReturn
 *
 * @param  Closure(): TReturn  $callback
 *
 * @return TReturn
 */
function finProtectorWhileLoadingThrows(string $class, string $message, Closure $callback): mixed
{
    $loader = function (string $name) use ($class, $message): void {
        if ($name === $class) {
            throw new ParseError($message);
        }
    };

    spl_autoload_register($loader, true, true);

    try {
        return $callback();
    } finally {
        spl_autoload_unregister($loader);
    }
}

it('records a panel whose widget list cannot be read, and reads everything else', function (int|string|array $widget, string $message): void {
    Filament::getPanel('staff')->widgets([RevenueChart::class, $widget]);
    Filament::getPanel('staff')->plugins([new CallbackPlugin('after-widgets', fn (): array => ['staff.key' => []])]);

    $result = finProtectorDiscover();

    expect(finProtectorFindings($result, 'staff'))->toBe([
        [FindingType::ClassFailed, ['method' => 'getWidgets', 'message' => $message], 'staff'],
    ])
        ->and(finProtectorEntity($result, RevenueChart::class, 'staff'))->toBeNull()
        ->and(finProtectorEntity($result, OrderResource::class, 'staff'))->not->toBeNull()
        ->and(finProtectorEntity($result, PostStats::class, 'staff'))->not->toBeNull()
        ->and($result->customPermissions)->toHaveKey('staff.key')
        ->and(finProtectorEntity($result, RevenueChart::class, 'admin'))->not->toBeNull();
})->with([
    'a widget class that does not load' => ['Nowhere\\Widgets\\Ghost', 'Class "Nowhere\\Widgets\\Ghost" not found'],
    'a widget whose getSort() throws' => [ThrowingSort::class, 'sort failed'],
    'a number where a widget class belongs' => [123, 'Class "123" not found'],
]);

it('puts the panel back after a widget list that cannot be read', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setCurrentResourceConfigurationKey('archive');
    Filament::getPanel('staff')->widgets([ThrowingSort::class]);

    finProtectorDiscover();

    expect(Filament::getCurrentPanel()->getId())->toBe('admin')
        ->and(Filament::getCurrentResourceConfigurationKey())->toBe('archive');
});

it('records a class that does not load instead of throwing', function (): void {
    [$declaration, $findings] = (new DeclarationReader)->fromClass('Nowhere\\Ghost');

    expect($declaration->declared)->toBeFalse()
        ->and($findings)->toHaveCount(1)
        ->and($findings[0]->type)->toBe(FindingType::ClassFailed)
        ->and($findings[0]->subject)->toBe('Nowhere\\Ghost');
});

it('records a class that does not load with no method, and a message that names it', function (): void {
    [, $findings] = (new DeclarationReader)->fromClass('Nowhere\\Ghost');

    expect($findings)->toHaveCount(1)
        ->and($findings[0]->details)->toBe(['method' => null, 'message' => 'Class "Nowhere\\Ghost" not found'])
        ->and($findings[0]->panel)->toBeNull();
});

it('records a class that throws while it loads instead of throwing', function (): void {
    [$declaration, $findings] = finProtectorWhileLoadingThrows(
        'Nowhere\\Broken',
        'syntax error, unexpected end of file',
        fn (): array => (new DeclarationReader)->fromClass('Nowhere\\Broken'),
    );

    expect($declaration->declared)->toBeFalse()
        ->and($findings)->toHaveCount(1)
        ->and($findings[0]->type)->toBe(FindingType::ClassFailed)
        ->and($findings[0]->subject)->toBe('Nowhere\\Broken')
        ->and($findings[0]->details)->toBe(['method' => null, 'message' => 'syntax error, unexpected end of file'])
        ->and($findings[0]->panel)->toBeNull();
});

it('refuses a plugin key made only of digits, and says so', function (): void {
    Filament::getPanel('staff')->plugins([new CallbackPlugin('digits', fn (): array => ['2024' => ['label' => 'Year'], '007' => [], '-5' => [], 'real.key' => []])]);

    $result = finProtectorDiscover();

    expect(array_keys($result->customPermissions))->toBe(['acme.purge', 'acme.export', 'real.key'])
        ->and(finProtectorFindings($result, 'digits'))->toBe([
            [FindingType::PluginFailed, ['reason' => 'key is made only of digits', 'entry' => '2024'], 'staff'],
            [FindingType::PluginFailed, ['reason' => 'key is made only of digits', 'entry' => '007'], 'staff'],
            [FindingType::PluginFailed, ['reason' => 'key is made only of digits', 'entry' => '-5'], 'staff'],
        ]);
});

it('gives no permission for a plugin\'s list that was never keyed, and names the plugin', function (): void {
    Filament::getPanel('staff')->plugins([new CallbackPlugin('unkeyed', fn (): array => [['label' => 'Export'], ['label' => 'Import']])]);

    $result = finProtectorDiscover();

    expect(array_keys($result->customPermissions))->toBe(['acme.purge', 'acme.export'])
        ->and(finProtectorFindings($result, 'unkeyed'))->toBe([
            [FindingType::PluginFailed, ['reason' => 'key is made only of digits', 'entry' => '0'], 'staff'],
            [FindingType::PluginFailed, ['reason' => 'key is made only of digits', 'entry' => '1'], 'staff'],
        ]);
});

it('refuses a config key made only of digits, and a list that was never keyed', function (): void {
    config()->set('fin-protector.custom', ['2024' => ['label' => 'Year'], ['label' => 'Export'], 'real.key' => []]);

    $result = finProtectorDiscover();
    $expected = [[FindingType::InvalidValue, ['layer' => 'config', 'field' => 'custom', 'expected' => 'a key that is not made only of digits'], null]];

    // PHP numbers the entry with no key after the last number it saw.
    expect(array_keys($result->customPermissions))->toBe(['acme.purge', 'acme.export', 'real.key'])
        ->and(finProtectorFindings($result, '2024'))->toBe($expected)
        ->and(finProtectorFindings($result, '2025'))->toBe($expected)
        ->and($result->findings)->toHaveCount(4);
});

it('keeps objects out of a finding about a plugin entry', function (): void {
    Filament::getPanel('staff')->plugins([new CallbackPlugin('objects', fn (): array => [new stdClass, fn () => 1, 'named' => new stdClass])]);

    $findings = finProtectorFindings(finProtectorDiscover(), 'objects');

    expect($findings)->toHaveCount(3);

    array_walk_recursive($findings, function (mixed $value): void {
        expect(is_object($value) && ! $value instanceof FindingType)->toBeFalse();
    });

    expect(json_encode(array_column($findings, 1)))->toBe('[{"reason":"entry is not key => fields","entry":"stdClass"},{"reason":"entry is not key => fields","entry":"Closure"},{"reason":"entry is not key => fields","entry":"named"}]');
});

it('records a wrong return under an array return type as a wrong return', function (): void {
    Filament::getPanel('staff')->plugins([new ArrayTypedPlugin('typed', fn () => 'acme.purge')]);

    expect(finProtectorFindings(finProtectorDiscover(), 'typed'))->toBe([
        [FindingType::PluginFailed, ['reason' => 'did not return an array'], 'staff'],
    ]);
});

it('still records a TypeError from inside the method as a throw', function (): void {
    Filament::getPanel('staff')->plugins([new ArrayTypedPlugin('inner', fn () => strlen([]))]);

    $findings = finProtectorFindings(finProtectorDiscover(), 'inner');

    expect($findings[0][1]['reason'])->toBe('threw');
});

it('reads each plugin of a panel with that panel current, whatever the plugin before it did', function (): void {
    Filament::getPanel('staff')->plugins([
        new CallbackPlugin('moves', function (): array {
            Filament::setCurrentPanel(Filament::getPanel('admin'));
            Filament::setCurrentResourceConfigurationKey('archive');

            return [];
        }),
        new CallbackPlugin('after', fn (): array => [Filament::getCurrentPanel()->getId().'.'.var_export(Filament::getCurrentResourceConfigurationKey(), true) => []]),
    ]);

    expect(array_keys(finProtectorDiscover()->customPermissions))->toContain('staff.NULL');
});

it('reads a good plugin after a failing one on the same panel', function (): void {
    Filament::getPanel('staff')->plugins([
        new CallbackPlugin('fails', fn () => throw new RuntimeException('down')),
        new CallbackPlugin('works', fn (): array => ['works.key' => []]),
    ]);

    $result = finProtectorDiscover();

    expect($result->customPermissions)->toHaveKey('works.key')
        ->and(finProtectorFindings($result, 'fails'))->toHaveCount(1);
});

it('records a bad entry inside add and keeps the good ones', function (): void {
    Filament::getPanel('staff')->resources([BadAddEntries::class]);

    $result = finProtectorDiscover();
    $entity = finProtectorEntity($result, BadAddEntries::class, 'staff');

    expect($entity->abilities)->toBe(['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny', 'publish', 'archive'])
        ->and($entity->abilityLabels)->toBe(['archive' => 'Archive'])
        ->and(finProtectorFindings($result, BadAddEntries::class))->toBe([
            [FindingType::InvalidValue, ['layer' => 'class', 'field' => 'add', 'expected' => 'ability or ability => label'], 'staff'],
            [FindingType::InvalidValue, ['layer' => 'class', 'field' => 'add', 'expected' => 'ability or ability => label'], 'staff'],
        ]);
});

it('lists the attribute\'s arguments in the order the reader maps positions to', function (): void {
    $parameters = array_map(
        fn (ReflectionParameter $parameter): string => $parameter->getName(),
        (new ReflectionMethod(Permissions::class, '__construct'))->getParameters(),
    );

    expect((new ReflectionClassConstant(DeclarationReader::class, 'FIELDS'))->getValue())->toBe($parameters);
});

it('records a class name that does not load, wherever a panel lists it', function (): void {
    Filament::getPanel('staff')->resources(['Nowhere\\Resources\\Ghost']);
    Filament::getPanel('staff')->pages(['Nowhere\\Pages\\Ghost']);
    config()->set('fin-protector.overrides', ['Nowhere\\Resources\\Ghost' => ['label' => 'Ghosts']]);

    $result = finProtectorDiscover();

    expect(finProtectorFindings($result, 'Nowhere\\Resources\\Ghost'))->toBe([
        [FindingType::ClassFailed, ['method' => null, 'message' => 'Class "Nowhere\\Resources\\Ghost" not found'], 'staff'],
    ])
        ->and(finProtectorFindings($result, 'Nowhere\\Pages\\Ghost'))->toBe([
            [FindingType::ClassFailed, ['method' => null, 'message' => 'Class "Nowhere\\Pages\\Ghost" not found'], 'staff'],
        ])
        ->and(finProtectorEntity($result, 'Nowhere\\Resources\\Ghost', 'staff'))->toBeNull()
        ->and(finProtectorEntity($result, OrderResource::class, 'staff'))->not->toBeNull();
});

it('records a class name that throws while it loads, where a panel lists it', function (): void {
    Filament::getPanel('staff')->resources(['Nowhere\\Resources\\Broken']);

    $result = finProtectorWhileLoadingThrows(
        'Nowhere\\Resources\\Broken',
        'syntax error, unexpected end of file',
        fn (): DiscoveryResult => finProtectorDiscover(),
    );

    expect(finProtectorFindings($result, 'Nowhere\\Resources\\Broken'))->toBe([
        [FindingType::ClassFailed, ['method' => null, 'message' => 'syntax error, unexpected end of file'], 'staff'],
    ])
        ->and(finProtectorEntity($result, 'Nowhere\\Resources\\Broken', 'staff'))->toBeNull()
        ->and(finProtectorEntity($result, OrderResource::class, 'staff'))->not->toBeNull();
});

it('records a widget that does not load on a resource\'s own list, and still lists the resource', function (): void {
    Filament::getPanel('staff')->resources([MissingWidget::class]);

    $result = finProtectorDiscover();

    expect(finProtectorFindings($result, 'Nowhere\\Widgets\\Ghost'))->toBe([
        [FindingType::ClassFailed, ['method' => null, 'message' => 'Class "Nowhere\\Widgets\\Ghost" not found'], 'staff'],
    ])
        ->and(finProtectorEntity($result, 'Nowhere\\Widgets\\Ghost', 'staff'))->toBeNull()
        ->and(finProtectorEntity($result, MissingWidget::class, 'staff'))->not->toBeNull()
        ->and(finProtectorFindings($result, MissingWidget::class))->toBe([]);
});

it('records a name on a panel\'s list that is made only of digits like any class that does not load, and reads everything else', function (string $list, int|string $entry): void {
    Filament::getPanel('staff')->{$list}([$entry]);

    $result = finProtectorDiscover();

    expect(finProtectorFindings($result, '123'))->toBe([
        [FindingType::ClassFailed, ['method' => null, 'message' => 'Class "123" not found'], 'staff'],
    ])
        ->and(finProtectorEntity($result, OrderResource::class, 'staff'))->not->toBeNull()
        ->and(finProtectorEntity($result, PostStats::class, 'staff'))->not->toBeNull()
        ->and(finProtectorEntity($result, RevenueChart::class, 'admin'))->not->toBeNull()
        ->and(FinProtector::keys())->toContain('order.viewAny', 'post.viewAny')
        ->and(array_map(fn (Finding $finding): FindingType => $finding->type, FinProtector::findings()))->not->toContain(FindingType::ResolverFailed);
})->with([
    'a resource, as a number' => ['resources', 123],
    'a resource, as text' => ['resources', '123'],
    'a page, as a number' => ['pages', 123],
    'a page, as text' => ['pages', '123'],
]);

it('records what a resource\'s own widget list holds that is no class name, and reads the rest of the list', function (): void {
    Filament::getPanel('staff')->resources([OddWidgets::class]);

    $result = finProtectorDiscover();

    expect(finProtectorFindings($result, OddWidgets::class))->toBe([
        [FindingType::ClassFailed, ['method' => 'getWidgets', 'message' => 'A widget is listed as int, not by its class name'], 'staff'],
        [FindingType::ClassFailed, ['method' => 'getWidgets', 'message' => 'A widget is listed as null, not by its class name'], 'staff'],
        [FindingType::ClassFailed, ['method' => 'getWidgets', 'message' => 'A widget is listed as array, not by its class name'], 'staff'],
        [FindingType::ClassFailed, ['method' => 'getWidgets', 'message' => 'A widget is listed as stdClass, not by its class name'], 'staff'],
    ])
        ->and(finProtectorEntity($result, OddWidgets::class, 'staff'))->not->toBeNull()
        ->and(finProtectorEntity($result, PostStats::class, 'staff')->resources)->toContain(OddWidgets::class)
        ->and(finProtectorEntity($result, OrderResource::class, 'staff'))->not->toBeNull();
});

it('records a name made only of digits on a resource\'s own widget list like any class that does not load, and reads the rest', function (): void {
    Filament::getPanel('staff')->resources([DigitWidgets::class]);

    $result = finProtectorDiscover();

    expect(finProtectorFindings($result, '123'))->toBe([
        [FindingType::ClassFailed, ['method' => null, 'message' => 'Class "123" not found'], 'staff'],
    ])
        ->and(finProtectorEntity($result, DigitWidgets::class, 'staff'))->not->toBeNull()
        ->and(finProtectorEntity($result, PostStats::class, 'staff')->resources)->toContain(DigitWidgets::class)
        ->and(finProtectorEntity($result, OrderResource::class, 'staff'))->not->toBeNull()
        ->and(array_map(fn (Finding $finding): FindingType => $finding->type, FinProtector::findings()))->not->toContain(FindingType::ResolverFailed);
});

it('records a default ability named only with digits once, and builds no key for it', function (string $name): void {
    config()->set('fin-protector.default_abilities', ['viewAny', $name, 'view']);

    $result = finProtectorDiscover();

    expect(finProtectorFindings($result, 'default_abilities'))->toBe([
        [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'default_abilities', 'expected' => 'list of abilities'], null],
    ])
        ->and(finProtectorEntity($result, OrderResource::class, 'staff')->abilities)->toBe(['viewAny', 'view'])
        ->and(finProtectorEntry(OrderResource::class, 'staff')->keys)->toBe(['viewAny' => 'order.viewAny', 'view' => 'order.view']);
})->with([
    'digits' => ['123'],
    'a name PHP keeps as a negative number' => ['-5'],
]);

it('records an exclude entry made only of digits once, and still leaves out the class named next to it', function (string $name): void {
    config()->set('fin-protector.exclude', [$name, OrderResource::class]);

    $result = finProtectorDiscover();

    expect(finProtectorFindings($result, 'exclude'))->toBe([
        [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'exclude', 'expected' => 'list of class names and keys'], null],
    ])
        // It is no name at all, so it is not kept and reported a second time as an entry that matched nothing.
        ->and(finProtectorFindings($result, $name))->toBe([])
        ->and(finProtectorEntity($result, OrderResource::class, 'staff'))->toBeNull();
})->with([
    'digits' => ['123'],
    'a name PHP keeps as a negative number' => ['-5'],
]);
