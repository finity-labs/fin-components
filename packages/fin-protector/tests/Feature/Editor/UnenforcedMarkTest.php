<?php

declare(strict_types=1);

use Acme\Audit\Pages\Timeline;
use Acme\Audit\Widgets\EntryCount;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\PanelRegistry;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Infolists\Components\PermissionsEntry;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Resources\Roles\Pages\ViewRole;
use FinityLabs\FinProtector\Tests\Fixtures\Clusters\Settings\Pages\GeneralSettings;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\EditRoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\CounterPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\DeskPanelProvider;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\Pages\Reports;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\OnPages;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\Resources\ThingsResource;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Host;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Pages;
use FinityLabs\FinProtector\Tests\Fixtures\PageTrait\States\Widgets;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\NoViewDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;
use FinityLabs\FinProtector\Tests\Fixtures\Roles\OpenRolePolicy;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use FinityLabs\FinProtector\Tests\Fixtures\Widgets\RevenueChart;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/**
 * The mark on the row of a page or a widget whose permission nothing asks
 * for. The host is the one the check's findings are tested on, put beside
 * the panels of this harness, so the two answers are read from one app.
 */
afterEach(function (): void {
    HostTree::removeAll();
});

/**
 * Every state a page or a widget can be in, on the panels desk and counter,
 * and a custom permission.
 */
function finProtectorMarkHost(): HostTree
{
    config()->set('auth.guards.counter', ['driver' => 'session', 'provider' => 'users']);
    config()->set('fin-protector.custom', ['ledger.export' => ['label' => 'Export the ledger']]);

    // Their providers would put them on an app that starts. This one runs already.
    foreach ([DeskPanelProvider::class, CounterPanelProvider::class] as $provider) {
        app(PanelRegistry::class)->register((new $provider(app()))->panel(Panel::make()));
    }

    // The two are put on after the test base said of its panels that they ask for nothing, so it is said of them here.
    config()->set('fin-protector.panels', [...config('fin-protector.panels'), 'desk' => ['access' => false], 'counter' => ['access' => false]]);

    return Host::every();
}

/**
 * The rows the editor draws, on every guard, each as [class, mark, row]. A
 * class on two panels has two. A row without a class has its label there. A
 * widget whose box stands in the row of its page or its resource is in the
 * list by its class too, with the mark under that box.
 *
 * @return list<array{0: string, 1: string|null, 2: array<string, mixed>}>
 */
function finProtectorMarkRows(bool $withDetail = false): array
{
    $rows = $widgets = [];

    foreach (FinProtector::entities() as $entry) {
        if ($entry->entity->type === EntityType::Widget) {
            $widgets += array_fill_keys($entry->keys, $entry->entity->class);
        }
    }

    foreach (array_unique(array_map(fn (Panel $panel): string => (string) $panel->getAuthGuard(), Filament::getPanels())) as $guard) {
        $tree = app(PermissionTree::class)->for($guard, [], $withDetail);

        foreach ($tree['sections'] as $section) {
            foreach ($section['groups'] as $group) {
                foreach ($group['rows'] as $row) {
                    $rows[] = [$row['class'] ?? $row['label'], $row['mark'] ?? null, $row];

                    foreach (array_slice($row['boxes'], $row['widgets']['from'] ?? count($row['boxes']), null, true) as $index => $cell) {
                        $rows[] = [$widgets[$tree['keys'][$cell[0]]], $row['notes'][$index]['mark'] ?? null, ['boxes' => [$cell]]];
                    }
                }
            }
        }
    }

    return $rows;
}

/**
 * The marks of one class's rows.
 *
 * @return list<string|null>
 */
function finProtectorMarksOf(string $class): array
{
    return array_column(array_filter(finProtectorMarkRows(), fn (array $row): bool => $row[0] === $class), 1);
}

/**
 * The classes with a row that carries the mark, each once.
 *
 * @return list<string>
 */
function finProtectorMarked(): array
{
    $marked = array_unique(array_column(array_filter(finProtectorMarkRows(), fn (array $row): bool => $row[1] === 'unenforced'), 0));
    sort($marked);

    return $marked;
}

/**
 * The classes the check names as open to everybody, and as having the trait
 * with nothing that asks it, each once. Without the ones that are accepted.
 *
 * @return list<string>
 */
function finProtectorMarkNamedByCheck(): array
{
    app(PermissionRegistry::class)->forget();

    $findings = json_decode(finProtectorCheck(['--json' => true])[2], true, flags: JSON_THROW_ON_ERROR)['findings'];
    $named = array_unique(array_column(array_filter($findings, fn (array $finding): bool => ! $finding['accepted'] && in_array($finding['type'], ['not-enforced', 'trait-not-called'], true)), 'subject'));
    sort($named);

    return $named;
}

