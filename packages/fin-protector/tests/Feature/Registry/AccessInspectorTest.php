<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\Widget;
use FinityLabs\FinProtector\Data\AccessReport;
use FinityLabs\FinProtector\Data\EntityEntry;
use FinityLabs\FinProtector\Enums\AccessState;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Registry\AccessInspector;
use FinityLabs\FinProtector\Registry\KeyResolver;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Shapes;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;

/**
 * A page written to a file by the test, for what the formatter would write
 * another way, and for a page whose file is gone once it is loaded.
 *
 * @template TReturn
 *
 * @param  callable(class-string): TReturn  $read  what is asked of the page while it is there
 *
 * @return TReturn
 */
function finProtectorWrittenPage(string $body, callable $read, bool $isGone = false): mixed
{
    $name = 'WrittenPage'.bin2hex(random_bytes(4));
    $bare = (string) tempnam(sys_get_temp_dir(), 'page');
    $file = $bare.'.php';

    try {
        file_put_contents($file, "<?php\n\nnamespace Written\\Pages;\n\nuse Filament\\Pages\\Page;\nuse FinityLabs\\FinProtector\\Concerns\\RequiresPermission;\n\nclass {$name} extends Page\n{\n{$body}\n}\n");

        require $file;

        if ($isGone) {
            unlink($file);
        }

        return $read('Written\\Pages\\'.$name);
    } finally {
        foreach ([$file, $bare] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}

/**
 * The registry's entries with these on the staff panel. Naming a class under
 * overrides lists it.
 *
 * @param  list<class-string<Page>>  $pages
 * @param  list<class-string<Widget>>  $widgets
 * @param  array<class-string, array<string, mixed>>  $overrides
 */
function finProtectorListShapes(array $pages, array $widgets = [], array $overrides = []): void
{
    Filament::getPanel('staff')->pages($pages)->widgets($widgets);
    config()->set('fin-protector.overrides', [...array_fill_keys([...$pages, ...$widgets], []), ...$overrides]);
}

it('tells who a page or a widget asks', function (string $class, AccessState $state, ?string $writtenBy = null): void {
    $report = (new AccessInspector)->inspect($class, app(KeyResolver::class)->key($class));
    $isWidget = is_subclass_of($class, Widget::class);

    expect($report)->toEqual(new AccessReport(
        state: $state,
        usesTrait: method_exists($class, 'bootRequiresPermission'),
        method: $isWidget ? 'canView' : 'canAccess',
        class: $writtenBy ?? $class,
    ));
})->with([
    // The permission is asked for.
    'the trait alone' => [Shapes\TraitAlone::class, AccessState::Checked],
    'a child of a class with the trait' => [Shapes\ChildOfTrait::class, AccessState::Checked, Shapes\TraitAlone::class],
    'static::' => [Shapes\ByStatic::class, AccessState::Checked],
    'a child of a class that asks by static::' => [Shapes\ChildOfByStatic::class, AccessState::Checked, Shapes\ByStatic::class],
    'self::' => [Shapes\BySelf::class, AccessState::Checked],
    'the class\'s own name' => [Shapes\ByOwnName::class, AccessState::Checked],
    '$this->' => [Shapes\ByThis::class, AccessState::Checked],
    'in capitals' => [Shapes\InCapitals::class, AccessState::Checked],
    'the key handed to can()' => [Shapes\ByKey::class, AccessState::Checked],
    'the ability behind its label' => [Shapes\ByLabel::class, AccessState::Checked],
    'the key of the ability behind its label' => [Shapes\KeyByLabel::class, AccessState::Checked],
    'the ability in a constant of the class' => [Shapes\ByConstant::class, AccessState::Checked],
    'the ability in a constant a child can change' => [Shapes\ByStaticConstant::class, AccessState::Checked],
    'the trait\'s method under another name' => [Shapes\UnderAnotherName::class, AccessState::Checked],
    'parent:: of a class with the trait' => [Shapes\ByParent::class, AccessState::Checked],
    'parent:: of a class whose own method asks' => [Shapes\ByParentThatAsks::class, AccessState::Checked],
    'the parent\'s helper, which is the trait\'s' => [Shapes\ByParentsHelper::class, AccessState::Checked],
    'the key written out, with no trait' => [Shapes\ByText::class, AccessState::Checked],
    'in an arrow function' => [Shapes\InArrowFunction::class, AccessState::Checked],
    'in another trait' => [Shapes\ByOtherTrait::class, AccessState::Checked],
    'the trait in front of another trait\'s rule' => [Shapes\TraitWins::class, AccessState::Checked],
    'the trait in the child of a class with a rule' => [Shapes\TraitOverRule::class, AccessState::Checked],
    'the trait on a widget of Filament\'s' => [Shapes\ClosedAccount::class, AccessState::Checked],

    // Known limits. These read as asking, and do not ask or throw the answer away.
    'a limit: a variable' => [Shapes\ByVariable::class, AccessState::Checked],
    'a limit: a sum of texts' => [Shapes\SumOfTexts::class, AccessState::Checked],
    'a limit: a spread' => [Shapes\BySpread::class, AccessState::Checked],
    'a limit: another class\'s constant' => [Shapes\ConstantElsewhere::class, AccessState::Checked],
    'a limit: the answer turned round' => [Shapes\TurnedRound::class, AccessState::Checked],
    'a limit: or true' => [Shapes\OrTrue::class, AccessState::Checked],

    // A check of its own that does not name the key.
    'a rule in the class' => [Shapes\HasRule::class, AccessState::OwnRule],
    'a rule in a parent' => [Shapes\ChildOfRule::class, AccessState::OwnRule, Shapes\HasRule::class],
    'the parent\'s rule handed on' => [Shapes\HandsRuleOn::class, AccessState::OwnRule],
    'the parent\'s rule and one more' => [Shapes\AddsToRule::class, AccessState::OwnRule],
    'a rule beside Filament\'s own yes' => [Shapes\AddsToOpen::class, AccessState::OwnRule],
    'a rule in another trait' => [Shapes\RuleInTrait::class, AccessState::OwnRule],
    'a method called hasPermission() that is not the trait\'s' => [Shapes\ByOtherHelper::class, AccessState::OwnRule],
    'a limit: the key in a constant' => [Shapes\KeyInConstant::class, AccessState::OwnRule],
    'a widget\'s own canView()' => [Shapes\WidgetWithRule::class, AccessState::OwnRule],

    // The trait is there, and what stands in its place asks nothing of it.
    'a rule beside the trait' => [Shapes\Forgets::class, AccessState::TraitReplaced],
    'a child\'s rule over its parent\'s trait' => [Shapes\OverParentsTrait::class, AccessState::TraitReplaced],
    'the same on a widget' => [Shapes\WidgetOverParentsTrait::class, AccessState::TraitReplaced],
    'another trait\'s rule in front of the trait' => [Shapes\TraitLoses::class, AccessState::TraitReplaced],
    'another ability' => [Shapes\OnlyExport::class, AccessState::TraitReplaced],
    'another ability after a comment and a line break' => [Shapes\OnlyExportOnItsOwnLine::class, AccessState::TraitReplaced],
    'another ability behind its label' => [Shapes\OnlyExportByLabel::class, AccessState::TraitReplaced],
    'the key of another ability' => [Shapes\OnlyExportKey::class, AccessState::TraitReplaced],
    'the key of another ability behind its label' => [Shapes\OnlyExportKeyByLabel::class, AccessState::TraitReplaced],
    'another ability in a constant of the class' => [Shapes\OnlyExportByConstant::class, AccessState::TraitReplaced],
    'another page\'s key' => [Shapes\AnotherPagesKey::class, AccessState::TraitReplaced],
    'its parent\'s key, asked for by the parent\'s name' => [Shapes\ChildOfByOwnName::class, AccessState::TraitReplaced, Shapes\ByOwnName::class],
    'a helper of its own that the parent\'s method now asks' => [Shapes\ChildWithOwnHelper::class, AccessState::TraitReplaced, Shapes\ByStatic::class],
    'a constant of its own that makes the parent\'s method ask for another ability' => [Shapes\ChildWithOwnConstant::class, AccessState::TraitReplaced, Shapes\ByStaticConstant::class],
    'the parent\'s hasPermission(), which is not the trait\'s' => [Shapes\ByParentsOtherHelper::class, AccessState::TraitReplaced],
    'the question in a comment only' => [Shapes\OnlyInComment::class, AccessState::TraitReplaced],
    'a limit: the question in a helper of its own' => [Shapes\InHelper::class, AccessState::TraitReplaced],
    'yes to everybody beside the trait' => [Shapes\YesBesideTrait::class, AccessState::TraitReplaced],
    'Filament\'s yes handed on beside the trait' => [Shapes\HandsOpenOnBesideTrait::class, AccessState::TraitReplaced],

    // Nobody checks anything.
    'nothing written' => [Shapes\NothingWritten::class, AccessState::Open, Page::class],
    'yes to everybody' => [Shapes\SaysYes::class, AccessState::Open],
    'Filament\'s yes handed on' => [Shapes\HandsOpenOn::class, AccessState::Open],
    'a widget of Filament\'s that asks who is signed in' => [AccountWidget::class, AccessState::Open],
    'a limit: a check in mount()' => [Shapes\InMount::class, AccessState::Open, Page::class],
    'a widget with a canAccess(), which nobody asks' => [Shapes\WidgetWithAccess::class, AccessState::Open, Widget::class],
]);

it('reads what a formatter would write another way', function (string $body, AccessState $state): void {
    expect(finProtectorWrittenPage($body, fn (string $class): AccessState => (new AccessInspector)->inspect($class, 'written.view')->state))->toBe($state);
})->with([
    'another ability in double quotes' => ["    use RequiresPermission;\n    public static function canAccess(): bool { return static::hasPermission(\"export\"); }", AccessState::TraitReplaced],
    'the key of another ability in double quotes' => ["    use RequiresPermission;\n    public static function canAccess(): bool { return auth()->user()->can(static::permissionKey(\"export\")); }", AccessState::TraitReplaced],
    'view in double quotes, with a comma after it' => ["    use RequiresPermission;\n    public static function canAccess(): bool { return static::hasPermission(\"view\",); }", AccessState::Checked],
    'the key in double quotes' => ['    public static function canAccess(): bool { return auth()->user()->can("written.view"); }', AccessState::Checked],
    'a neighbour on the same line that asks' => ["    use RequiresPermission;\n    public static function other(): bool { return static::hasPermission(); } public static function canAccess(): bool { return auth()->check(); } public static function another(): bool { return static::hasPermission(); }", AccessState::TraitReplaced],
    'yes in capitals' => ['    public static function canAccess(): bool { return TRUE; }', AccessState::Open],
    'a parent asked for something that is not its canAccess()' => ["    public static function canAccess(): bool { return parent::isDiscovered(parent::canAccess()); }\n    public static function isDiscovered(mixed \$rule = null): bool { return false; }", AccessState::OwnRule],
]);

it('calls two of the four answers unchecked', function (): void {
    $unchecked = array_filter(AccessState::cases(), static fn (AccessState $state): bool => (new AccessReport($state, false, 'canAccess', Page::class))->isUnchecked());

    expect(AccessState::cases())->toHaveCount(4)
        ->and(array_values($unchecked))->toBe([AccessState::TraitReplaced, AccessState::Open]);
});

it('gives every page and widget of the registry its report, and no resource', function (): void {
    finProtectorListShapes([Shapes\TraitAlone::class, Shapes\HasRule::class, Shapes\Forgets::class, Shapes\NothingWritten::class], [Shapes\WidgetWithRule::class]);

    $inspector = new AccessInspector;

    foreach (FinProtector::entities() as $entry) {
        $expected = $entry->entity->type === EntityType::Resource ? null : $inspector->inspect($entry->entity->class, $entry->keys['view'] ?? null);

        expect($entry->access)->toEqual($expected, $entry->entity->class);
    }

    expect(finProtectorEntry(Shapes\TraitAlone::class, 'staff')->access->state)->toBe(AccessState::Checked)
        ->and(finProtectorEntry(Shapes\HasRule::class, 'staff')->access->state)->toBe(AccessState::OwnRule)
        ->and(finProtectorEntry(Shapes\Forgets::class, 'staff')->access->state)->toBe(AccessState::TraitReplaced)
        ->and(finProtectorEntry(Shapes\NothingWritten::class, 'staff')->access->state)->toBe(AccessState::Open)
        ->and(finProtectorEntry(Shapes\WidgetWithRule::class, 'staff')->access->state)->toBe(AccessState::OwnRule)
        ->and(finProtectorEntry(PostResource::class, 'admin')->access)->toBeNull();
});

it('gives no report and reads no source where the registry was built without policies', function (): void {
    // A page whose file is gone tells whether anybody looked for it.
    finProtectorWrittenPage('    public static function canAccess(): bool { return auth()->id() === 1; }', function (string $class): void {
        finProtectorListShapes([Shapes\TraitAlone::class, Shapes\HasRule::class, $class], [Shapes\WidgetWithRule::class]);

        $quiet = app()->make(PermissionRegistry::class, ['inspectsPolicies' => false]);
        $withReport = array_filter($quiet->entities(), static fn (EntityEntry $entry): bool => $entry->access !== null);

        expect(array_map(static fn (EntityEntry $entry): string => $entry->entity->class, $quiet->entities()))->toContain(Shapes\TraitAlone::class, Shapes\HasRule::class, Shapes\WidgetWithRule::class, $class)
            ->and($withReport)->toBe([])
            ->and(array_column($quiet->findings(), 'subject'))->not->toContain($class)
            ->and(finProtectorRegistryFindings($class))->toHaveCount(1);
    }, isGone: true);
});

it('reads a page by the key its own entry has', function (string $class, array $override, AccessState $state, ?string $key): void {
    finProtectorListShapes([$class], overrides: [$class => $override]);

    $entry = finProtectorEntry($class, 'staff');

    expect($entry->keys['view'] ?? null)->toBe($key)
        ->and($entry->access->state)->toBe($state);
})->with([
    'pinned on the class, and named' => [Shapes\ByPinnedText::class, [], AccessState::Checked, 'monthly.view'],
    'pinned to another one in the config' => [Shapes\ByPinnedText::class, ['key' => 'yearly'], AccessState::OwnRule, 'yearly.view'],
    'an exact one, and named' => [Shapes\ByPinnedText::class, ['keys' => ['view' => 'monthly.view']], AccessState::Checked, 'monthly.view'],
    'an exact one, and another named' => [Shapes\ByText::class, ['keys' => ['view' => 'open the page']], AccessState::OwnRule, 'open the page'],
    'one that can be no permission, with a rule' => [Shapes\HasRule::class, ['keys' => ['view' => '2024']], AccessState::OwnRule, null],
    'one that can be no permission, with the trait' => [Shapes\TraitAlone::class, ['keys' => ['view' => '2024']], AccessState::Checked, null],
]);

it('gives a page whose file is gone no report, says so, and keeps its entry', function (string $body): void {
    finProtectorWrittenPage($body, function (string $class): void {
        finProtectorListShapes([$class, Shapes\HasRule::class]);

        $entry = finProtectorEntry($class, 'staff');

        expect($entry->access)->toBeNull()
            ->and($entry->keys)->toHaveKey('view')
            ->and(finProtectorEntry(Shapes\HasRule::class, 'staff')->access->state)->toBe(AccessState::OwnRule)
            ->and(finProtectorRegistryFindings($class))->toBe([
                [FindingType::ClassFailed, ['method' => 'canAccess', 'message' => 'its source cannot be read'], 'staff'],
            ]);
    }, isGone: true);
})->with([
    'with a rule' => ['    public static function canAccess(): bool { return auth()->id() === 1; }'],
    'with the trait beside it' => ["    use RequiresPermission;\n    public static function canAccess(): bool { return static::hasPermission(); }"],
]);

it('needs no file for a page whose check is the trait\'s or Filament\'s', function (string $body, AccessState $state): void {
    expect(finProtectorWrittenPage($body, fn (string $class): AccessState => (new AccessInspector)->inspect($class, 'written.view')->state, isGone: true))->toBe($state);
})->with([
    'the trait\'s' => ['    use RequiresPermission;', AccessState::Checked],
    'Filament\'s' => ['', AccessState::Open],
]);
