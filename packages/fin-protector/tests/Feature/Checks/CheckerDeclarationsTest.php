<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use FinityLabs\FinProtector\Checks\Checker;
use FinityLabs\FinProtector\Checks\CheckFinding;
use FinityLabs\FinProtector\Enums\CheckLevel;
use FinityLabs\FinProtector\Enums\CheckType;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Generator\PolicyFacts;
use FinityLabs\FinProtector\Generator\PolicyPlan;
use FinityLabs\FinProtector\Generator\PolicyPlanner;
use FinityLabs\FinProtector\Generator\RegistrationPlanner;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\ColonKeys;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * What the registry collects, as findings of the check: the mistakes in
 * declarations and in the config, and the permissions claimed twice.
 *
 * Every test picks the findings of the type it is about and says nothing of
 * the rest of the list: the same trees leave other things open, and those
 * have tests of their own.
 */

/**
 * What the checker finds with the plans a run makes, or with the plans
 * given.
 *
 * @param  list<PolicyPlan>|null  $plans
 *
 * @return list<CheckFinding>
 */
function finProtectorFoundDeclarations(?array $plans = null): array
{
    $real = app(PolicyPlanner::class)->plan();

    return app(Checker::class)->found($plans ?? $real, app(RegistrationPlanner::class)->plan($real), []);
}

/**
 * The findings of one type, or of one type and one subject.
 *
 * @param  list<CheckFinding>  $found
 *
 * @return list<CheckFinding>
 */
function finProtectorFoundOf(array $found, CheckType $type, ?string $subject = null): array
{
    return array_values(array_filter(
        $found,
        static fn (CheckFinding $finding): bool => $finding->type === $type && ($subject === null || $finding->subject === $subject),
    ));
}

it('gives a mistake in the config as a warning on the entry as written, with the config named as the way out', function (): void {
    HostTree::make();
    config()->set('fin-protector.exclude', ['App\\Filament\\OldPage']);

    $found = finProtectorFoundOf(finProtectorFoundDeclarations(), CheckType::UnmatchedConfigEntry);

    expect($found)->toHaveCount(1)
        ->and($found[0]->level())->toBe(CheckLevel::Warning)
        ->and($found[0]->subject)->toBe('App\\Filament\\OldPage')
        ->and($found[0]->text)->toBe('the entry under exclude in config/fin-protector.php matches nothing')
        ->and($found[0]->wayOut)->toBe('remove the entry, or correct the name')
        ->and($found[0]->accepted)->toBeFalse()
        ->and([$found[0]->file, $found[0]->guard, $found[0]->model, $found[0]->method, $found[0]->roles])->toBe([null, null, null, null, null]);
});

it('makes one finding of two mistakes of one type on one class, with both named and the way out said once', function (): void {
    $tree = HostTree::make();
    $class = $tree->resource($tree->model('Models\\Post'));
    config()->set('fin-protector.overrides', [$class => ['colour' => 'red', 'size' => 'big']]);
    FinProtector::forget();

    $found = finProtectorFoundOf(finProtectorFoundDeclarations(), CheckType::UnknownArgument, $class);

    expect(finProtectorRegistryFindings($class))->toHaveCount(2)
        ->and($found)->toHaveCount(1)
        ->and($found[0]->text)->toBe(
            'its entry in config/fin-protector.php has a field the package does not know, colour; '
            .'its entry in config/fin-protector.php has a field the package does not know, size',
        )
        ->and($found[0]->wayOut)->toBe('remove the field from config/fin-protector.php');
});

it('keeps two mistakes of one type on two classes, and two types on one class, apart', function (): void {
    $tree = HostTree::make();
    $post = $tree->resource($tree->model('Models\\Post'));
    $page = $tree->resource($tree->model('Models\\Page'));
    config()->set('fin-protector.overrides', [$post => ['colour' => 'red', 'only' => ['publish']], $page => ['colour' => 'red']]);
    FinProtector::forget();

    $found = finProtectorFoundDeclarations();

    expect(finProtectorFoundOf($found, CheckType::UnknownArgument, $post))->toHaveCount(1)
        ->and(finProtectorFoundOf($found, CheckType::UnknownArgument, $page))->toHaveCount(1)
        ->and(finProtectorFoundOf($found, CheckType::UnknownAbility, $post))->toHaveCount(1);
});