it('marks the rows of the pages and widgets the check names, no more and no fewer', function (): void {
    finProtectorMarkHost();

    // The first four are this harness's own, on its panels admin and staff.
    $expected = [
        Reports::class,
        GeneralSettings::class,
        RevenueChart::class,
        PostStats::class,
        Pages\ListedOpen::class,
        Pages\ListedYes::class,
        Pages\InheritsYes::class,
        Pages\InHubListed::class,
        Pages\Forgot::class,
        Timeline::class,
        Widgets\ListedStats::class,
        Widgets\YesStats::class,
        Widgets\StatsWithAccess::class,
        EntryCount::class,
    ];
    sort($expected);

    $drawn = array_column(finProtectorMarkRows(), 0);
    $named = finProtectorMarkNamedByCheck();

    expect(finProtectorMarked())->toBe($expected)
        ->and(array_values(array_intersect($named, $drawn)))->toBe($expected)
        // The one class the check names that has no row: it is left out of the editor.
        ->and(array_values(array_diff($named, $drawn)))->toBe([Pages\LeftOutForgot::class])
        // A class on two panels has the mark on both.
        ->and(finProtectorMarksOf(Pages\ListedOpen::class))->toBe(['unenforced', 'unenforced'])
        ->and(finProtectorMarksOf(Pages\Forgot::class))->toBe(['unenforced', 'unenforced'])
        ->and(finProtectorMarksOf(Widgets\ListedStats::class))->toBe(['unenforced', 'unenforced']);
});

it('marks the first box of a widget in another row that has no View, as only a discovery class of the app\'s can leave it', function (): void {
    finProtectorMarkHost();
    config()->set('fin-protector.resolvers', ['discovery' => NoViewDiscovery::class]);
    Filament::getPanel('desk')->pages([OnPages\Pages\SalesPage::class]);
    FinProtector::forget();

    $sales = array_values(array_filter(finProtectorMarkRows(), fn (array $row): bool => $row[0] === OnPages\Pages\SalesPage::class))[0][2];

    // Its own two, Totals, and the one box Top customers has left.
    expect($sales['boxes'])->toHaveCount(4)
        ->and($sales['notes'])->toBe([3 => ['description' => 'The ten that bought most', 'mark' => 'unenforced']])
        ->and(finProtectorMarkNamedByCheck())->toContain(OnPages\Widgets\TopCustomers::class);
});

it('puts no such mark where something asks: the permission itself, or a rule of its own', function (): void {
    finProtectorMarkHost();

    expect(finProtectorMarksOf(Pages\Closed::class))->toBe([null, null])
        ->and(finProtectorMarksOf(Pages\AsksIt::class))->toBe([null])
        ->and(finProtectorMarksOf(Pages\ListedByKey::class))->toBe([null])
        ->and(finProtectorMarksOf(Widgets\ClosedStats::class))->toBe([null])
        // The trait asks there, for a key that can be no permission. The box says so itself.
        ->and(finProtectorMarksOf(Pages\DigitKey::class))->toBe([null])
        ->and(finProtectorMarksOf(Pages\ListedRule::class))->toBe([null, null])
        ->and(finProtectorMarksOf(Widgets\RuleStats::class))->toBe([null])
        // A resource is asked for by its policy, and a custom permission by the app's own code.
        ->and(finProtectorMarksOf(ThingsResource::class))->not->toBeEmpty()
        ->and(finProtectorMarksOf(ThingsResource::class))->not->toContain('unenforced')
        ->and(array_unique(finProtectorMarksOf('Export the ledger')))->toBe([null]);
});

it('puts no such mark on a page whose own method cannot be read, which nobody knows to be open', function (): void {
    $tree = finProtectorMarkHost();
    $class = $tree->root.'Filament\\Pages\\Encoded';
    $tree->file('app/Filament/Pages/Encoded.php', "<?php\n\nnamespace {$tree->root}Filament\\Pages;\n\nclass Encoded extends \\".Page::class."\n{\n    public static function canAccess(): bool\n    {\n        return true;\n    }\n}\n");

    // The class is loaded and its file is gone, as with a file the server can run and PHP cannot read as text.
    expect(class_exists($class))->toBeTrue();
    unlink($tree->path('app/Filament/Pages/Encoded.php'));

    config()->set('fin-protector.overrides', [...config('fin-protector.overrides'), $class => []]);
    Filament::getPanel('desk')->pages([$class]);
    FinProtector::forget();

    expect(finProtectorMarksOf($class))->toBe([null]);
});

