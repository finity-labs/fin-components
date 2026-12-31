<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Panel;
use Filament\PanelRegistry;
use FinityLabs\FinProtector\Checks\FindingTexts;
use FinityLabs\FinProtector\Data\Finding;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Registry\KeyBuilder;
use FinityLabs\FinProtector\Registry\PanelAccess;

/**
 * What one of the test panels asks for, read as the user model's trait
 * reads it. admin carries the plugin, staff does not.
 *
 * @return array{key: string|null, name: string|null, source: string, refusal: string|null, open: bool}
 */
function finProtectorPanelAsks(string $id): array
{
    $access = app(PanelAccess::class);
    $panel = Filament::getPanel($id);
    $read = $access->of($panel);

    return ['key' => $access->key($panel), 'name' => $read['name'], 'source' => $read['source'], 'refusal' => $read['refusal'], 'open' => $access->isOpen($panel)];
}

/**
 * A panel of the given id, registered for this test alone.
 */
function finProtectorExtraPanel(string $id): Panel
{
    $panel = Panel::make()->id($id)->path('extra-'.md5($id));

    app(PanelRegistry::class)->register($panel);

    return $panel;
}

beforeEach(function (): void {
    config()->set('fin-protector.panels', []);
});

it('builds a panel\'s access key from the key settings, with the panel as the name and access as the ability', function (array $keys, string $admin, string $staff): void {
    config()->set('fin-protector.keys', $keys);

    expect(finProtectorPanelAsks('admin'))->toBe(['key' => $admin, 'name' => $admin, 'source' => 'built', 'refusal' => null, 'open' => false])
        ->and(finProtectorPanelAsks('staff'))->toBe(['key' => $staff, 'name' => $staff, 'source' => 'built', 'refusal' => null, 'open' => false])
        ->and(app(KeyBuilder::class)->panel('admin'))->toBe($admin);
})->with([
    'as the settings ship' => [['format' => '{folders}.{model}.{ability}', 'case' => 'kebab', 'ability_case' => null], 'admin-panel.access', 'staff-panel.access'],
    'the ability first, in pascal case' => [['format' => '{ability}:{model}', 'case' => 'pascal', 'ability_case' => 'pascal'], 'Access:AdminPanel', 'Access:StaffPanel'],
    'pascal names and the ability as written' => [['format' => '{ability}:{model}', 'case' => 'pascal', 'ability_case' => null], 'access:AdminPanel', 'access:StaffPanel'],
    'snake case' => [['format' => '{model}_{ability}', 'case' => 'snake', 'ability_case' => null], 'admin_panel_access', 'staff_panel_access'],
    'camel case' => [['format' => '{folders}.{model}.{ability}', 'case' => 'camel', 'ability_case' => null], 'adminPanel.access', 'staffPanel.access'],
    'a template that cannot be read, so the default one' => [['format' => '{model}', 'case' => 'kebab', 'ability_case' => null], 'admin-panel.access', 'staff-panel.access'],
]);

it('builds the key of a panel whose id is not one plain word', function (string $id, string $key): void {
    expect(app(PanelAccess::class)->key(finProtectorExtraPanel($id)))->toBe($key);
})->with([
    'a dash' => ['back-desk', 'back-desk-panel.access'],
    'a dot' => ['my.panel', 'my.panel-panel.access'],
    'capitals' => ['MyPanel', 'my-panel-panel.access'],
    'an underscore' => ['my_panel', 'my-panel-panel.access'],
    'a digit' => ['9', '9-panel.access'],
]);

it('asks for a pinned key exactly as written, whatever the key settings are', function (string $pinned): void {
    config()->set('fin-protector.keys', ['format' => '{ability}:{model}', 'case' => 'pascal', 'ability_case' => 'pascal']);
    config()->set('fin-protector.panels', ['admin' => ['access' => $pinned], 'staff' => ['access' => $pinned.'-staff']]);

    expect(finProtectorPanelAsks('admin'))->toBe(['key' => $pinned, 'name' => $pinned, 'source' => 'config', 'refusal' => null, 'open' => false])
        ->and(finProtectorPanelAsks('staff')['key'])->toBe($pinned.'-staff')
        ->and(finProtectorRegistryFindings('admin'))->toBe([]);
})->with([
    'a plain name' => ['open-admin'],
    'capitals and a blank' => ['Access Admin Panel'],
    'a key in another package\'s form' => ['View:AdminPanel'],
    'letters with marks' => ['öffne_admin'],
]);