it('names the panels of a mistake that was seen on more than one, and no panel where it was seen on one', function (): void {
    $tree = HostTree::make();
    $both = $tree->model('Models\\Post');
    $one = $tree->resource($tree->model('Models\\Page'));
    $shared = $tree->resource($both);
    $tree->resource($both, panel: 'counter');
    config()->set('fin-protector.overrides', [$shared => ['colour' => 'red'], $one => ['colour' => 'red']]);
    FinProtector::forget();

    $found = finProtectorFoundDeclarations();
    $onBoth = finProtectorFoundOf($found, CheckType::UnknownArgument, $shared);
    $onOne = finProtectorFoundOf($found, CheckType::UnknownArgument, $one);

    // The registry has it once per panel, in the panels' order: desk before counter.
    expect(array_column(finProtectorRegistryFindings($shared), 2))->toBe(['desk', 'counter'])
        ->and($onBoth)->toHaveCount(1)
        ->and($onBoth[0]->text)->toBe('its entry in config/fin-protector.php has a field the package does not know, colour (on panels counter, desk)')
        ->and($onOne)->toHaveCount(1)
        ->and($onOne[0]->text)->toBe('its entry in config/fin-protector.php has a field the package does not know, colour');
});

it('gives one key of two sources as an error on the key', function (): void {
    $tree = HostTree::make();
    $post = $tree->model('Models\\Post');
    $page = $tree->model('Models\\Page');
    $tree->resource($post, keys: ['view' => 'shared.view']);
    $tree->resource($page, keys: ['view' => 'shared.view']);

    $found = finProtectorFoundOf(finProtectorFoundDeclarations(), CheckType::SameKey);

    expect($found)->toHaveCount(1)
        ->and($found[0]->level())->toBe(CheckLevel::Error)
        ->and($found[0]->subject)->toBe('shared.view')
        ->and($found[0]->text)->toContain($post)->toContain($page)
        ->and($found[0]->wayOut)->toContain('overrides');
});

it('gives keys that differ only in case as one error, on the spelling that sorts first', function (): void {
    $tree = HostTree::make();
    $tree->resource($tree->model('Models\\Post'), keys: ['view' => 'ledger.view']);
    $tree->resource($tree->model('Models\\Page'), keys: ['view' => 'Ledger.View']);

    $found = finProtectorFoundOf(finProtectorFoundDeclarations(), CheckType::CaseOnly);

    // The registry has the spellings in the order it met them.
    expect(FinProtector::collisions()[0]->keys)->toBe(['ledger.view', 'Ledger.View'])
        ->and($found)->toHaveCount(1)
        ->and($found[0]->level())->toBe(CheckLevel::Error)
        ->and($found[0]->subject)->toBe('Ledger.View')
        ->and($found[0]->text)->toContain('ledger.view')->toContain('Ledger.View')
        ->and($found[0]->wayOut)->toContain('overrides');
});

it('gives a key that is an ability\'s name as an error on the key, with the model whose check it answers', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $tree->resource($model, add: ['publish']);
    config()->set('fin-protector.custom', ['publish' => []]);
    FinProtector::forget();

    $found = finProtectorFoundOf(finProtectorFoundDeclarations(), CheckType::AbilityName);

    expect($found)->toHaveCount(1)
        ->and($found[0]->level())->toBe(CheckLevel::Error)
        ->and($found[0]->subject)->toBe('publish')
        ->and($found[0]->text)->toContain($model)
        ->and($found[0]->wayOut)->toContain('rename the custom key');
});

