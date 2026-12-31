<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Checks\CheckFinding;
use FinityLabs\FinProtector\Checks\PanelReading;
use FinityLabs\FinProtector\Generator\RowPlanner;
use FinityLabs\FinProtector\Registry\PanelAccess;
use FinityLabs\FinProtector\Registry\PanelAccessInspector;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\ActiveMember;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Member;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\AsksOnePanel;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\BothTraitsOwnMethod;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\BuildsName;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\CallsHelper;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\CallsOwnHelper;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\ChildAddsHelper;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\ChildCallsParent;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\ChildCallsParentsHelper;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\ChildOfOwnRule;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\ChildOfTrait;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\ChildOverrulesParent;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\ChildWithOwnRule;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\HandsOnAddsHelper;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\HelperForOnePanel;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\HelperInComment;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\HelperOnAnother;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\HelperOrTrue;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\HelperWithoutTrait;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\InsteadOfOurs;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\InsteadOfTheirHelper;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\InsteadOfTheirs;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\NamesKey;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\NoInterface;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\NoMethod;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\OverrulesHelper;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\OwnHelperNamesKey;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\OwnRule;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\OwnRuleWithTrait;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\ThrowsWhenAsked;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\TraitInForce;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Shapes\TraitsMethodRenamed;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Spatie\Permission\PermissionRegistrar;

/**
 * How canAccessPanel() of a user model is read, as it is written, and that
 * the reading agrees with what a posted login and a page inside answer.
 *
 * @return array{state: string, asks: bool, isFilamentUser: bool, usesTheTrait: bool}
 */
function finProtectorReadFront(): array
{
    $panel = Filament::getPanel('front');
    $reading = app(PanelAccessInspector::class)->inspect($panel, app(PanelAccess::class)->key($panel));

    return ['state' => $reading['state'], 'asks' => PanelAccessInspector::asks($reading), 'isFilamentUser' => $reading['isFilamentUser'], 'usesTheTrait' => $reading['usesTheTrait']];
}

/**
 * What each panel of this harness is read as, [state, asks] by its id:
 * admin, staff and front on web, back-desk on backoffice.
 *
 * @return array<string, array{0: string, 1: bool}>
 */
function finProtectorReadEveryPanel(): array
{
    $inspector = app(PanelAccessInspector::class);
    $read = [];

    foreach (['admin', 'staff', 'front', 'back-desk'] as $id) {
        $panel = Filament::getPanel($id);
        $reading = $inspector->inspect($panel, app(PanelAccess::class)->key($panel));

        $read[$id] = [$reading['state'], PanelAccessInspector::asks($reading)];
    }

    return $read;
}

/**
 * The panels of which the check says, without a statement, that nothing
 * asks for their key.
 *
 * @return list<string>
 */
function finProtectorPanelsSaidNotToBeAskedFor(): array
{
    $said = array_filter(app(PanelReading::class)->findings(), static fn (CheckFinding $finding): bool => $finding->type->value === 'not-enforced');

    return array_values(array_map(static fn (CheckFinding $finding): string => $finding->subject, $said));
}

/**
 * What the check reads from the database of the panels, as type, panel,
 * text and count, with the row of every key the editor offers in place.
 *
 * @return list<array{0: string, 1: string, 2: string, 3: int|null}>
 */
function finProtectorPeopleOfEveryPanel(): array
{
    finProtectorRowsInPlace();
    test()->nextRequest();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return array_map(
        static fn (CheckFinding $finding): array => [$finding->type->value, $finding->subject, $finding->text, $finding->count],
        app(PanelReading::class)->people(app(RowPlanner::class)->plan(null)),
    );
}