it('keeps the mark on a page that is accepted in the config, because its box decides nothing all the same', function (): void {
    finProtectorMarkHost();
    config()->set('fin-protector.check.accept', ['not-enforced' => [Pages\ListedOpen::class], 'trait-not-called' => [Pages\Forgot::class]]);

    // The check has no more to say of the two.
    expect(array_intersect([Pages\ListedOpen::class, Pages\Forgot::class], finProtectorMarkNamedByCheck()))->toBe([])
        ->and(finProtectorMarksOf(Pages\ListedOpen::class))->toBe(['unenforced', 'unenforced'])
        ->and(finProtectorMarksOf(Pages\Forgot::class))->toBe(['unenforced', 'unenforced']);
});

it('sends the row its mark and nothing else of what was read of the page', function (bool $withDetail): void {
    finProtectorMarkHost();

    $fields = [];

    foreach (finProtectorMarkRows($withDetail) as [$class, , $row]) {
        // Which other panel draws the box as well is another line's to say.
        $fields[$class][] = implode(' ', array_diff(array_keys($row), ['shared']));
    }

    expect($fields[Pages\InheritsYes::class])->toBe(['label type boxes class mark'])
        ->and($fields[Pages\Forgot::class])->toBe(['label type boxes class mark', 'label type boxes class mark'])
        ->and($fields[Widgets\YesStats::class])->toBe(['label type boxes class mark'])
        ->and($fields[Pages\ListedRule::class])->toBe(['label type boxes class', 'label type boxes class']);

    $sent = json_encode(array_map(fn (string $guard): array => app(PermissionTree::class)->for($guard, [], $withDetail), ['web', 'counter']), JSON_THROW_ON_ERROR);

    // Who wrote the method in force, its name, and the state it was read as.
    expect($sent)->toContain('InheritsYes')
        ->not->toContain('SaysYes')
        ->not->toContain('canAccess')
        ->not->toContain('canView')
        ->not->toContain('trait-replaced')
        ->not->toContain('own-rule');
})->with(['with the developer\'s detail' => true, 'without it' => false]);

it('has the mark on the edit page and on the read-only view page, with debug on and off', function (bool $debug): void {
    config()->set('app.debug', $debug);
    Gate::policy(Role::class, OpenRolePolicy::class);
    $this->usesPanel('roles', User::create(['name' => 'Admin', 'email' => 'admin@example.com']));
    $role = Role::create(['name' => 'editor', 'guard_name' => 'web']);

    $edit = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])->assertOk();
    $trees = [[$edit->instance()->form->getFlatFields()['permissions']->getTree(), $edit->html()]];

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $view = Livewire::test(ViewRole::class, ['record' => $role->getKey()])->assertOk();
    $entries = array_values(array_filter($view->instance()->getSchema('infolist')->getFlatComponents(withHidden: true), fn (object $component): bool => $component instanceof PermissionsEntry));
    $trees[] = [$entries[0]->getTree(), $view->html()];

    foreach ($trees as [$tree, $html]) {
        $marks = [];

        foreach ($tree['sections'] as $section) {
            foreach ($section['groups'] as $group) {
                foreach ($group['rows'] as $row) {
                    $marks[$row['class'] ?? $row['label']] = $row['mark'] ?? null;

                    // The widget of Posts stands in the row of Posts, and its mark under its box.
                    foreach (array_slice($row['boxes'], $row['widgets']['from'] ?? count($row['boxes']), null, true) as $index => $cell) {
                        $marks[$tree['labels'][$cell[1]]] = $row['notes'][$index]['mark'] ?? null;
                    }
                }
            }
        }

        $drawn = finProtectorTemplate($html, 'mark-unenforced');
        $like = finProtectorTemplate($html, 'mark-none');

        expect($marks[Reports::class])->toBe('unenforced')
            ->and($marks['Post statistics'])->toBe('unenforced')
            ->and($marks['Export media'])->toBeNull()
            // One template for it. The badge has the two words, and the sentence is in its tooltip and read aloud.
            ->and(substr_count($html, '<template x-ref="mark-unenforced">'))->toBe(1)
            ->and(trim((string) preg_replace('/\s+/', ' ', strip_tags($drawn))))->toBe('Not enforced Nothing checks this permission, so this box decides nothing yet.')
            ->and($drawn)->toContain('data-fin-protector-mark="unenforced"')
            ->and($drawn)->toContain('<span class="fi-sr-only">Nothing checks this permission, so this box decides nothing yet.</span>')
            ->and($drawn)->toContain('fi-color-warning')
            // Drawn as "No policy" is, in the same colour: but for its name and its words the two are one.
            ->and(str_replace(
                ['mark="unenforced"', 'Not enforced', 'Nothing checks this permission, so this box decides nothing yet.'],
                ['mark="none"', 'No policy', 'The model has no policy, so these boxes decide nothing yet.'],
                $drawn,
            ))->toBe($like);
    }
})->with([true, false]);
