<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Data\CustomPermission;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Acme\AcmePlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Plugins\CallbackPlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Plugins\NeedsArgumentPlugin;
use FinityLabs\FinProtector\Tests\Fixtures\Plugins\ProtectedMethodPlugin;

/**
 * The standing plugin is "acme", on the admin panel only. A test that needs
 * another plugin puts it on the staff panel itself.
 *
 * The custom key is always set whole. A key such as acme.purge holds a dot,
 * and Laravel would split a path built from it.
 */
it('reads the custom permissions a plugin declares, with the panel it is on', function (): void {
    $result = finProtectorDiscover();

    expect($result->customPermissions)->toEqual([
        'acme.purge' => new CustomPermission(
            key: 'acme.purge',
            label: 'Purge the media library',
            group: 'Media',
            description: 'Deletes every file',
            panels: ['admin'],
            plugin: 'acme',
            plugins: ['acme'],
        ),
        'acme.export' => new CustomPermission(key: 'acme.export', label: 'Export media', panels: ['admin'], plugin: 'acme', plugins: ['acme']),
    ])
        ->and(array_keys($result->customPermissions))->toBe(['acme.purge', 'acme.export']);
});

it('offers what the plugin offers with its options as they are set', function (): void {
    Filament::getPanel('admin')->getPlugin('acme')->export(false);

    expect(array_keys(finProtectorDiscover()->customPermissions))->toBe(['acme.purge']);
});

it('stores a key exactly as the plugin writes it', function (): void {
    Filament::getPanel('staff')->plugins([
        new CallbackPlugin('odd-keys', fn (): array => ['Reports:export-all.v2' => ['label' => 'Export every report'], 'plain' => []]),
    ]);

    $custom = finProtectorDiscover()->customPermissions;

    expect($custom['Reports:export-all.v2'])->toEqual(new CustomPermission(key: 'Reports:export-all.v2', label: 'Export every report', panels: ['staff'], plugin: 'odd-keys', plugins: ['odd-keys']))
        ->and($custom['plain'])->toEqual(new CustomPermission(key: 'plain', panels: ['staff'], plugin: 'odd-keys', plugins: ['odd-keys']));
});

it('reads the host\'s own custom permissions from the config, by key as written', function (): void {
    config()->set('fin-protector.custom', [
        'impersonate-users' => ['label' => 'Impersonate users', 'group' => 'Administration', 'description' => 'Sign in as someone else'],
        'reports.export.all' => [],
    ]);

    $custom = finProtectorDiscover()->customPermissions;

    expect(array_keys($custom))->toBe(['acme.purge', 'acme.export', 'impersonate-users', 'reports.export.all'])
        ->and($custom['impersonate-users'])->toEqual(new CustomPermission(
            key: 'impersonate-users',
            label: 'Impersonate users',
            group: 'Administration',
            description: 'Sign in as someone else',
        ))
        ->and($custom['impersonate-users']->panels)->toBe([])
        ->and($custom['impersonate-users']->plugin)->toBeNull()
        ->and($custom['reports.export.all'])->toEqual(new CustomPermission(key: 'reports.export.all'));
});

it('lets the host\'s text replace the plugin\'s, field by field', function (): void {
    config()->set('fin-protector.custom', ['acme.purge' => ['group' => 'Administration']]);

    $purge = finProtectorDiscover()->customPermissions['acme.purge'];

    expect($purge)->toEqual(new CustomPermission(
        key: 'acme.purge',
        label: 'Purge the media library',
        group: 'Administration',
        description: 'Deletes every file',
        panels: ['admin'],
        plugin: 'acme',
        plugins: ['acme'],
    ));
});

it('drops a custom permission whose key is excluded, a plugin\'s and the host\'s alike', function (): void {
    config()->set('fin-protector.custom', ['impersonate-users' => ['label' => 'Impersonate users']]);
    config()->set('fin-protector.exclude', ['acme.export', 'impersonate-users']);

    $result = finProtectorDiscover();

    expect(array_keys($result->customPermissions))->toBe(['acme.purge'])
        ->and(finProtectorFindings($result, 'acme.export'))->toBe([])
        ->and(finProtectorFindings($result, 'impersonate-users'))->toBe([]);
});

it('carries every panel a plugin offers a key on', function (): void {
    Filament::getPanel('staff')->plugins([AcmePlugin::make()->export(false)]);

    $custom = finProtectorDiscover()->customPermissions;

    expect($custom['acme.purge']->panels)->toBe(['admin', 'staff'])
        ->and($custom['acme.purge']->plugin)->toBe('acme')
        ->and($custom['acme.export']->panels)->toBe(['admin']);
});