it('reads a user model that asks for the permission, and such a model lets in the holder alone', function (string $model, string $state, bool $usesTheTrait): void {
    $this->usesModel($model);

    expect(finProtectorReadFront())->toBe(['state' => $state, 'asks' => true, 'isFilamentUser' => true, 'usesTheTrait' => $usesTheTrait])
        ->and($this->enter('/front', 'web', $this->member(['web' => ['front-panel.access']])))->toBe([true, 200])
        ->and($this->enter('/front', 'web', $this->member(['web' => ['something.else']])))->toBe([false, 302]);
})->with([
    'the trait' => [TraitInForce::class, 'trait', true],
    'the test base\'s model' => [Member::class, 'trait', true],
    'a child of a model with the trait' => [ChildOfTrait::class, 'trait', true],
    'a child that hands on to its parent\'s' => [ChildCallsParent::class, 'trait', true],
    'two traits with the method, ours taken by insteadof' => [InsteadOfOurs::class, 'trait', true],
    'the trait, and a helper of its own that says yes: the trait does not ask the helper' => [OverrulesHelper::class, 'trait', true],
    'a method of its own that calls the helper' => [CallsHelper::class, 'helper', true],
    'a condition of its own and the helper' => [ActiveMember::class, 'helper', true],
    'two traits and a method of its own that calls both' => [BothTraitsOwnMethod::class, 'helper', true],
    'a method of its own that names the key as text' => [NamesKey::class, 'names-key', false],
    'a method of its own that names the key as text, beside a call to a helper of its own' => [OwnHelperNamesKey::class, 'names-key', true],
]);

it('reads a user model that does not ask, and such a model lets in a user without the permission', function (string $model, bool $usesTheTrait): void {
    $this->usesModel($model);

    expect(finProtectorReadFront())->toBe(['state' => 'own', 'asks' => false, 'isFilamentUser' => true, 'usesTheTrait' => $usesTheTrait])
        ->and($this->enter('/front', 'web', $this->member(['web' => ['something.else']])))->toBe([true, 200]);
})->with([
    'a rule of its own' => [OwnRule::class, false],
    'a child of a model with a rule of its own' => [ChildOfOwnRule::class, false],
    'the trait, and a method of its own that says yes' => [OwnRuleWithTrait::class, true],
    'a child of a model with the trait, with a rule of its own' => [ChildWithOwnRule::class, true],
    'a helper of its own, on a model without the trait' => [HelperWithoutTrait::class, false],
    'the helper in a comment' => [HelperInComment::class, true],
    'the helper called on another object' => [HelperOnAnother::class, true],
    'two traits with the method, the other one taken by insteadof' => [InsteadOfTheirs::class, true],
]);

it('reads a model whose method calls a helper that is not the trait\'s own as one that does not ask: that helper decides, and the key opens nothing', function (string $model): void {
    $this->usesModel($model);

    $reading = app(PanelAccessInspector::class)->inspect(Filament::getPanel('front'), 'front-panel.access');

    expect(finProtectorReadFront())->toBe(['state' => 'own', 'asks' => false, 'isFilamentUser' => true, 'usesTheTrait' => true])
        ->and($reading['hidesTheHelper'])->toBeTrue()
        // PHP calls the helper in force on the model, and that one lets in by the user's name: a user without the key gets in, and the key's holder does not.
        ->and($this->enter('/front', 'web', $this->member([], 'Trusted')))->toBe([true, 200])
        ->and($this->enter('/front', 'web', $this->member(['web' => ['front-panel.access']])))->toBe([false, 302]);
})->with([
    'a helper of its own beside a method of its own' => [CallsOwnHelper::class],
    'a child that only adds a helper of its own beside its parent\'s method' => [ChildAddsHelper::class],
    'a parent\'s helper, called by a child\'s method' => [ChildCallsParentsHelper::class],
    'another trait\'s helper taken by insteadof, beside a method of its own' => [InsteadOfTheirHelper::class],
    'a child that hands on to its parent\'s method and adds a helper of its own' => [HandsOnAddsHelper::class],
    // The method also hands on to the trait's own. Nothing tells which of the two answers for a panel, so the hand-on does not count beside such a call.
    'a child that asks a helper of its own for one panel and hands the others on to the trait\'s method' => [HelperForOnePanel::class],
]);

