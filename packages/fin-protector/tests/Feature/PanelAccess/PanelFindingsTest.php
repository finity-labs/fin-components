<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Checks\CheckFinding;
use FinityLabs\FinProtector\Checks\PanelReading;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Generator\HostLayout;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Member;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\CallsHelper;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\CallsOwnHelper;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\ChildAddsHelper;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\ChildCallsParent;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\ChildCallsParentsHelper;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\ChildOfTrait;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\HandsOnAddsHelper;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\HelperForOnePanel;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\HelperWithoutTrait;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\InsteadOfTheirHelper;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\NamesKey;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\NoInterface;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\NoMethod;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\OwnHelperNamesKey;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\OwnRule;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\TraitInForce;
use Illuminate\Support\Facades\DB;

/**
 * What the check says of the panels without one statement: who asks, and
 * what the settings leave closed or without a box. Four panels: admin, staff
 * and front on web, back-desk on backoffice.
 *
 * @param  list<CheckFinding>  $findings
 *
 * @return list<array{0: string, 1: string, 2: string}> type, subject and text
 */
function finProtectorPanelRows(array $findings): array
{
    return array_map(static fn (CheckFinding $finding): array => [$finding->type->value, $finding->subject, $finding->text], $findings);
}

it('says nothing of panels whose user model has the trait in force', function (): void {
    expect(app(PanelReading::class)->findings())->toBe([])
        ->and(app(PanelReading::class)->notes())->toBe([]);
});

it('warns of every panel whose user model does not ask for its key', function (): void {
    $this->usesModel(OwnRule::class);

    $findings = app(PanelReading::class)->findings();

    expect(finProtectorPanelRows($findings))->toBe([
        ['not-enforced', 'admin', 'canAccessPanel() of '.OwnRule::class.' does not ask for admin-panel.access, so its box decides nothing yet'],
        ['not-enforced', 'staff', 'canAccessPanel() of '.OwnRule::class.' does not ask for staff-panel.access, so its box decides nothing yet'],
        ['not-enforced', 'front', 'canAccessPanel() of '.OwnRule::class.' does not ask for front-panel.access, so its box decides nothing yet'],
        ['not-enforced', 'back-desk', 'canAccessPanel() of '.OwnRule::class.' does not ask for back-desk-panel.access, so its box decides nothing yet'],
    ])
        ->and($findings[0]->wayOut)->toBe('put the HasPanelAccess trait on the model, or call $this->hasPanelPermission($panel) in its canAccessPanel()')
        ->and($findings[0]->level()->value)->toBe('warning')
        ->and([$findings[3]->guard, $findings[3]->model])->toBe(['backoffice', OwnRule::class])
        ->and($findings[0]->file)->toEndWith('tests/Fixtures/PanelAccess/Shapes/OwnRule.php');
});

it('says of a user model whose method calls a helper that is not the trait\'s own which method stands in the way, and not to make the call it makes', function (string $model): void {
    $this->usesModel($model);

    $findings = app(PanelReading::class)->findings();
    $said = static fn (string $key): string => 'canAccessPanel() of '.$model.' calls a hasPanelPermission() that is not the trait\'s own, so nothing asks for '.$key.' and its box decides nothing yet';

    expect(finProtectorPanelRows($findings))->toBe([
        ['not-enforced', 'admin', $said('admin-panel.access')],
        ['not-enforced', 'staff', $said('staff-panel.access')],
        ['not-enforced', 'front', $said('front-panel.access')],
        ['not-enforced', 'back-desk', $said('back-desk-panel.access')],
    ])
        ->and(array_values(array_unique(array_map(static fn (CheckFinding $finding): string => $finding->wayOut, $findings))))->toBe(['rename or remove the hasPanelPermission() that hides the trait\'s on '.$model.', so that the call reaches the trait'])
        ->and($findings[0]->level()->value)->toBe('warning')
        ->and([$findings[3]->guard, $findings[3]->model])->toBe(['backoffice', $model])
        ->and($findings[0]->file)->toEndWith('tests/Fixtures/PanelAccess/Shapes/'.class_basename($model).'.php');
})->with([
    'a helper of its own beside a method of its own' => [CallsOwnHelper::class],
    'a child that only adds a helper of its own beside its parent\'s method' => [ChildAddsHelper::class],
    'a parent\'s helper, called by a child\'s method' => [ChildCallsParentsHelper::class],
    'another trait\'s helper taken by insteadof, beside a method of its own' => [InsteadOfTheirHelper::class],
    'a child that hands on to its parent\'s method and adds a helper of its own' => [HandsOnAddsHelper::class],
    'a child that asks a helper of its own for one panel and hands the others on to the trait\'s method' => [HelperForOnePanel::class],
]);