it('lets the plugin\'s accessPermission() win over the config\'s entry', function (string|false|null $option, mixed $entry, ?string $key, string $source, bool $open): void {
    FinProtectorPlugin::on(Filament::getPanel('admin'))?->accessPermission($option);
    config()->set('fin-protector.panels', $entry === 'no entry' ? [] : ['admin' => ['access' => $entry]]);

    $asks = finProtectorPanelAsks('admin');

    expect([$asks['key'], $asks['source'], $asks['open']])->toBe([$key, $source, $open]);
})->with([
    'a key over a key' => ['by-option', 'by-config', 'by-option', 'option', false],
    'a key over false' => ['by-option', false, 'by-option', 'option', false],
    'a key over no entry' => ['by-option', 'no entry', 'by-option', 'option', false],
    'false over a key' => [false, 'by-config', null, 'option', true],
    'false over no entry' => [false, 'no entry', null, 'option', true],
    'null leaves it to the config\'s key' => [null, 'by-config', 'by-config', 'config', false],
    'null leaves it to the config\'s false' => [null, false, null, 'config', true],
    'null and no entry: the built key' => [null, 'no entry', 'admin-panel.access', 'built', false],
    'null and an entry of null: the built key' => [null, null, 'admin-panel.access', 'built', false],
]);

it('opens a panel to everyone only where its setting is false', function (): void {
    config()->set('fin-protector.panels', ['admin' => ['access' => false]]);

    expect(finProtectorPanelAsks('admin'))->toBe(['key' => null, 'name' => null, 'source' => 'config', 'refusal' => null, 'open' => true])
        ->and(finProtectorPanelAsks('staff')['open'])->toBeFalse()
        ->and(finProtectorRegistryFindings('admin'))->toBe([]);
});

it('never opens a panel by a setting it cannot read: the panel asks for its built key, and the setting is reported', function (mixed $panels, array $findings): void {
    config()->set('fin-protector.panels', $panels);

    expect(finProtectorPanelAsks('admin'))->toBe(['key' => 'admin-panel.access', 'name' => 'admin-panel.access', 'source' => 'built', 'refusal' => null, 'open' => false])
        ->and([...finProtectorRegistryFindings('admin'), ...finProtectorRegistryFindings('panels')])->toBe($findings);
})->with([
    'a number' => [['admin' => ['access' => 5]], [[FindingType::InvalidValue, ['layer' => 'config', 'field' => 'panels.admin.access', 'expected' => 'a permission name, or false', 'given' => 'int'], 'admin']]],
    'true' => [['admin' => ['access' => true]], [[FindingType::InvalidValue, ['layer' => 'config', 'field' => 'panels.admin.access', 'expected' => 'a permission name, or false', 'given' => 'bool'], 'admin']]],
    'a list' => [['admin' => ['access' => ['open-admin']]], [[FindingType::InvalidValue, ['layer' => 'config', 'field' => 'panels.admin.access', 'expected' => 'a permission name, or false', 'given' => 'array'], 'admin']]],
    'the key in the entry\'s place' => [['admin' => 'open-admin'], [[FindingType::InvalidValue, ['layer' => 'config', 'field' => 'panels.admin', 'expected' => 'array', 'given' => 'string'], 'admin']]],
    'false in the entry\'s place' => [['admin' => false], [[FindingType::InvalidValue, ['layer' => 'config', 'field' => 'panels.admin', 'expected' => 'array', 'given' => 'bool'], 'admin']]],
    'the block is no list' => ['admin', [[FindingType::InvalidValue, ['layer' => 'config', 'field' => 'panels', 'expected' => 'array', 'given' => 'string'], null]]],
    'the block is false' => [false, [[FindingType::InvalidValue, ['layer' => 'config', 'field' => 'panels', 'expected' => 'array', 'given' => 'bool'], null]]],
    'a misspelt field' => [['admin' => ['acess' => false]], [[FindingType::UnknownArgument, ['layer' => 'config', 'argument' => 'acess'], 'admin']]],
    'the block is null, as in a config published before' => [null, []],
]);