it('says that a helper hides the trait\'s only of a model whose method calls that helper', function (string $model, string $state, bool $hides): void {
    $this->usesModel($model);

    $reading = app(PanelAccessInspector::class)->inspect(Filament::getPanel('front'), 'front-panel.access');

    expect([$reading['state'], $reading['hidesTheHelper']])->toBe([$state, $hides]);
})->with([
    'the trait\'s helper, called by a method of its own' => [CallsHelper::class, 'helper', false],
    'the trait\'s helper beside a condition of its own' => [ActiveMember::class, 'helper', false],
    'the trait\'s helper, with its answer overruled' => [HelperOrTrue::class, 'helper', false],
    'two traits and a method of its own that calls both' => [BothTraitsOwnMethod::class, 'helper', false],
    'a helper of its own that the trait\'s own method does not call' => [OverrulesHelper::class, 'trait', false],
    'a helper of its own on a model without the trait' => [HelperWithoutTrait::class, 'own', false],
    'the trait, and a method of its own that calls no helper' => [OwnRuleWithTrait::class, 'own', false],
    'the helper called on another object' => [HelperOnAnother::class, 'own', false],
    'a rule of its own' => [OwnRule::class, 'own', false],
    'no method at all' => [NoMethod::class, 'none', false],
    // The key is named, so the method asks. That its other call reaches a helper of the model's own is said all the same.
    'a helper of its own in a method that names the key as text' => [OwnHelperNamesKey::class, 'names-key', true],
]);

it('reads a method that builds another name as one that does not ask', function (): void {
    $this->usesModel(BuildsName::class);

    $user = $this->member(['web' => ['front-panel.access']]);

    expect(finProtectorReadFront())->toBe(['state' => 'own', 'asks' => false, 'isFilamentUser' => true, 'usesTheTrait' => false])
        ->and(fn () => $user->canAccessPanel(Filament::getPanel('front')))->toThrow(PermissionDoesNotExist::class);
});

it('reads the key a method names for the panel that has it, and for no other panel', function (): void {
    $this->usesModel(NamesKey::class);

    $inspector = app(PanelAccessInspector::class);
    $states = [];

    foreach (['front', 'back-desk', 'admin'] as $id) {
        $panel = Filament::getPanel($id);
        $states[$id] = $inspector->inspect($panel, app(PanelAccess::class)->key($panel))['state'];
    }

    config()->set('fin-protector.panels', ['front' => ['access' => 'open-front']]);

    expect($states)->toBe(['front' => 'names-key', 'back-desk' => 'own', 'admin' => 'own'])
        ->and(finProtectorReadFront()['state'])->toBe('own');
});

it('reads a model that Filament never asks: with the trait and without the interface nobody is asked for the key', function (string $model, string $state, bool $usesTheTrait): void {
    $this->usesModel($model);

    $without = $this->member(['web' => ['something.else']]);

    expect(finProtectorReadFront())->toBe(['state' => $state, 'asks' => false, 'isFilamentUser' => false, 'usesTheTrait' => $usesTheTrait])
        // Filament's login asks only a FilamentUser, and its pages let such a user in where APP_ENV is local and nowhere else.
        ->and($this->enter('/front', 'web', $without))->toBe([true, 403]);

    config()->set('app.env', 'local');

    expect($this->enter('/front', 'web', $without))->toBe([true, 200]);
})->with([
    'the trait without the interface' => [NoInterface::class, 'trait', true],
    'no method at all' => [NoMethod::class, 'none', false],
]);

it('reads the helper as asked for although the method overrules it: the one shape that is read wrongly', function (): void {
    $this->usesModel(HelperOrTrue::class);

    expect(finProtectorReadFront())->toBe(['state' => 'helper', 'asks' => true, 'isFilamentUser' => true, 'usesTheTrait' => true])
        ->and($this->enter('/front', 'web', $this->member(['web' => ['something.else']])))->toBe([true, 200]);
});

