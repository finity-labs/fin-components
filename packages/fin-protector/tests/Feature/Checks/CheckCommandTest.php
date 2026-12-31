<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Checks\Checker;
use FinityLabs\FinProtector\Checks\CheckLines;
use FinityLabs\FinProtector\Commands\CheckCommand;
use FinityLabs\FinProtector\Commands\GenerateCommand;
use FinityLabs\FinProtector\Enums\CheckLevel;
use FinityLabs\FinProtector\Enums\CheckType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Tests\Fixtures\Checks\EveryFinding;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Foundation\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * The command fin-protector:check as a developer or a CI job runs it: that
 * it prints what the check found, how a run is laid out, and with which code
 * it ends.
 */
beforeEach(function (): void {
    Process::fake();
});

/**
 * One run of the check. Whatever it finds, it ends with 0 or 1.
 *
 * @param  array<string, mixed>  $parameters
 *
 * @return array{0: int, 1: list<string>, 2: string}
 */
function finProtectorCheckCmdRun(array $parameters = []): array
{
    $run = finProtectorCheck($parameters);

    expect($run[0])->toBeIn([0, 1]);

    return $run;
}

/**
 * A host with nothing to find: a model whose policy is whole, panels whose
 * access permission is in force, a row for each key, and a role that holds
 * them. What is named is then taken away or added:
 *
 * - "open": a second model whose resource has no policy, an error
 * - "row": the first model's view key loses its row, a warning
 * - "unheld": no role holds the keys, a note
 *
 * @return array{tree: HostTree, keys: array<string, string>, open: string}
 */
function finProtectorCheckCmdHost(string ...$with): array
{
    finProtectorPanelsInForce();

    $tree = HostTree::make();
    $invoice = $tree->model('Models\\Invoice');
    $tag = $tree->model('Models\\Tag');
    $keys = finProtectorKeysOf($tree, $tree->resource($invoice, only: ['viewAny', 'view']));

    $tree->policy('Policies\\InvoicePolicy', finProtectorPolicyCode($tree->root.'Policies\\InvoicePolicy', finProtectorMethods($keys), [User::class]));

    if (in_array('open', $with, true)) {
        $tree->resource($tag, only: ['viewAny']);
    }

    finProtectorNewProcess($tree);
    finProtectorRowsInPlace();

    if (in_array('row', $with, true)) {
        DB::table('permissions')->where('name', $keys['view'])->delete();
    }

    if (! in_array('unheld', $with, true)) {
        app(PermissionRegistrar::class)->getRoleClass()::query()->create(['name' => 'editor', 'guard_name' => 'web'])
            ->permissions()
            ->attach(DB::table('permissions')->pluck('id')->all());
    }

    finProtectorNewProcess($tree);

    return ['tree' => $tree, 'keys' => $keys, 'open' => $tag];
}

/**
 * A pair or a plain line of CheckLines as finProtectorPrinted() reads it
 * from a terminal.
 *
 * @param  array{left: string, right: string}|string  $line
 */
function finProtectorCheckCmdOnScreen(array|string $line): string
{
    return finProtectorPrinted(is_string($line) ? $line : $line['left'].'  '.$line['right'])[0];
}

/**
 * The code `php artisan` would end with for these words, asked of Laravel's
 * own console kernel.
 *
 * @param  list<string>  $words
 */
function finProtectorCheckCmdExitOf(array $words): int
{
    putenv('SHELL_VERBOSITY');
    unset($_ENV['SHELL_VERBOSITY'], $_SERVER['SHELL_VERBOSITY']);

    $input = new ArgvInput(['artisan', ...$words]);
    $input->setInteractive(false);

    return (new Kernel(app(), app(Dispatcher::class)))->handle($input, new BufferedOutput);
}

it('is registered, says in one sentence what it does, takes --strict and no name', function (): void {
    $commands = Artisan::all();

    expect($commands)->toHaveKey('fin-protector:check');

    $command = $commands['fin-protector:check'];

    expect($command)->toBeInstanceOf(CheckCommand::class)
        ->and($command->isHidden())->toBeFalse()
        ->and($command->getDescription())->toMatch('/^[A-Z][a-z]+( [^\s.!?]+)+$/')
        ->and($command->getDefinition()->hasOption('strict'))->toBeTrue()
        ->and($command->getDefinition()->getOption('strict')->acceptValue())->toBeFalse()
        ->and($command->getDefinition()->getOption('strict')->getDescription())->not->toBe('')
        ->and($command->getDefinition()->getArgumentCount())->toBe(0);
});