it('says the same of a closed panel, by the words it has for a key that cannot be a name', function (): void {
    $this->usesModel(CallsOwnHelper::class);
    $this->frontOption('7');
    config()->set('fin-protector.panels', ['admin' => ['access' => false], 'staff' => ['access' => false], 'back-desk' => ['access' => false]]);

    expect(finProtectorPanelRows(app(PanelReading::class)->findings()))->toBe([
        ['panel-closed', 'front', 'its access key cannot be a permission name (digits), so no role can be given it: once it is asked for, only a super admin gets in'],
        ['not-enforced', 'front', 'canAccessPanel() of '.CallsOwnHelper::class.' calls a hasPanelPermission() that is not the trait\'s own, so nothing asks for its access permission and its box decides nothing yet'],
    ]);
});

it('says so of the panels whose key such a method does not name, and nothing of the one whose key it names', function (): void {
    $this->usesModel(OwnHelperNamesKey::class);

    $findings = app(PanelReading::class)->findings();

    expect(array_column(finProtectorPanelRows($findings), 1))->toBe(['admin', 'staff', 'back-desk'])
        ->and($findings[0]->text)->toBe('canAccessPanel() of '.OwnHelperNamesKey::class.' calls a hasPanelPermission() that is not the trait\'s own, so nothing asks for admin-panel.access and its box decides nothing yet');
});

it('keeps the general line and its way out for a model without the trait whose method calls a helper of its own', function (): void {
    $this->usesModel(HelperWithoutTrait::class);

    $findings = app(PanelReading::class)->findings();

    expect(finProtectorPanelRows($findings)[2])->toBe(['not-enforced', 'front', 'canAccessPanel() of '.HelperWithoutTrait::class.' does not ask for front-panel.access, so its box decides nothing yet'])
        ->and($findings[2]->wayOut)->toBe('put the HasPanelAccess trait on the model, or call $this->hasPanelPermission($panel) in its canAccessPanel()');
});

it('names the user model\'s file from the project\'s root, as every other finding names a file', function (string $model, int $place): void {
    $root = dirname(__DIR__, 3);
    $this->usesModel($model);
    app()->instance(HostLayout::class, new HostLayout(basePath: $root, appPath: $root.'/app', appNamespace: 'App\\', vendorPaths: [$root.'/vendor']));

    expect(app(PanelReading::class)->findings()[$place]->file)->toBe('tests/Fixtures/PanelAccess/Shapes/'.class_basename($model).'.php');
})->with([
    'a model that does not ask' => [OwnRule::class, 0],
    'a model without the interface' => [NoInterface::class, 0],
]);

it('warns of the one panel whose key the model\'s own method does not name', function (): void {
    $this->usesModel(NamesKey::class);

    expect(array_column(finProtectorPanelRows(app(PanelReading::class)->findings()), 1))->toBe(['admin', 'staff', 'back-desk']);
});

it('says of a user model without the method that nothing asks', function (): void {
    $this->usesModel(NoMethod::class);

    expect(finProtectorPanelRows(app(PanelReading::class)->findings())[2])->toBe(['not-enforced', 'front', NoMethod::class.' has no canAccessPanel(), so nothing asks for front-panel.access']);
});

it('warns once of a user model with the method and without Filament\'s interface, and of none of its panels', function (): void {
    $this->usesModel(NoInterface::class);

    $findings = app(PanelReading::class)->findings();

    expect(finProtectorPanelRows($findings))->toBe([
        ['no-filament-user', NoInterface::class, 'has canAccessPanel() and does not implement Filament\'s FilamentUser, so Filament never asks it: every signed-in user gets in where APP_ENV is local, and nobody anywhere else'],
    ])
        ->and($findings[0]->wayOut)->toBe('add "implements FilamentUser" to the class')
        ->and($findings[0]->model)->toBe(NoInterface::class);
});

it('warns of a panel whose guard has no user model to read, and goes on with the others', function (): void {
    config()->set('auth.guards.backoffice', ['driver' => 'session', 'provider' => 'clerks']);
    config()->set('auth.providers.clerks', ['driver' => 'database', 'table' => 'users']);

    $findings = app(PanelReading::class)->findings();

    expect(finProtectorPanelRows($findings))->toBe([
        ['user-model-not-read', 'back-desk', 'the user model of its guard could not be read (the provider clerks of the guard backoffice is not an Eloquent one), so nothing is said of who asks for back-desk-panel.access'],
    ])
        ->and($findings[0]->wayOut)->toBe('accept the finding once canAccessPanel() of the guard\'s users asks for the permission');
});

