<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\NoInterface;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Spatie\Permission\Models\Role;

/**
 * What fin-protector:check prints of the panels' access permissions. Two
 * panels: desk on web, counter on a guard of its own. The user model of the
 * test base says yes to everyone, and the test base says of its panels that
 * they ask for nothing.
 */
beforeEach(function (): void {
    Process::fake();
});

/**
 * The lines of a plain run and the findings of a run with --json.
 *
 * @param  array<string, mixed>  $parameters
 *
 * @return array{exit: int, lines: list<string>, findings: list<array<string, mixed>>, object: array<string, mixed>}
 */
function finProtectorPanelCheck(array $parameters = []): array
{
    FinProtector::forget();

    [$exit, $lines] = finProtectorCheck($parameters);
    $object = json_decode(finProtectorCheck(['--json' => true, ...$parameters])[2], true, flags: JSON_THROW_ON_ERROR);

    return ['exit' => $exit, 'lines' => $lines, 'findings' => $object['findings'], 'object' => $object];
}

it('notes the panels that ask for no access permission on one line, and each on its own with -v', function (): void {
    $plain = finProtectorPanelCheck();
    $verbose = finProtectorPanelCheck(['-v' => true]);

    expect($plain['exit'])->toBe(0)
        ->and($plain['lines'])->toBe([
            'Note 2 panels that ask for no access permission',
            '0 errors, 0 warnings, 1 note.',
        ])
        ->and($verbose['lines'])->toBe([
            'Note counter [counter] asks for no access permission: the package asks for nothing here, and the user model of the guard counter decides who gets in',
            'Note desk [web] asks for no access permission: the package asks for nothing here, and the user model of the guard web decides who gets in',
            '0 errors, 0 warnings, 1 note.',
        ])
        ->and(finProtectorPanelCheck(['--strict' => true])['exit'])->toBe(0);
});

it('says one panel in the singular', function (): void {
    config()->set('fin-protector.panels', ['desk' => ['access' => false]]);
    finProtectorPanelsInForce();
    config()->set('fin-protector.panels', ['desk' => ['access' => false]]);
    finProtectorRowsInPlace();

    expect(finProtectorPanelCheck()['lines'])->toContain('Note 1 panel that asks for no access permission')
        ->and(finProtectorPanelCheck(['-v' => true])['lines'])->toContain('Note desk [web] asks for no access permission: open to everyone of the guard web');
});

it('hands a note to a machine with its type, its guard and no way out', function (): void {
    $findings = finProtectorPanelCheck()['findings'];

    expect($findings)->toHaveCount(2)
        ->and($findings[0])->toBe([
            'level' => 'note',
            'type' => 'panel-open',
            'subject' => 'counter',
            'guard' => 'counter',
            'file' => null,
            'text' => 'asks for no access permission: the package asks for nothing here, and the user model of the guard counter decides who gets in',
            'way_out' => '',
            'accepted' => false,
            'count' => null,
        ])
        ->and([$findings[1]['subject'], $findings[1]['guard']])->toBe(['desk', 'web']);
});

it('warns of each panel whose user model does not ask, passes a plain run and fails a strict one', function (): void {
    config()->set('fin-protector.panels', []);
    finProtectorRowsInPlace();

    $warning = static fn (string $panel): string => "Warning {$panel} canAccessPanel() of ".User::class." does not ask for {$panel}-panel.access, so its box decides nothing yet: put the HasPanelAccess trait on the model, or call \$this->hasPanelPermission(\$panel) in its canAccessPanel()";

    $plain = finProtectorPanelCheck();

    expect($plain['exit'])->toBe(0)
        ->and($plain['lines'])->toBe([
            $warning('counter'),
            $warning('desk'),
            'Note 2 keys that no role holds',
            '0 errors, 2 warnings, 1 note.',
        ])
        ->and(finProtectorPanelCheck(['--strict' => true])['exit'])->toBe(1)
        ->and(array_map(static fn (array $finding): array => [$finding['level'], $finding['type'], $finding['subject'], $finding['guard']], array_slice($plain['findings'], 0, 2)))->toBe([
            ['warning', 'not-enforced', 'counter', 'counter'],
            ['warning', 'not-enforced', 'desk', 'web'],
        ]);
});