it('prints what the check found, in the order and the words of its lines, and closes on the count', function (bool $verbose): void {
    $host = EveryFinding::make();
    $result = app(Checker::class)->result();
    $lines = app(CheckLines::class);

    [$exit, $printed] = finProtectorCheckCmdRun($verbose ? ['-v' => true] : []);

    expect($exit)->toBe(1)
        ->and($printed)->toBe([
            ...array_map(finProtectorCheckCmdOnScreen(...), $lines->lines($result, $verbose)),
            $lines->closing($result),
        ])
        ->and(end($printed))->toBe('7 errors, 6 warnings, 5 notes.');

    // What the host was given to find, each on a line of its own but for the keys with no row on a plain run.
    $withoutRow = 0;

    foreach ($host->expected() as $expected) {
        $begins = $expected['type']->level()->word().' '.$expected['subject'].' ';

        if ($expected['type'] === CheckType::NoRow) {
            $withoutRow++;
            $begins = $verbose ? "Warning {$expected['subject']} [web] " : 'Warning web ';
        }

        expect(array_filter($printed, static fn (string $line): bool => str_starts_with($line, $begins)))->toHaveCount(1);
    }

    $guardLine = 'Warning web '.($withoutRow === 1 ? '1 key has no row' : "{$withoutRow} keys have no row").': php artisan fin-protector:generate --rows';
    $notes = array_filter($printed, static fn (string $line): bool => str_starts_with($line, CheckLevel::Note->word().' '));

    expect(in_array($guardLine, $printed, true))->toBe(! $verbose)
        ->and($notes)->toHaveCount($verbose ? array_sum($host->expectedNotes()) : 5);

    if ($verbose) {
        expect($printed)->toContain("Note {$host->names['heldRow']} [web] declared by nothing; 1 role")
            ->toContain("Note {$host->names['loneRow']} [web] declared by nothing; 0 roles");
    } else {
        expect($printed)->toContain("Note {$host->expectedNotes()['undeclared-row']} rows that nothing declares, 1 held by a role: list a key under custom in config/fin-protector.php to declare it");
    }
})->with(['a plain run' => [false], 'with -v' => [true]]);

it('never names a forced run: :dataset', function (string $host, array $parameters): void {
    if ($host === 'every finding') {
        EveryFinding::make();
    } else {
        ['tree' => $tree, 'keys' => $keys] = finProtectorCheckCmdHost();

        // Each method is one check of one old key and nothing more.
        $tree->policy('Policies\\InvoicePolicy', finProtectorPolicyCode($tree->root.'Policies\\InvoicePolicy', finProtectorMethods(['viewAny' => 'view_any_invoice', 'view' => 'view_invoice']), [User::class]));
        finProtectorNewProcess($tree);
    }

    [, , $printed] = finProtectorCheckCmdRun($parameters);

    expect($printed)->toContain($host === 'every finding' ? 'php artisan fin-protector:generate' : "change view_invoice to {$keys['view']} in app/Policies/InvoicePolicy.php")
        ->and($printed)->not->toContain('--force');
})->with(['every finding', 'old keys only'])->with([
    'a plain run' => [[]],
    'with -v' => [['-v' => true]],
    'with --json' => [['--json' => true]],
]);

it('stands apart from what is above and below it, and sets the count apart from the lines', function (string $case, string $closing): void {
    match ($case) {
        'every finding' => EveryFinding::make(),
        'notes only' => finProtectorCheckCmdHost('unheld'),
        default => finProtectorCheckCmdHost(),
    };

    $lines = array_map(rtrim(...), explode("\n", finProtectorCheckCmdRun()[2]));
    $above = array_slice($lines, 1, -4);

    expect($lines[0])->toBe('')
        ->and(array_slice($lines, -3))->toBe(["  {$closing}", '', ''])
        ->and($above)->not->toContain('')
        ->and($above === [])->toBe($case === 'nothing');

    if ($case === 'nothing') {
        expect($lines)->toBe(['', "  {$closing}", '', '']);
    } else {
        expect($lines[count($lines) - 4])->toBe('')
            ->and(array_filter($above, static fn (string $line): bool => ! str_starts_with($line, '  ')))->toBe([]);
    }
})->with([
    'every finding' => ['every finding', '7 errors, 6 warnings, 5 notes.'],
    'plain note lines only' => ['notes only', '0 errors, 0 warnings, 1 note.'],
    'nothing at all' => ['nothing', 'Nothing found.'],
]);

it('lays out a run that finds nothing as ever after one that printed lines', function (): void {
    $host = finProtectorCheckCmdHost('row');

    expect(finProtectorCheckCmdRun()[1])->toHaveCount(2);

    // The row is back, and a role holds it.
    finProtectorRowsInPlace();
    app(PermissionRegistrar::class)->getRoleClass()::query()->sole()->permissions()->sync(DB::table('permissions')->pluck('id')->all());
    finProtectorNewProcess($host['tree']);

    expect(finProtectorCheckCmdRun()[2])->toBe(PHP_EOL.'  Nothing found.'.PHP_EOL.PHP_EOL);
});