it('names a plugin once for a key it offers on two panels', function (): void {
    Filament::getPanel('staff')->plugins([AcmePlugin::make()->export(false)]);

    $custom = finProtectorDiscover()->customPermissions;

    expect($custom['acme.purge']->plugins)->toBe(['acme'])
        ->and($custom['acme.purge']->panels)->toBe(['admin', 'staff']);
});

it('keeps the first text given for each field when two plugins offer one key, and adds the panel', function (): void {
    Filament::getPanel('staff')->plugins([
        new CallbackPlugin('second', fn (): array => [
            'acme.purge' => ['label' => 'Second label', 'description' => 'Second description'],
            'acme.export' => ['label' => 'Second label', 'group' => 'Second group'],
        ]),
    ]);

    $custom = finProtectorDiscover()->customPermissions;

    expect($custom['acme.purge'])->toEqual(new CustomPermission(
        key: 'acme.purge',
        label: 'Purge the media library',
        group: 'Media',
        description: 'Deletes every file',
        panels: ['admin', 'staff'],
        plugin: 'acme',
        plugins: ['acme', 'second'],
    ))
        ->and($custom['acme.export'])->toEqual(new CustomPermission(
            key: 'acme.export',
            label: 'Export media',
            group: 'Second group',
            panels: ['admin', 'staff'],
            plugin: 'acme',
            plugins: ['acme', 'second'],
        ));
});

it('reads a plugin with its own panel current', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::getPanel('staff')->plugins([
        new CallbackPlugin('where', fn (): array => [Filament::getCurrentPanel()->getId().'.key' => []]),
    ]);

    expect(array_keys(finProtectorDiscover()->customPermissions))->toContain('staff.key')
        ->and(Filament::getCurrentPanel()->getId())->toBe('admin');
});

it('skips and records a plugin whose method cannot be used, and reads the others', function (object $plugin, array $details): void {
    Filament::getPanel('staff')->plugins([$plugin]);

    $result = finProtectorDiscover();

    expect(finProtectorFindings($result, $plugin->getId()))->toBe([[FindingType::PluginFailed, $details, 'staff']])
        ->and(array_keys($result->customPermissions))->toBe(['acme.purge', 'acme.export']);
})->with([
    'it throws' => [fn () => new CallbackPlugin('throws', fn () => throw new RuntimeException('licence server down')), ['reason' => 'threw', 'message' => 'licence server down']],
    'it returns a string' => [fn () => new CallbackPlugin('returns-a-string', fn (): string => 'acme.purge'), ['reason' => 'did not return an array']],
    'it is protected' => [fn () => new ProtectedMethodPlugin, ['reason' => 'not callable']],
    'it needs an argument' => [fn () => new NeedsArgumentPlugin, ['reason' => 'not callable']],
]);

it('skips and records one bad entry and keeps the good ones next to it', function (): void {
    Filament::getPanel('staff')->plugins([
        new CallbackPlugin('mixed-entries', fn (): array => ['list.one', 'good.key' => ['label' => 'Good'], 'bad.fields' => 'a label']),
    ]);

    $result = finProtectorDiscover();

    expect($result->customPermissions['good.key'])->toEqual(new CustomPermission(key: 'good.key', label: 'Good', panels: ['staff'], plugin: 'mixed-entries', plugins: ['mixed-entries']))
        ->and($result->customPermissions)->not->toHaveKey('list.one')
        ->and($result->customPermissions)->not->toHaveKey('bad.fields')
        ->and(finProtectorFindings($result, 'mixed-entries'))->toBe([
            [FindingType::PluginFailed, ['reason' => 'entry is not key => fields', 'entry' => 'list.one'], 'staff'],
            [FindingType::PluginFailed, ['reason' => 'entry is not key => fields', 'entry' => 'bad.fields'], 'staff'],
        ]);
});

it('records an entry under custom in the config that is not key => fields', function (): void {
    config()->set('fin-protector.custom', ['just-a-key', 'broken' => 'a label', 'fine' => ['label' => 'Fine']]);

    $result = finProtectorDiscover();

    expect($result->customPermissions['fine'])->toEqual(new CustomPermission(key: 'fine', label: 'Fine'))
        ->and($result->customPermissions)->not->toHaveKey('just-a-key')
        ->and($result->customPermissions)->not->toHaveKey('broken')
        ->and(finProtectorFindings($result, 'just-a-key'))->toBe([
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'custom', 'expected' => 'key => fields'], null],
        ])
        ->and(finProtectorFindings($result, 'broken'))->toBe([
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'custom', 'expected' => 'key => fields'], null],
        ]);
});