it('goes on with the panels that come after one whose guard has no user model to read', function (): void {
    $this->usesModel(OwnRule::class);
    config()->set('auth.guards.web.provider', 'clerks');
    config()->set('auth.providers.clerks', ['driver' => 'database', 'table' => 'users']);

    expect(array_map(static fn (array $row): array => [$row[0], $row[1]], finProtectorPanelRows(app(PanelReading::class)->findings())))->toBe([
        ['user-model-not-read', 'admin'],
        ['user-model-not-read', 'staff'],
        ['user-model-not-read', 'front'],
        ['not-enforced', 'back-desk'],
    ]);
});

it('warns of a panel that a key which cannot be a name has closed', function (string $pinned, string $refusal): void {
    config()->set('fin-protector.panels', ['front' => ['access' => $pinned]]);

    $findings = app(PanelReading::class)->findings();

    expect(finProtectorPanelRows($findings))->toBe([
        ['panel-closed', 'front', 'its access key cannot be a permission name ('.$refusal.'), so no role can be given it and only a super admin gets in'],
    ])
        ->and($findings[0]->wayOut)->toBe('correct the key under panels in config/fin-protector.php or in the plugin\'s accessPermission()');
})->with([
    'an empty text' => ['', 'empty'],
    'digits' => ['123', 'digits'],
]);

it('says both of a closed panel whose user model does not ask', function (): void {
    $this->usesModel(OwnRule::class);
    $this->frontOption('7');
    config()->set('fin-protector.panels', ['admin' => ['access' => false], 'staff' => ['access' => false], 'back-desk' => ['access' => false]]);

    expect(finProtectorPanelRows(app(PanelReading::class)->findings()))->toBe([
        // Beside the line that says nothing asks yet, the closed panel is closed only "once it is asked for".
        ['panel-closed', 'front', 'its access key cannot be a permission name (digits), so no role can be given it: once it is asked for, only a super admin gets in'],
        ['not-enforced', 'front', 'canAccessPanel() of '.OwnRule::class.' does not ask for its access permission, so its box decides nothing yet'],
    ]);
});

it('warns of a panel left out under exclude_panels that it is still asked and has no box', function (): void {
    config()->set('fin-protector.exclude_panels', ['back-desk']);

    $findings = app(PanelReading::class)->findings();

    expect(finProtectorPanelRows($findings))->toBe([
        ['no-box', 'back-desk', 'the panel is under exclude_panels, so the editor has no box for back-desk-panel.access: a role that holds it still gets in, and no role can be given it there'],
    ])
        ->and($findings[0]->wayOut)->toBe('take the panel out of exclude_panels, or set its access to false under panels in config/fin-protector.php or in the plugin\'s accessPermission(), so that it asks for no permission');
});

it('says of a left-out panel whose user model does not ask what holds once it is asked for', function (): void {
    $this->usesModel(OwnRule::class);
    config()->set('fin-protector.exclude_panels', ['back-desk']);
    config()->set('fin-protector.panels', ['admin' => ['access' => false], 'staff' => ['access' => false], 'front' => ['access' => false]]);

    expect(finProtectorPanelRows(app(PanelReading::class)->findings()))->toBe([
        ['no-box', 'back-desk', 'the panel is under exclude_panels, so the editor has no box for back-desk-panel.access: once it is asked for, a role that holds it gets in, and no role can be given it there'],
        ['not-enforced', 'back-desk', 'canAccessPanel() of '.OwnRule::class.' does not ask for back-desk-panel.access, so its box decides nothing yet'],
    ]);
});

it('says of a left-out panel that it has no box only where the editor offers its key nowhere on its guard', function (array $settings, array $found): void {
    config()->set('fin-protector.exclude_panels', ['front']);
    config()->set($settings);
    FinProtector::forget();

    expect(array_map(static fn (array $row): array => [$row[0], $row[1]], finProtectorPanelRows(app(PanelReading::class)->findings())))->toBe($found);
})->with([
    'its built key' => [[], [['no-box', 'front']]],
    'a pinned key nothing else declares' => [['fin-protector.panels' => ['front' => ['access' => 'Open The Front']]], [['no-box', 'front']]],
    'a pinned key that is a custom entry too: its box is under General' => [['fin-protector.panels' => ['front' => ['access' => 'Open The Front']], 'fin-protector.custom' => ['Open The Front' => ['label' => 'Open the front']]], []],
    'pinned to the key of a listed panel of its guard: that panel\'s box' => [['fin-protector.panels' => ['front' => ['access' => 'admin-panel.access']]], []],
]);