it('reads a call to the helper for one panel as asked for on every panel, although the method answers the others itself: a shape that is read wrongly', function (): void {
    $this->usesModel(AsksOnePanel::class);

    $holder = $this->member(['web' => ['front-panel.access']]);
    $without = $this->member(['web' => ['something.else']]);

    expect(finProtectorReadEveryPanel())->toBe(['admin' => ['helper', true], 'staff' => ['helper', true], 'front' => ['helper', true], 'back-desk' => ['helper', true]])
        // The method asks the helper for front alone, and there the key decides.
        ->and($this->enter('/front', 'web', $holder))->toBe([true, 200])
        ->and($this->enter('/front', 'web', $without))->toBe([false, 302])
        // Every other panel it answers itself: a user without that panel's key gets in.
        ->and($this->enter('/back', 'backoffice', $without))->toBe([true, 200])
        // The check says of no panel that it is not asked for, and counts nobody. A row no role holds is named in the words for a model that asks, also for the panel everyone opens.
        ->and(finProtectorPanelsSaidNotToBeAskedFor())->toBe([])
        ->and(finProtectorPeopleOfEveryPanel())->toBe([
            ['panel-unheld', 'admin', 'no role holds admin-panel.access: only a super admin, or a user who was given it directly, can open the panel', null],
            ['panel-unheld', 'staff', 'no role holds staff-panel.access: only a super admin, or a user who was given it directly, can open the panel', null],
            ['panel-unheld', 'back-desk', 'no role holds back-desk-panel.access: only a super admin, or a user who was given it directly, can open the panel', null],
        ]);
});

it('reads a child\'s method that hands on to the trait\'s as asking, although its own condition overrules the answer: a shape that is read wrongly', function (): void {
    $this->usesModel(ChildOverrulesParent::class);

    $trusted = $this->member([], 'Trusted');
    $holder = $this->member(['web' => ['front-panel.access']]);
    $without = $this->member(['web' => ['something.else']]);

    expect(finProtectorReadEveryPanel())->toBe(['admin' => ['trait', true], 'staff' => ['trait', true], 'front' => ['trait', true], 'back-desk' => ['trait', true]])
        // The child's own condition lets in a user who holds nothing, on either guard.
        ->and($this->enter('/front', 'web', $trusted))->toBe([true, 200])
        ->and($this->enter('/back', 'backoffice', $trusted))->toBe([true, 200])
        // Everyone else is handed on to the trait's method, and there the key decides.
        ->and($this->enter('/front', 'web', $holder))->toBe([true, 200])
        ->and($this->enter('/front', 'web', $without))->toBe([false, 302])
        // The check says of no panel that it is not asked for, and counts nobody.
        ->and(finProtectorPanelsSaidNotToBeAskedFor())->toBe([])
        ->and(array_map(static fn (array $said): array => [$said[0], $said[1], $said[3]], finProtectorPeopleOfEveryPanel()))->toBe([
            ['panel-unheld', 'admin', null],
            ['panel-unheld', 'staff', null],
            ['panel-unheld', 'back-desk', null],
        ]);
});

it('reads a model that calls the trait\'s method under another name as one that does not ask, although nobody gets in without the key: a shape that is read wrongly, to the safe side', function (): void {
    $this->usesModel(TraitsMethodRenamed::class);

    $holder = $this->member(['web' => ['front-panel.access']]);
    $without = $this->member(['web' => ['something.else']]);

    expect(finProtectorReadEveryPanel())->toBe(['admin' => ['own', false], 'staff' => ['own', false], 'front' => ['own', false], 'back-desk' => ['own', false]])
        // The permission is asked all the same: the key's holder gets in, and a user without it is turned away.
        ->and($this->enter('/front', 'web', $holder))->toBe([true, 200])
        ->and($this->enter('/front', 'web', $without))->toBe([false, 302])
        // The reader sees no call it knows, so the check says of every panel that nothing asks for its key.
        ->and(finProtectorPanelsSaidNotToBeAskedFor())->toBe(['admin', 'staff', 'front', 'back-desk']);
});

