<?php

use Composer\Autoload\ClassLoader;
use Filament\Facades\Filament;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Data\EntityEntry;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Enums\TreeLayout;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Generator\PolicyPlan;
use FinityLabs\FinProtector\Generator\PolicyPlanner;
use FinityLabs\FinProtector\Generator\PolicyTargets;
use FinityLabs\FinProtector\Registry\PackageLocator;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Roles\PermissionRows;
use FinityLabs\FinProtector\Tests\AccessTestCase;
use FinityLabs\FinProtector\Tests\AlikePanelsTestCase;
use FinityLabs\FinProtector\Tests\EditorTestCase;
use FinityLabs\FinProtector\Tests\Fixtures\Editor\Pages\EditRoleForm;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\PanelAccess\Member;
use FinityLabs\FinProtector\Tests\GeneratorTestCase;
use FinityLabs\FinProtector\Tests\HttpTestCase;
use FinityLabs\FinProtector\Tests\OneGuardTestCase;
use FinityLabs\FinProtector\Tests\OptionsTestCase;
use FinityLabs\FinProtector\Tests\PanelAccessTestCase;
use FinityLabs\FinProtector\Tests\PlacesTestCase;
use FinityLabs\FinProtector\Tests\RolesTestCase;
use FinityLabs\FinProtector\Tests\SelectTestCase;
use FinityLabs\FinProtector\Tests\TeamsTestCase;
use FinityLabs\FinProtector\Tests\TenancyTestCase;
use FinityLabs\FinProtector\Tests\TestCase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Symfony\Component\Console\Output\BufferedOutput;

uses(TestCase::class)->in('Unit', 'Feature/*.php', 'Feature/Registry');
uses(EditorTestCase::class)->in('Feature/Editor', 'Feature/Roles/*.php');
uses(AccessTestCase::class)->in('Feature/Roles/Access');
uses(RolesTestCase::class)->in('Feature/Roles/Screen');
uses(OneGuardTestCase::class)->in('Feature/Roles/OneGuard');
uses(OptionsTestCase::class)->in('Feature/Roles/Options');
uses(SelectTestCase::class)->in('Feature/Roles/Select');
uses(RolesTestCase::class)->in('Feature/Roles/SuperAdmin');
uses(TeamsTestCase::class)->in('Feature/Roles/Teams');
uses(TenancyTestCase::class)->in('Feature/Roles/Tenancy');
uses(GeneratorTestCase::class)->in('Feature/Generator', 'Feature/Checks');
uses(HttpTestCase::class)->in('Feature/PageTrait/*.php');
uses(PanelAccessTestCase::class)->in('Feature/PanelAccess/*.php');
uses(AlikePanelsTestCase::class)->in('Feature/PanelAccess/Alike');
uses(PlacesTestCase::class)->in('Feature/PageTrait/Places');

/*
 * tests/Fixtures/packages stands in for a second vendor directory. Composer
 * keeps every registered loader by its vendor directory, so its own map now
 * says that the classes under Acme\Audit belong to the package acme/audit.
 * An optimized autoload dump prints a PSR-4 notice for each of these classes
 * and leaves them out of its class map. They still load through this loader.
 */
$fixturePackages = new ClassLoader(__DIR__.'/Fixtures/packages');
$fixturePackages->addPsr4('Acme\\Audit\\', __DIR__.'/Fixtures/packages/acme/audit/src');
$fixturePackages->register();

/**
 * One discovery run over the test panels, with whatever the test put in the
 * config and on the panels before calling.
 */
function finProtectorDiscover(): DiscoveryResult
{
    return app(PanelDiscovery::class)->discover();
}

/**
 * The entry of one class on one panel, or null when discovery did not list
 * it there.
 */
function finProtectorEntity(DiscoveryResult $result, string $class, string $panel): ?Entity
{
    foreach ($result->entities as $entity) {
        if ($entity->class === $class && $entity->panel === $panel) {
            return $entity;
        }
    }

    return null;
}

/**
 * The findings about one subject as [type, details, panel] rows, in the
 * order they were recorded.
 *
 * @return list<array{0: FindingType, 1: array<string, mixed>, 2: string|null}>
 */
function finProtectorFindings(DiscoveryResult $result, string $subject): array
{
    $rows = [];

    foreach ($result->findings as $finding) {
        if ($finding->subject === $subject) {
            $rows[] = [$finding->type, $finding->details, $finding->panel];
        }
    }

    return $rows;
}

/**
 * The registry's entry for one class on one panel, or null.
 */
function finProtectorEntry(string $class, string $panel): ?EntityEntry
{
    foreach (FinProtector::entities() as $entry) {
        if ($entry->entity->class === $class && $entry->entity->panel === $panel) {
            return $entry;
        }
    }

    return null;
}