it('records a custom permission whose key is made only of blanks like one with no key, a plugin\'s and the host\'s alike', function (string $blank): void {
    Filament::getPanel('staff')->plugins([
        new CallbackPlugin('blank-key', fn (): array => [$blank => ['label' => 'Nothing'], 'good.key' => ['label' => 'Good']]),
    ]);
    config()->set('fin-protector.custom', [$blank => ['label' => 'Nothing'], 'fine' => ['label' => 'Fine']]);

    $result = finProtectorDiscover();

    expect(array_keys($result->customPermissions))->toBe(['acme.purge', 'acme.export', 'good.key', 'fine'])
        ->and(finProtectorFindings($result, 'blank-key'))->toBe([
            [FindingType::PluginFailed, ['reason' => 'entry is not key => fields', 'entry' => $blank], 'staff'],
        ])
        ->and(finProtectorFindings($result, $blank))->toBe([
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'custom', 'expected' => 'key => fields'], null],
        ]);
})->with([' ', "\t  "]);

it('records a text of a custom permission that is not a string, a plugin\'s and the host\'s alike', function (): void {
    Filament::getPanel('staff')->plugins([
        new CallbackPlugin('odd-text', fn (): array => ['odd.key' => ['label' => 42, 'group' => 'Odd']]),
    ]);
    config()->set('fin-protector.custom', ['impersonate-users' => ['label' => ['Impersonate users'], 'description' => 'Sign in as someone else']]);

    $result = finProtectorDiscover();

    expect($result->customPermissions['odd.key'])->toEqual(new CustomPermission(key: 'odd.key', group: 'Odd', panels: ['staff'], plugin: 'odd-text', plugins: ['odd-text']))
        ->and($result->customPermissions['impersonate-users'])->toEqual(new CustomPermission(key: 'impersonate-users', description: 'Sign in as someone else'))
        ->and(finProtectorFindings($result, 'odd.key'))->toBe([
            [FindingType::InvalidValue, ['layer' => 'plugin', 'plugin' => 'odd-text', 'field' => 'label', 'expected' => 'string'], 'staff'],
        ])
        ->and(finProtectorFindings($result, 'impersonate-users'))->toBe([
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'label', 'expected' => 'string'], null],
        ]);
});

it('records a field of a custom permission that this version does not know', function (): void {
    Filament::getPanel('staff')->plugins([
        new CallbackPlugin('newer', fn (): array => ['newer.key' => ['label' => 'Newer', 'icon' => 'heroicon-o-star']]),
    ]);
    config()->set('fin-protector.custom', ['impersonate-users' => ['lable' => 'Impersonate users']]);

    $result = finProtectorDiscover();

    expect($result->customPermissions['newer.key'])->toEqual(new CustomPermission(key: 'newer.key', label: 'Newer', panels: ['staff'], plugin: 'newer', plugins: ['newer']))
        ->and($result->customPermissions['impersonate-users'])->toEqual(new CustomPermission(key: 'impersonate-users'))
        ->and(finProtectorFindings($result, 'newer.key'))->toBe([
            [FindingType::UnknownArgument, ['layer' => 'plugin', 'plugin' => 'newer', 'argument' => 'icon'], 'staff'],
        ])
        ->and(finProtectorFindings($result, 'impersonate-users'))->toBe([
            [FindingType::UnknownArgument, ['layer' => 'config', 'argument' => 'lable'], null],
        ]);
});

it('records custom in the config when it does not hold an array, and still reads the plugins', function (): void {
    config()->set('fin-protector.custom', 'impersonate-users');

    $result = finProtectorDiscover();

    expect(array_keys($result->customPermissions))->toBe(['acme.purge', 'acme.export'])
        ->and(finProtectorFindings($result, 'custom'))->toBe([
            [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'custom', 'expected' => 'array'], null],
        ]);
});

it('starts each run with no custom permission left over from the one before', function (): void {
    $discovery = app(PanelDiscovery::class);

    config()->set('fin-protector.custom', ['impersonate-users' => []]);
    $first = $discovery->discover();

    config()->set('fin-protector.custom', []);
    $second = $discovery->discover();

    expect($first->customPermissions)->toHaveKey('impersonate-users')
        ->and($second->customPermissions)->not->toHaveKey('impersonate-users')
        ->and(array_keys($second->customPermissions))->toBe(['acme.purge', 'acme.export']);
});