it('says why no user model could be read for a guard', function (array $auth, string $why): void {
    config()->set($auth);

    $reading = app(PanelAccessInspector::class)->inspect(Filament::getPanel('back-desk'), 'back-desk-panel.access');

    expect($reading)->toBe(['state' => 'unread', 'model' => null, 'why' => $why, 'isFilamentUser' => false, 'usesTheTrait' => false, 'hidesTheHelper' => false, 'file' => null])
        ->and(PanelAccessInspector::asks($reading))->toBeFalse()
        ->and(PanelAccessInspector::modelOf('web'))->toBe([Member::class, null]);
})->with([
    'no provider' => [['auth.guards.backoffice' => ['driver' => 'session']], 'the guard backoffice names no provider'],
    'a provider that is not there' => [['auth.guards.backoffice.provider' => 'clerks'], 'the provider clerks of the guard backoffice is not in config/auth.php'],
    'the database driver' => [['auth.guards.backoffice.provider' => 'clerks', 'auth.providers.clerks' => ['driver' => 'database', 'table' => 'users']], 'the provider clerks of the guard backoffice is not an Eloquent one'],
    'no model class' => [['auth.guards.backoffice.provider' => 'clerks', 'auth.providers.clerks' => ['driver' => 'eloquent', 'model' => 'App\\Models\\Clerk']], 'the provider clerks of the guard backoffice names no model class'],
    'a class that is no model' => [['auth.guards.backoffice.provider' => 'clerks', 'auth.providers.clerks' => ['driver' => 'eloquent', 'model' => stdClass::class]], 'the provider clerks of the guard backoffice names no model class'],
]);

it('reads the model without a statement and without calling its method', function (): void {
    // This model's method throws when it is called, so a reading that called it would not come back.
    $this->usesModel(ThrowsWhenAsked::class);
    $this->member();

    $statements = 0;
    DB::listen(function () use (&$statements): void {
        $statements++;
    });

    $inspector = app(PanelAccessInspector::class);
    $first = $inspector->inspect(Filament::getPanel('front'), 'front-panel.access');
    $second = $inspector->inspect(Filament::getPanel('front'), 'front-panel.access');

    expect($statements)->toBe(0)
        ->and($first)->toBe($second)
        ->and($first['state'])->toBe('own')
        ->and($first['file'])->toEndWith('tests/Fixtures/PanelAccess/Shapes/ThrowsWhenAsked.php')
        ->and($first['model'])->toBe(ThrowsWhenAsked::class);

    // The listener does count once a statement is made, and the method does throw once it is called.
    ThrowsWhenAsked::query()->count();

    expect($statements)->toBe(1)
        ->and(fn () => (new ThrowsWhenAsked)->canAccessPanel(Filament::getPanel('front')))->toThrow(LogicException::class, 'canAccessPanel() was called.');
});

it('hands out one inspector for a request, and another for the next', function (): void {
    $first = app(PanelAccessInspector::class);

    expect(app(PanelAccessInspector::class))->toBe($first);

    app()->forgetScopedInstances();

    expect(app(PanelAccessInspector::class))->not->toBe($first);
});

it('keeps the reading of one guard apart from another\'s, also where neither has a model to read and both ask for one key', function (): void {
    config()->set(['auth.guards.web' => ['driver' => 'session'], 'auth.guards.backoffice' => ['driver' => 'session']]);

    $inspector = app(PanelAccessInspector::class);

    expect($inspector->inspect(Filament::getPanel('front'), 'shared.access')['why'])->toBe('the guard web names no provider')
        ->and($inspector->inspect(Filament::getPanel('back-desk'), 'shared.access')['why'])->toBe('the guard backoffice names no provider');
});