/**
 * The registry's findings about one subject as [type, details, panel] rows.
 *
 * @return list<array{0: FindingType, 1: array<string, mixed>, 2: string|null}>
 */
function finProtectorRegistryFindings(string $subject): array
{
    $rows = [];

    foreach (FinProtector::findings() as $finding) {
        if ($finding->subject === $subject) {
            $rows[] = [$finding->type, $finding->details, $finding->panel];
        }
    }

    return $rows;
}

/**
 * The tree's wire:key in a page.
 */
function finProtectorTreeKey(string $html): string
{
    preg_match('/<div[^>]*data-fin-protector-tree[^>]*>/s', $html, $tag);
    preg_match('/wire:key="([^"]+)"/', $tag[0] ?? '', $key);

    return $key[1] ?? '';
}

/**
 * What one of the page's templates holds, by its name, or an empty string
 * where the page has no such template. Without the comments Livewire marks
 * a Blade condition with.
 */
function finProtectorTemplate(string $html, string $name): string
{
    preg_match('/<template x-ref="'.preg_quote($name, '/').'">(.*?)<\/template>/s', $html, $template);

    return (string) preg_replace('/<!--.*?-->/s', '', $template[1] ?? '');
}

/**
 * The tree's partial drawn by itself over the edit page's tree, as the field
 * or the entry hands it over.
 */
function finProtectorDrawnTree(Role $role, TreeLayout $layout, bool $compact, bool $isReadOnly): string
{
    $field = Livewire::test(EditRoleForm::class, ['record' => $role->getKey()])->instance()->form->getFlatFields()['permissions'];

    return view('fin-protector::partials.permission-tree', [
        'tree' => $field->getTree(),
        'collisions' => [],
        'findings' => [],
        'isShowingDeclarationMistakes' => false,
        'unlisted' => [],
        'fieldLabel' => 'Permissions',
        'state' => '[]',
        'isDisabled' => $isReadOnly,
        'isReadOnly' => $isReadOnly,
        'openUpTo' => 500,
        'openTab' => 0,
        'layout' => $layout,
        'compact' => $compact,
        'key' => 'drawn',
    ])->render();
}

/**
 * The words of one class attribute.
 *
 * @return list<string>
 */
function finProtectorClassWords(string $classes): array
{
    return preg_split('/\s+/', trim($classes), -1, PREG_SPLIT_NO_EMPTY) ?: [];
}

/**
 * "ok", or what PHP says when it compiles the text. A parse alone lets
 * through what does not compile, so the lint is the firmer check.
 */
function finProtectorLint(string $code): string
{
    $file = (string) tempnam(sys_get_temp_dir(), 'fin-protector-lint-');

    try {
        file_put_contents($file, $code);
        exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($file).' 2>&1', $output, $exit);
    } finally {
        if (is_file($file)) {
            unlink($file);
        }
    }

    return $exit === 0 ? 'ok' : trim((string) preg_replace('/ in \/\S+/', '', implode(' ', $output)));
}

/**
 * The plans of one run, made by a planner of its own as a command has one,
 * with the proof that the planner wrote nothing: the tree's checksum is the
 * same before and after.
 *
 * @param  list<string>|null  $models
 *
 * @return list<PolicyPlan>
 */
function finProtectorPlans(HostTree $tree, ?array $models = null): array
{
    $before = $tree->hash();
    $plans = app(PolicyPlanner::class)->plan($models);

    expect($tree->hash())->toBe($before, 'the planner changed the tree');

    return $plans;
}

/**
 * The one plan a run makes for a model.
 */
function finProtectorPlanFor(HostTree $tree, string $model): PolicyPlan
{
    $plans = array_values(array_filter(finProtectorPlans($tree), static fn (PolicyPlan $plan): bool => $plan->model === $model));

    expect($plans)->toHaveCount(1);

    return $plans[0];
}

/**
 * The actions of a list of plans, by model, in the plans' order.
 *
 * @param  list<PolicyPlan>  $plans
 *
 * @return array<string, PlanAction>
 */
function finProtectorActions(array $plans): array
{
    $actions = [];

    foreach ($plans as $plan) {
        $actions[$plan->model] = $plan->action;
    }

    return $actions;
}

/**
 * The keys of a resource of the tree, ability => key, for a test that writes
 * a policy by hand. Reading the registry asks Laravel for the model's
 * policy, and the tree's loader remembers a class it did not find, so the
 * loader is renewed and the registry reads again at the next question.
 *
 * @return array<string, string>
 */