it('leaves a policy class that is gone to the plan that says so, and warns of it where no plan does', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $class = $tree->resource($model);
    Gate::policy($model, $tree->root.'Policies\\LongGonePolicy');

    $alone = finProtectorFoundOf(finProtectorFoundDeclarations([]), CheckType::ClassFailed, $class);

    expect(finProtectorFoundOf(finProtectorFoundDeclarations(), CheckType::ClassFailed, $class))->toBe([])
        ->and($alone)->toHaveCount(1)
        ->and($alone[0]->level())->toBe(CheckLevel::Warning)
        ->and($alone[0]->text)->toContain('LongGonePolicy')
        ->and($alone[0]->wayOut)->toBe('mend the policy of its model');
});

it('leaves a policy that cannot be made to the plan that says so, and warns of it where no plan does', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $class = $tree->resource($model);
    $tree->policy('Policies\\PostPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\PostPolicy',
        "    public function __construct()\n    {\n        throw new \\RuntimeException('the ledger is closed');\n    }\n",
    ));
    Gate::policy($model, $tree->root.'Policies\\PostPolicy');

    $alone = finProtectorFoundOf(finProtectorFoundDeclarations([]), CheckType::ClassFailed, $class);

    expect(finProtectorFoundOf(finProtectorFoundDeclarations(), CheckType::ClassFailed, $class))->toBe([])
        ->and($alone)->toHaveCount(1)
        ->and($alone[0]->text)->toBe('policy could not be asked: the ledger is closed');
});

it('leaves an ability whose key is made of digits only to the plan that says it gets no method, and warns of it where no plan does', function (): void {
    $tree = HostTree::make();
    $class = $tree->resource($tree->model('Models\\Post'), keys: ['view' => '123']);

    $alone = finProtectorFoundOf(finProtectorFoundDeclarations([]), CheckType::UnsafeKey, $class);

    expect(finProtectorFoundOf(finProtectorFoundDeclarations(), CheckType::UnsafeKey, $class))->toBe([])
        ->and($alone)->toHaveCount(1)
        ->and($alone[0]->level())->toBe(CheckLevel::Warning)
        ->and($alone[0]->text)->toBe('the key of view, 123, is made of digits only, so it gets no row');
});

it('leaves an ability whose key came out empty to the plan that says it gets no method, and warns of it where no plan does', function (): void {
    $tree = HostTree::make();
    $class = $tree->resource($tree->model('Models\\Post'), only: ['view', 'delete']);
    // This builder of a host's gives the ability delete an empty key.
    config()->set('fin-protector.resolvers', ['keys' => ColonKeys::class]);
    FinProtector::forget();

    $alone = finProtectorFoundOf(finProtectorFoundDeclarations([]), CheckType::UnsafeKey, $class);

    expect(finProtectorFoundOf(finProtectorFoundDeclarations(), CheckType::UnsafeKey, $class))->toBe([])
        ->and($alone)->toHaveCount(1)
        ->and($alone[0]->text)->toBe('the key of delete came out empty, so it gets no row');
});

it('warns of a page whose key is made of digits only, with and without plans', function (): void {
    $tree = HostTree::make();
    $tree->resource($tree->model('Models\\Post'), keys: ['view' => '123']);
    $page = $tree->root.'Filament\\Pages\\Ledger';
    $tree->file('app/Filament/Pages/Ledger.php', "<?php\n\nnamespace {$tree->root}Filament\\Pages;\n\nclass Ledger extends \\Filament\\Pages\\Page {}\n");
    Filament::getPanel('desk')->pages([$page]);
    config()->set('fin-protector.overrides', [...config('fin-protector.overrides'), $page => ['keys' => ['view' => '123']]]);
    FinProtector::forget();

    expect(finProtectorFoundOf(finProtectorFoundDeclarations(), CheckType::UnsafeKey, $page))->toHaveCount(1)
        ->and(finProtectorFoundOf(finProtectorFoundDeclarations([]), CheckType::UnsafeKey, $page))->toHaveCount(1);
});