it('takes a panel\'s warning by its type and the panel\'s id on the accept list', function (): void {
    config()->set('fin-protector.panels', []);
    config()->set('fin-protector.check.accept', ['not-enforced' => ['desk']]);
    finProtectorRowsInPlace();

    $run = finProtectorPanelCheck(['--strict' => true]);

    expect($run['exit'])->toBe(1)
        ->and(end($run['lines']))->toBe('0 errors, 1 warning, 1 note. 1 accepted.')
        ->and(array_column(array_filter($run['findings'], static fn (array $finding): bool => $finding['accepted']), 'subject'))->toBe(['desk']);

    config()->set('fin-protector.check.accept', ['not-enforced' => ['desk', 'counter']]);

    expect(finProtectorPanelCheck(['--strict' => true])['exit'])->toBe(0);
});

it('warns of the user model once, by its class, where Filament never asks it', function (): void {
    config()->set('fin-protector.panels', []);
    config()->set('auth.providers.users.model', NoInterface::class);
    config()->set('auth.providers.counter-users.model', NoInterface::class);
    finProtectorRowsInPlace();

    $run = finProtectorPanelCheck();
    $warnings = array_values(array_filter($run['findings'], static fn (array $finding): bool => $finding['level'] === 'warning'));

    expect($warnings)->toHaveCount(1)
        ->and([$warnings[0]['type'], $warnings[0]['subject'], $warnings[0]['guard'], $warnings[0]['way_out']])->toBe(['no-filament-user', NoInterface::class, null, 'add "implements FilamentUser" to the class'])
        ->and($run['lines'][0])->toStartWith('Warning '.NoInterface::class.' has canAccessPanel() and does not implement Filament\'s FilamentUser, so Filament never asks it');
});

it('warns of a panel closed by its key, beside what the registry says of the setting', function (): void {
    finProtectorPanelsInForce();
    config()->set('fin-protector.panels', ['desk' => ['access' => '123']]);
    finProtectorRowsInPlace();

    $warnings = array_values(array_filter(finProtectorPanelCheck()['findings'], static fn (array $finding): bool => $finding['level'] === 'warning'));

    expect(array_map(static fn (array $finding): array => [$finding['type'], $finding['subject']], $warnings))->toBe([
        ['invalid-value', 'desk'],
        ['panel-closed', 'desk'],
    ])
        ->and($warnings[0]['text'])->toBe('panels.desk.access in config/fin-protector.php: expected a permission name, or false, got "123"')
        ->and($warnings[1]['text'])->toBe('its access key cannot be a permission name (digits), so no role can be given it and only a super admin gets in');
});

it('warns of a panel under exclude_panels that it is still asked and has no box', function (): void {
    finProtectorPanelsInForce();
    config()->set('fin-protector.exclude_panels', ['counter']);
    finProtectorRowsInPlace();

    $warnings = array_values(array_filter(finProtectorPanelCheck()['findings'], static fn (array $finding): bool => $finding['level'] === 'warning'));

    expect(array_map(static fn (array $finding): array => [$finding['type'], $finding['subject'], $finding['guard']], $warnings))->toBe([
        ['no-box', 'counter', 'counter'],
    ])
        ->and($warnings[0]['text'])->toBe('the panel is under exclude_panels, so the editor has no box for counter-panel.access: a role that holds it still gets in, and no role can be given it there');
});

it('finds nothing where every panel is in force, its row is there and a role holds it', function (): void {
    finProtectorPanelsInForce();
    finProtectorRowsInPlace();

    Role::create(['name' => 'editor', 'guard_name' => 'web'])
        ->permissions()->attach(DB::table('permissions')->pluck('id')->all());

    $run = finProtectorPanelCheck(['--strict' => true]);

    expect($run['exit'])->toBe(0)
        ->and($run['lines'])->toBe(['Nothing found.'])
        ->and($run['findings'])->toBe([]);
});

it('counts in the generator\'s closing line what the check then says of the panels', function (): void {
    config()->set('fin-protector.panels', []);
    FinProtector::forget();

    [$exit, $lines] = finProtectorGenerate(['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and(end($lines))->toBe('A run would leave open: 0 errors, 2 warnings.');

    finProtectorRowsInPlace();

    expect(end(finProtectorPanelCheck()['lines']))->toBe('0 errors, 2 warnings, 1 note.');
});