function finProtectorKeysOf(HostTree $tree, string $resource, string $panel = 'desk'): array
{
    $keys = finProtectorEntry($resource, $panel)->keys ?? [];

    $tree->renewLoader();
    app(PermissionRegistry::class)->forget();

    return $keys;
}

/**
 * A policy a developer wrote by hand, as a file's text: the class with the
 * body given. $heritage follows the class's name ("extends BasePolicy"),
 * $lead stands before the namespace line.
 *
 * @param  list<string>  $imports
 */
function finProtectorPolicyCode(string $class, string $body, array $imports = [], string $heritage = '', string $lead = ''): string
{
    $cut = (int) strrpos($class, '\\');
    $uses = implode('', array_map(static fn (string $import): string => "use {$import};\n", $imports));

    return "<?php\n\n{$lead}namespace ".substr($class, 0, $cut).";\n\n"
        .($uses === '' ? '' : $uses."\n")
        .'class '.substr($class, $cut + 1).($heritage === '' ? '' : ' '.$heritage)
        ."\n{\n".rtrim($body, "\n")."\n}\n";
}

/**
 * One method per name, each asking the user for its key and nothing else,
 * indented as a class body.
 *
 * @param  array<string, string>  $keys  method name => key
 */
function finProtectorMethods(array $keys, string $parameters = 'User $user', string $visibility = 'public'): string
{
    $methods = [];

    foreach ($keys as $name => $key) {
        $methods[] = "    {$visibility} function {$name}({$parameters}): bool\n    {\n        return \$user->can(".var_export($key, true).");\n    }";
    }

    return implode("\n\n", $methods)."\n";
}

/**
 * A method's text as a class body holds it: every line four blanks in.
 */
function finProtectorIndented(string $method): string
{
    return (string) preg_replace('/^(?=.)/m', '    ', $method);
}

/**
 * What a command printed, as a test reads it: its lines, each without the
 * blanks around it, with every gap closed to one blank, and no empty line.
 * A two-column line is as wide as the terminal, and one that does not fit
 * loses its dots, so no test matches a line as it was laid out.
 *
 * @return list<string>
 */
function finProtectorPrinted(string $printed): array
{
    $lines = [];

    foreach (preg_split('/\R/', $printed) ?: [] as $line) {
        // The gap of a two-column line: a run of dots between blanks, or blanks alone.
        $line = trim((string) preg_replace('/ {2,}/', ' ', (string) preg_replace('/ \.+ /', ' ', $line)));

        if ($line !== '') {
            $lines[] = $line;
        }
    }

    return $lines;
}

/**
 * One run of the generator's command, as a developer types it: in a PHP
 * process of its own, which starts with no verbosity an earlier run left.
 *
 * A console writes each run's verbosity into SHELL_VERBOSITY, in the
 * environment, $_ENV and $_SERVER, and a run that names none reads it
 * there. symfony/console 7.2.1, which the package's lowest versions
 * install, never puts the old value back. In one test process a run with
 * -v would then make every later run print the lines meant for -v. So the
 * variable is taken away before each run, whoever set it.
 *
 * @param  array<string, mixed>  $parameters  the names under "name", an option under its name with its dashes
 * @param  BufferedOutput|null  $output  an output of the test's own, to watch the lines as they are written
 *
 * @return array{0: int, 1: list<string>, 2: string} the exit code, the lines as finProtectorPrinted() reads them, and the text as it was printed
 */
function finProtectorGenerate(array $parameters = [], ?BufferedOutput $output = null): array
{
    putenv('SHELL_VERBOSITY');
    unset($_ENV['SHELL_VERBOSITY'], $_SERVER['SHELL_VERBOSITY']);

    $exit = Artisan::call('fin-protector:generate', $parameters, $output);
    $printed = Artisan::output();

    return [$exit, finProtectorPrinted($printed), $printed];
}

/**
 * One run of the check, as a developer or a CI job types it. A verbosity an
 * earlier run left in SHELL_VERBOSITY is taken away first, for the reason
 * finProtectorGenerate() gives.
 *
 * @param  array<string, mixed>  $parameters  an option under its name with its dashes
 * @param  BufferedOutput|null  $output  an output of the test's own, to watch the lines as they are written
 *
 * @return array{0: int, 1: list<string>, 2: string} the exit code, the lines as finProtectorPrinted() reads them, and the text as it was printed
 */
function finProtectorCheck(array $parameters = [], ?BufferedOutput $output = null): array
{
    putenv('SHELL_VERBOSITY');
    unset($_ENV['SHELL_VERBOSITY'], $_SERVER['SHELL_VERBOSITY']);

    $exit = Artisan::call('fin-protector:check', $parameters, $output);
    $printed = Artisan::output();

    return [$exit, finProtectorPrinted($printed), $printed];
}