it('says nothing but a note of a panel set to false, also where it is left out', function (): void {
    config()->set('fin-protector.exclude_panels', ['back-desk']);
    config()->set('fin-protector.panels', ['back-desk' => ['access' => false]]);

    expect(app(PanelReading::class)->findings())->toBe([])
        ->and(array_column(finProtectorPanelRows(app(PanelReading::class)->notes()), 1))->toBe(['back-desk']);
});

it('notes a panel set to false as open to everyone of its guard where the trait itself answers', function (string $model): void {
    $this->usesModel($model);
    $this->frontOption(false);
    config()->set('fin-protector.panels', ['back-desk' => ['access' => false]]);

    $notes = app(PanelReading::class)->notes();

    expect(finProtectorPanelRows($notes))->toBe([
        ['panel-open', 'front', 'asks for no access permission: open to everyone of the guard web'],
        ['panel-open', 'back-desk', 'asks for no access permission: open to everyone of the guard backoffice'],
    ])
        ->and($notes[0]->level()->value)->toBe('note')
        ->and($notes[0]->wayOut)->toBe('')
        // Open to everyone of the guard is what a posted login and a page answer for a user with no role.
        ->and($this->enter('/front', 'web', $this->member()))->toBe([true, 200])
        ->and($this->enter('/back', 'backoffice', $this->member()))->toBe([true, 200]);
})->with([
    'the test base\'s model' => [Member::class],
    'a model with the trait alone' => [TraitInForce::class],
    'a child that takes the trait\'s method as it is' => [ChildOfTrait::class],
]);

it('notes a panel set to false as the user model\'s to decide where the trait does not answer alone', function (string $model, string $name, array $answer): void {
    $this->usesModel($model);
    config()->set('fin-protector.panels', ['front' => ['access' => false]]);

    $notes = array_values(array_filter(finProtectorPanelRows(app(PanelReading::class)->notes()), static fn (array $row): bool => $row[1] === 'front'));

    expect($notes)->toBe([
        ['panel-open', 'front', 'asks for no access permission: the package asks for nothing here, and the user model of the guard web decides who gets in'],
    ])
        // The model's own rule does decide: the same panel, the same setting, and a user it turns away.
        ->and($this->enter('/front', 'web', $this->member([], $name)))->toBe($answer);
})->with([
    'a condition of its own beside the helper' => [CallsHelper::class, 'Blocked', [false, 302]],
    // Read as asking, since it hands on to the trait's method. The condition before that is the model's own all the same.
    'a child\'s condition of its own before the trait\'s method' => [ChildCallsParent::class, 'Blocked', [false, 302]],
    'a rule of its own' => [OwnRule::class, 'Member', [true, 200]],
]);

it('notes a panel set to false as under Filament\'s own rule where the user model lacks its interface, and warns of such a model with the method although no panel asks', function (string $model, array $warned): void {
    $this->usesModel($model);
    config()->set('fin-protector.panels', ['admin' => ['access' => false], 'staff' => ['access' => false], 'front' => ['access' => false], 'back-desk' => ['access' => false]]);

    $reading = app(PanelReading::class);
    $notes = array_values(array_filter(finProtectorPanelRows($reading->notes()), static fn (array $row): bool => $row[1] === 'front'));

    expect($notes)->toBe([
        ['panel-open', 'front', 'asks for no access permission: the package asks for nothing here, and Filament never asks the user model of the guard web, so every signed-in user gets in where APP_ENV is local, and nobody anywhere else'],
    ])
        ->and(array_map(static fn (array $row): array => [$row[0], $row[1]], finProtectorPanelRows($reading->findings())))->toBe($warned)
        // Filament's rule does hold: the tests do not run as local, and a user who signed in is turned away from the page inside.
        ->and(app()->environment('local'))->toBeFalse()
        ->and($this->enter('/front', 'web', $this->member()))->toBe([true, 403]);
})->with([
    'the trait without the interface' => [NoInterface::class, [['no-filament-user', NoInterface::class]]],
    'neither the interface nor the method' => [NoMethod::class, []],
]);

it('makes no statement for the findings and the notes', function (): void {
    $this->usesModel(OwnRule::class);
    $this->member(['web' => ['front-panel.access']]);
    config()->set('fin-protector.panels', ['staff' => ['access' => false]]);

    $statements = 0;
    DB::listen(function () use (&$statements): void {
        $statements++;
    });

    $reading = app(PanelReading::class);

    expect($reading->findings())->toHaveCount(3)
        ->and($reading->notes())->toHaveCount(1)
        ->and($statements)->toBe(0);

    // The listener does count once a statement is made.
    OwnRule::query()->count();

    expect($statements)->toBe(1);
});