it('leaves a sighting out only where the plan of that very model carries that very fact', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $class = $tree->resource($model, keys: ['view' => '123']);
    Gate::policy($model, $tree->root.'Policies\\LongGonePolicy');

    $left = static function (string $model, ?PolicyFacts $facts): array {
        $found = finProtectorFoundDeclarations([new PolicyPlan($model, PlanAction::Skip, facts: $facts)]);

        return [count(finProtectorFoundOf($found, CheckType::ClassFailed)), count(finProtectorFoundOf($found, CheckType::UnsafeKey))];
    };

    expect(array_column(finProtectorRegistryFindings($class), 0))->toEqualCanonicalizing([FindingType::ClassFailed, FindingType::UnsafeKey])
        ->and($left($model, new PolicyFacts(gone: true)))->toBe([0, 1])
        ->and($left($model, new PolicyFacts(notMade: 'boom')))->toBe([0, 1])
        ->and($left($model, new PolicyFacts(noMethod: ['view' => 'no-key'])))->toBe([1, 0])
        // In another case and with a leading backslash it is the same model.
        ->and($left('\\'.strtoupper($model), new PolicyFacts(gone: true, noMethod: ['view' => 'no-key'])))->toBe([0, 0])
        ->and($left($model, new PolicyFacts(noMethod: ['update' => 'no-key'])))->toBe([1, 1])
        ->and($left($model, new PolicyFacts))->toBe([1, 1])
        ->and($left($model, null))->toBe([1, 1])
        ->and($left($tree->root.'Models\\Page', new PolicyFacts(gone: true, noMethod: ['view' => 'no-key'])))->toBe([1, 1]);
});

it('keeps what else could not be asked of a resource whose policy is gone', function (): void {
    $tree = HostTree::make();
    $model = $tree->model('Models\\Post');
    $class = $tree->root.'Filament\\Resources\\PostResource';
    $tree->file('app/Filament/Resources/PostResource.php', "<?php\n\nnamespace {$tree->root}Filament\\Resources;\n\nclass PostResource extends \\Filament\\Resources\\Resource\n{\n    protected static ?string \$model = \\{$model}::class;\n\n    public static function getWidgets(): array\n    {\n        throw new \\RuntimeException('no widgets today');\n    }\n}\n");
    Filament::getPanel('desk')->resources([$class]);
    Gate::policy($model, $tree->root.'Policies\\LongGonePolicy');
    FinProtector::forget();

    $found = finProtectorFoundOf(finProtectorFoundDeclarations(), CheckType::ClassFailed, $class);

    expect($found)->toHaveCount(1)
        ->and($found[0]->text)->toBe('getWidgets could not be asked, so not all its widgets were checked: no widgets today');
});

it('warns of a key that holds a character no permission name can hold, on the key', function (): void {
    HostTree::make();
    config()->set('fin-protector.custom', ['ledger|close' => []]);
    FinProtector::forget();

    $found = finProtectorFoundOf(finProtectorFoundDeclarations(), CheckType::UnsafeKey);

    expect($found)->toHaveCount(1)
        ->and($found[0]->level())->toBe(CheckLevel::Warning)
        ->and($found[0]->subject)->toBe('ledger|close')
        ->and($found[0]->wayOut)->toContain('rename the custom key');
});

it('gives errors and warnings only, and sends no statement', function (): void {
    $tree = HostTree::make();
    $tree->resource($tree->model('Models\\Post'), keys: ['view' => 'shared.view']);
    $tree->resource($tree->model('Models\\Page'), keys: ['view' => 'shared.view']);
    config()->set('fin-protector.exclude', ['App\\Filament\\OldPage']);
    FinProtector::forget();

    $plans = app(PolicyPlanner::class)->plan();
    $registration = app(RegistrationPlanner::class)->plan($plans);
    $statements = 0;

    // The registry reads again inside the call, so its own reading is counted too.
    FinProtector::forget();
    DB::listen(function () use (&$statements): void {
        $statements++;
    });

    $found = app(Checker::class)->found($plans, $registration, []);
    $levels = array_unique(array_map(static fn (CheckFinding $finding): string => $finding->level()->value, $found));
    sort($levels);

    expect($found)->each->toBeInstanceOf(CheckFinding::class)
        ->and($levels)->toBe(['error', 'warning'])
        ->and($statements)->toBe(0);
});