it('ends with the code of what it found, plain and with --strict: :dataset', function (array $with, array $accepts, int $plain, int $strict, string $closing): void {
    $host = finProtectorCheckCmdHost(...$with);
    config()->set('fin-protector.check.accept', $accepts === [] ? [] : [CheckType::NoPolicy->value => [$host['open']]]);

    $plainRun = finProtectorCheckCmdRun();
    $strictRun = finProtectorCheckCmdRun(['--strict' => true]);

    expect([$plainRun[0], $strictRun[0]])->toBe([$plain, $strict])
        // The option changes the code and no line.
        ->and($strictRun[2])->toBe($plainRun[2])
        ->and(end($plainRun[1]))->toBe($closing);

    if ($closing === 'Nothing found.') {
        expect($plainRun[1])->toBe(['Nothing found.']);
    }
})->with([
    'nothing found' => [[], [], 0, 0, 'Nothing found.'],
    'notes only' => [['unheld'], [], 0, 0, '0 errors, 0 warnings, 1 note.'],
    'accepted findings only' => [['open'], ['the open model'], 0, 0, '0 errors, 0 warnings, 0 notes. 1 accepted.'],
    'a warning that is not accepted' => [['row'], [], 0, 1, '0 errors, 1 warning, 0 notes.'],
    'an error that is not accepted' => [['open'], [], 1, 1, '1 error, 0 warnings, 0 notes.'],
    'an accepted error beside a warning that is not' => [['open', 'row'], ['the open model'], 0, 1, '0 errors, 1 warning, 0 notes. 1 accepted.'],
]);

it('prints nothing with -q, and ends as it does without it', function (array $with): void {
    finProtectorCheckCmdHost(...$with);

    [$loud] = finProtectorCheckCmdRun();
    [$quiet, , $printed] = finProtectorCheckCmdRun(['-q' => true]);

    expect($quiet)->toBe($loud)
        ->and($loud)->toBe($with === [] ? 0 : 1)
        ->and($printed)->toBe('');
})->with(['an error found' => [['open']], 'nothing found' => [[]]]);

it('prints a tag in a message as it stands', function (): void {
    $tree = HostTree::make();
    $memo = $tree->model('Models\\Memo');
    $tree->resource($memo, only: ['viewAny']);
    $tree->policy('Policies\\MemoPolicy', finProtectorPolicyCode(
        $tree->root.'Policies\\MemoPolicy',
        "    public function __construct()\n    {\n        throw new \\RuntimeException('the <info>memos</info> are <error>closed');\n    }\n",
    ));
    finProtectorNewProcess($tree);
    finProtectorRowsInPlace();

    [$exit, $lines] = finProtectorCheckCmdRun();

    expect($exit)->toBe(1)
        ->and($lines[0])->toStartWith("Error {$memo} ")
        ->toContain('the <info>memos</info> are <error>closed');
});

it('prints a subject whole that ends in a character the console drops', function (string $key): void {
    $host = finProtectorCheckCmdHost();
    config()->set('fin-protector.custom', [$key => []]);
    config()->set('fin-protector.check.accept', [CheckType::NoRow->value => [$key]]);
    finProtectorNewProcess($host['tree']);

    [$exit, $lines] = finProtectorCheckCmdRun(['-v' => true]);

    // A custom key gets a row on each panel's guard, so it is accepted once for each.
    expect($exit)->toBe(0)
        ->and($lines)->toBe([
            "Accepted '{$key}' no-row: no row on counter",
            "Accepted '{$key}' no-row: no row on web",
            '0 errors, 0 warnings, 0 notes. 2 accepted.',
        ]);
})->with(['a full stop' => ['close.books.'], 'a colon' => ['close.books:'], 'a question mark' => ['close.books?'], 'an exclamation mark' => ['close.books!']]);

it('runs the same in production, and the switch that prohibits the generator does not stop it', function (): void {
    EveryFinding::make();
    $before = finProtectorCheckCmdRun();

    GenerateCommand::prohibit();
    $this->app['env'] = 'production';
    FinProtector::forget();

    expect($this->app->isProduction())->toBeTrue()
        ->and(finProtectorCheckCmdRun())->toBe($before)
        ->and($before[0])->toBe(1)
        ->and(method_exists(CheckCommand::class, 'prohibit'))->toBeFalse();
});

it('starts no process and asks nothing', function (): void {
    EveryFinding::make();

    finProtectorCheckCmdRun();
    finProtectorCheckCmdRun(['-v' => true, '--strict' => true]);

    Process::assertNothingRan();
});

it('ends with 1 for an option it does not have, as Laravel has it for every command', function (string $command, array $right): void {
    finProtectorCheckCmdHost();

    // Laravel reports what it catches. The skeleton's own log is not the place for it.
    config()->set('logging.default', 'null');
    $log = static function (): int|false {
        clearstatcache();

        return is_file(storage_path('logs/laravel.log')) ? filesize(storage_path('logs/laravel.log')) : false;
    };
    $before = $log();

    // Nothing is wrong on this host, so the 1 can only come from the option.
    expect(finProtectorCheckCmdExitOf([$command, ...$right]))->toBe(0)
        ->and(finProtectorCheckCmdExitOf([$command, '--nope']))->toBe(1)
        ->and($log())->toBe($before);
})->with([
    'check' => ['fin-protector:check', []],
    'generate' => ['fin-protector:generate', ['--dry-run']],
]);