/**
 * What a new PHP process would start with: a class loader that remembers
 * nothing, and a registry that reads again. A test calls it between two
 * runs of a command.
 */
function finProtectorNewProcess(HostTree $tree): void
{
    $tree->renewLoader();

    app(PermissionRegistry::class)->forget();
}

/**
 * Puts the panels of the test in force, for a host that is to leave the
 * check nothing to find: each panel asks for its built access permission,
 * and the user model of every guard has the trait. The test base says of
 * its panels that they ask for nothing, and the check has a note for each
 * such panel. A test calls this before it puts the rows in place, so the
 * panels' rows are made with the others.
 */
function finProtectorPanelsInForce(): void
{
    foreach (array_keys((array) config('auth.providers')) as $provider) {
        config()->set('auth.providers.'.$provider.'.model', Member::class);
    }

    config()->set('fin-protector.panels', []);
}

/**
 * The row of every key the role editor offers, on the guard of each panel,
 * for a test whose subject is files: after it a run has no row to create.
 * A test that adds a resource, a page or a key afterwards calls it again.
 *
 * The keys are read from a registry of the helper's own that asks no
 * policy, so no policy class is loaded before the run under test, and the
 * scoped registry and the tree's class loader stay as the test left them.
 */
function finProtectorRowsInPlace(): void
{
    $tree = new PermissionTree(app()->make(PermissionRegistry::class, ['inspectsPolicies' => false]), app(PackageLocator::class));
    $byGuard = [];

    foreach (Filament::getPanels() as $panel) {
        $guard = (string) $panel->getAuthGuard();

        $byGuard[$guard] = $tree->offered($guard);
    }

    app(PermissionRows::class)->create($byGuard);
}

/**
 * Fakes the fresh process a run starts after it wrote. It is faked by its
 * pattern alone, so the lint the writer runs over a changed file stays a
 * real process. $says is the hidden command's standard output, or a closure
 * that gives it when the process is started: by then the run has written,
 * so the closure can read the files.
 */
function finProtectorFreshProcess(Closure|string $says, int $exit = 0, string $errors = ''): void
{
    Process::fake(['*fin-protector:policy-state*' => static fn () => Process::result($says instanceof Closure ? $says() : $says, $errors, $exit)]);
}

/**
 * Whether a recorded process is the fresh one a run starts, for the
 * process facade's own counts.
 *
 * @return Closure(PendingProcess): bool
 */
function finProtectorIsFreshProcess(): Closure
{
    return static fn (PendingProcess $process): bool => is_array($process->command) && in_array('fin-protector:policy-state', $process->command, true);
}

/**
 * The hidden command's two lines for one model: that it is asked, and what
 * Laravel has in force for it. With no list of callable methods, every
 * method the policy's file writes counts as callable.
 *
 * @param  list<string>|null  $callable
 */
function finProtectorStateFor(string $model, ?string $policy = null, ?string $file = null, ?array $callable = null): string
{
    if ($callable === null) {
        preg_match_all('/function\s+(\w+)\s*\(/', $file !== null && is_file($file) ? (string) file_get_contents($file) : '', $written);

        $callable = $written[1];
    }

    return json_encode(['asking' => $model], JSON_UNESCAPED_SLASHES)."\n"
        .json_encode(['model' => $model, 'policy' => $policy, 'file' => $file, 'callable' => $callable], JSON_UNESCAPED_SLASHES)."\n";
}

/**
 * The hidden command's closing line.
 */
function finProtectorStateDone(): string
{
    return "{\"done\":true}\n";
}

/**
 * What a fresh process prints in a host where Laravel finds each policy of
 * an app model at its place and nothing is registered by hand: for each
 * model the planner plans, the class and the file of its target where the
 * file is there, and no policy for a package's model or where no file is.
 * $says holds the lines to print for a model instead, as
 * finProtectorStateFor() gives them.
 *
 * @param  array<string, string>  $says  model => its lines
 *
 * @return Closure(): string
 */
function finProtectorPoliciesAtTheirPlace(array $says = []): Closure
{
    return static function () use ($says): string {
        $lines = '';

        foreach (array_keys(app(PolicyPlanner::class)->models()) as $model) {
            if (array_key_exists($model, $says)) {
                $lines .= $says[$model];

                continue;
            }

            $target = app(PolicyTargets::class)->for($model);
            $found = $target->package === null && $target->file !== null && is_file($target->file);

            $lines .= finProtectorStateFor($model, $found ? $target->class : null, $found ? $target->file : null);
        }

        return $lines.finProtectorStateDone();
    };
}