it('closes a panel whose pinned key cannot be a permission name: it asks for a name no role can be given', function (string $pinned, string $refusal, string $by): void {
    if ($by === 'option') {
        FinProtectorPlugin::on(Filament::getPanel('admin'))?->accessPermission($pinned);
    } else {
        config()->set('fin-protector.panels', ['admin' => ['access' => $pinned]]);
    }

    expect(finProtectorPanelAsks('admin'))->toBe(['key' => null, 'name' => 'Filament\Panel::admin::access', 'source' => $by, 'refusal' => $refusal, 'open' => false])
        ->and(PanelAccess::closed('admin'))->toBe('Filament\Panel::admin::access')
        ->and(finProtectorRegistryFindings('admin'))->toBe([
            [FindingType::InvalidValue, ['layer' => $by, 'field' => $by === 'option' ? 'accessPermission()' : 'panels.admin.access', 'expected' => 'a permission name, or false', 'given' => '"'.$pinned.'"'], 'admin'],
        ]);
})->with([
    'an empty text in the config' => ['', 'empty', 'config'],
    'digits in the config' => ['123', 'digits', 'config'],
    'an empty text on the plugin' => ['', 'empty', 'option'],
    'digits on the plugin' => ['7', 'digits', 'option'],
]);

it('asks for a pinned key the editor refuses as written, and leaves the telling to the key\'s own finding', function (string $pinned, string $refusal): void {
    config()->set('fin-protector.panels', ['admin' => ['access' => $pinned]]);

    expect(finProtectorPanelAsks('admin'))->toBe(['key' => $pinned, 'name' => $pinned, 'source' => 'config', 'refusal' => $refusal, 'open' => false])
        ->and(finProtectorRegistryFindings('admin'))->toBe([]);
})->with([
    'a pipe' => ['a|b', 'character'],
    'a star' => ['*', 'character'],
]);

it('reports an entry for a panel that is not there, and reads the entries beside it', function (): void {
    config()->set('fin-protector.panels', ['amdin' => ['access' => false], 'admin' => ['access' => 'open-admin']]);

    expect(finProtectorRegistryFindings('amdin'))->toBe([[FindingType::UnmatchedConfigEntry, ['key' => 'panels'], null]])
        ->and(finProtectorPanelAsks('admin')['key'])->toBe('open-admin')
        ->and(finProtectorRegistryFindings('admin'))->toBe([]);
});

it('reads the settings again when the config changes, and not before', function (): void {
    config()->set('fin-protector.panels', ['admin' => ['access' => 'first']]);

    $access = app(PanelAccess::class);
    $panel = Filament::getPanel('admin');
    $first = $access->of($panel);

    expect($access->key($panel))->toBe('first');

    config()->set('fin-protector.panels', ['admin' => ['access' => 'second']]);

    expect($access->key($panel))->toBe('second');

    config()->set('fin-protector.keys.case', 'snake');
    config()->set('fin-protector.panels', []);

    expect($access->key($panel))->toBe('admin_panel.access')
        ->and($first['key'])->toBe('first')
        ->and(app(PanelAccess::class))->toBe($access);
});

it('says in words where each wrong setting is and how to correct it', function (Finding $finding, string $text, string $wayOut): void {
    expect(app(FindingTexts::class)->ofFinding($finding))->toBe(['text' => $text, 'wayOut' => $wayOut]);
})->with([
    'the config\'s key' => [
        fn (): Finding => new Finding(FindingType::InvalidValue, 'admin', ['layer' => 'config', 'field' => 'panels.admin.access', 'expected' => PanelAccess::EXPECTED, 'given' => 'int'], 'admin'),
        'panels.admin.access in config/fin-protector.php: expected a permission name, or false, got int',
        'correct config/fin-protector.php',
    ],
    'the plugin\'s option' => [
        fn (): Finding => new Finding(FindingType::InvalidValue, 'admin', ['layer' => 'option', 'field' => 'accessPermission()', 'expected' => PanelAccess::EXPECTED, 'given' => '""'], 'admin'),
        'accessPermission() on the plugin in the panel provider: expected a permission name, or false, got ""',
        'correct the call on the plugin',
    ],
    'an entry for no panel' => [
        fn (): Finding => new Finding(FindingType::UnmatchedConfigEntry, 'amdin', ['key' => 'panels']),
        'the entry under panels in config/fin-protector.php matches nothing',
        'remove the entry, or correct the name',
    ],
    'a misspelt field' => [
        fn (): Finding => new Finding(FindingType::UnknownArgument, 'admin', ['layer' => 'config', 'argument' => 'acess'], 'admin'),
        'its entry in config/fin-protector.php has a field the package does not know, acess',
        'remove the field from config/fin-protector.php',
    ],
]);
