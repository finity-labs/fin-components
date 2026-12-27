<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;
use FinityLabs\FinProtector\Generator\HostLayout;
use FinityLabs\FinProtector\Generator\PolicyProbe;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\LogicException as ProcessLogicException;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimeout;
use Symfony\Component\Process\Process as SymfonyProcess;

/**
 * What a fresh PHP process says Laravel has in force, as the probe reads
 * it. The process that wrote a policy cannot see its own new files, so a
 * second one is asked.
 *
 * Every process here is faked: no test starts the skeleton's artisan. The
 * reader has to survive every way the process can fail, with the reason in
 * the array it returns and nothing thrown.
 */

/**
 * The lines the hidden command prints, as its standard output.
 *
 * @param  list<array<string, mixed>|string>  $lines  an array is one JSON line, a string is written as it is
 */
function finProtectorStateOutput(array $lines): string
{
    return implode("\n", array_map(
        static fn (array|string $line): string => is_array($line) ? (string) json_encode($line, JSON_UNESCAPED_SLASHES) : $line,
        $lines,
    ))."\n";
}

/**
 * The line that answers for one model.
 *
 * @param  list<string>  $callable
 *
 * @return array{model: string, policy: string|null, file: string|null, callable: list<string>}
 */
function finProtectorStateOf(string $model, ?string $policy, ?string $file = null, array $callable = []): array
{
    return ['model' => $model, 'policy' => $policy, 'file' => $file, 'callable' => $callable];
}

beforeEach(function (): void {
    app()->instance(HostLayout::class, new HostLayout(
        basePath: '/srv/host',
        appPath: '/srv/host/app',
        appNamespace: 'App\\',
        vendorPaths: ['/srv/host/vendor'],
    ));
});

it('reads what the fresh process says for each model, and starts it as the host\'s own artisan in the project folder', function (): void {
    Process::fake(['*' => Process::result(finProtectorStateOutput([
        ['asking' => 'App\\Models\\Post'],
        finProtectorStateOf('App\\Models\\Post', 'App\\Policies\\PostPolicy', '/srv/host/app/Policies/PostPolicy.php', ['viewAny', 'view']),
        ['asking' => 'App\\Models\\Blog\\Comment'],
        finProtectorStateOf('App\\Models\\Blog\\Comment', 'App\\Policies\\Blog\\CommentPolicy', '/srv/host/app/Policies/Blog/CommentPolicy.php', ['viewAny']),
        ['asking' => 'Acme\\Media\\Models\\Media'],
        finProtectorStateOf('Acme\\Media\\Models\\Media', null),
        ['done' => true],
    ]))]);

    $answer = app(PolicyProbe::class)->ask();

    expect($answer)->toBe([
        'checked' => true,
        'reason' => null,
        'states' => [
            'App\\Models\\Post' => ['policy' => 'App\\Policies\\PostPolicy', 'file' => '/srv/host/app/Policies/PostPolicy.php', 'callable' => ['viewAny', 'view']],
            'App\\Models\\Blog\\Comment' => ['policy' => 'App\\Policies\\Blog\\CommentPolicy', 'file' => '/srv/host/app/Policies/Blog/CommentPolicy.php', 'callable' => ['viewAny']],
            'Acme\\Media\\Models\\Media' => ['policy' => null, 'file' => null, 'callable' => []],
        ],
        'dead' => [],
    ]);

    Process::assertRanTimes(static fn (PendingProcess $process): bool => $process->command === [\Illuminate\Support\php_binary(), \Illuminate\Support\artisan_binary(), 'fin-protector:policy-state', '--no-ansi']
        && $process->path === '/srv/host'
        && $process->timeout === 60);
});

it('reads a model with no policy and a model answered by another class than the one written, each as given', function (): void {
    Process::fake(['*' => Process::result(finProtectorStateOutput([
        ['asking' => 'App\\Models\\Post'],
        finProtectorStateOf('App\\Models\\Post', null),
        ['asking' => 'App\\Models\\Blog\\Post'],
        finProtectorStateOf('App\\Models\\Blog\\Post', 'App\\Policies\\PostPolicy', '/srv/host/app/Policies/PostPolicy.php', ['view']),
        ['done' => true],
    ]))]);

    $answer = app(PolicyProbe::class)->ask();

    expect($answer['checked'])->toBeTrue()
        ->and($answer['states']['App\\Models\\Post'])->toBe(['policy' => null, 'file' => null, 'callable' => []])
        ->and($answer['states']['App\\Models\\Blog\\Post'])->toBe(['policy' => 'App\\Policies\\PostPolicy', 'file' => '/srv/host/app/Policies/PostPolicy.php', 'callable' => ['view']]);
});

it('names the model the process died on with what PHP said, and asks again for the rest without it', function (string $case, string $output, string $errors, string $message): void {
    $runs = [];

    Process::fake(function (PendingProcess $process) use (&$runs, $output, $errors) {
        $runs[] = $process->command;

        if (count($runs) === 1) {
            // The first process answers for A, starts on B, and ends there.
            return Process::result(
                finProtectorStateOutput([['asking' => 'App\\Models\\A'], finProtectorStateOf('App\\Models\\A', 'App\\Policies\\APolicy', '/srv/host/app/Policies/APolicy.php', ['view']), ['asking' => 'App\\Models\\B']]).$output,
                $errors,
                255,
            );
        }

        return Process::result(finProtectorStateOutput([
            ['asking' => 'App\\Models\\A'],
            finProtectorStateOf('App\\Models\\A', 'App\\Policies\\APolicy', '/srv/host/app/Policies/APolicy.php', ['view']),
            ['asking' => 'App\\Models\\C'],
            finProtectorStateOf('App\\Models\\C', null),
            ['done' => true],
        ]));
    });

    $answer = app(PolicyProbe::class)->ask();

    expect($answer['checked'])->toBeTrue()
        ->and($answer['reason'])->toBeNull()
        ->and($answer['dead'])->toBe(['App\\Models\\B' => $message])
        ->and(array_keys($answer['states']))->toBe(['App\\Models\\A', 'App\\Models\\C'])
        ->and($runs)->toHaveCount(2)
        ->and($runs[0])->toBe([\Illuminate\Support\php_binary(), \Illuminate\Support\artisan_binary(), 'fin-protector:policy-state', '--no-ansi'])
        ->and($runs[1])->toBe([\Illuminate\Support\php_binary(), \Illuminate\Support\artisan_binary(), 'fin-protector:policy-state', '--no-ansi', '--except=App\\Models\\B']);
})->with([
    // What Laravel 13 prints for a fatal error in a console process, as one printed it: the message is folded into a box, so its first line names only the file.
    'what Laravel prints, with no line of the command\'s own after it' => [
        'output',
        "\nIn BPolicy.php line 7:\n".str_repeat(' ', 79)."\n  Declaration of App\\Policies\\BPolicy::update(object \$user): bool must be c  \n  ompatible with App\\Policies\\Base::update(object \$user, object \$record): b  \n  ool".str_repeat(' ', 74)."\n".str_repeat(' ', 79)."\n\n\n",
        '',
        'In BPolicy.php line 7:',
    ],
    'the error on standard error alone' => [
        'errors',
        '',
        "\nPHP Fatal error:  Cannot redeclare App\\Policies\\BPolicy::view() in /srv/host/app/Policies/BPolicy.php on line 12\n",
        'PHP Fatal error:  Cannot redeclare App\\Policies\\BPolicy::view() in /srv/host/app/Policies/BPolicy.php on line 12',
    ],
    'what Laravel prints, and then the command\'s own line with what PHP said' => [
        'died',
        "\nIn BPolicy.php line 7:\n".str_repeat(' ', 79)."\n  Declaration of App\\Policies\\BPolicy::update(object \$user): bool must be c  \n  ompatible with App\\Policies\\Base::update(object \$user, object \$record): b  \n  ool".str_repeat(' ', 74)."\n".str_repeat(' ', 79)."\n\n\n".'{"died":"App\\\\Models\\\\B","message":"Declaration of App\\\\Policies\\\\BPolicy::update(object $user): bool must be compatible with App\\\\Policies\\\\Base::update(object $user, object $record): bool"}'."\n",
        '',
        'Declaration of App\\Policies\\BPolicy::update(object $user): bool must be compatible with App\\Policies\\Base::update(object $user, object $record): bool',
    ],
    'no word at all' => ['nothing', '', '', 'the process ended with exit code 255'],
]);

it('reads only lines that are a JSON object, whatever stands between them', function (): void {
    Process::fake(['*' => Process::result(finProtectorStateOutput([
        'Deprecated: Optional parameter $a declared before required parameter $b in /srv/host/app/Old.php on line 9',
        ['asking' => 'App\\Models\\Post'],
        '',
        '{this line begins like one and is none',
        '["a", "list", "is", "no", "object"]',
        '  indented text with a {"brace":true} in it',
        'Notice: {"model":"App\\\\Models\\\\Ghost","policy":null,"file":null,"callable":[]}',
        finProtectorStateOf('App\\Models\\Post', 'App\\Policies\\PostPolicy', '/srv/host/app/Policies/PostPolicy.php', ['view']),
        'Warning: something else',
        ['done' => true],
    ]))]);

    $answer = app(PolicyProbe::class)->ask();

    expect($answer)->toBe([
        'checked' => true,
        'reason' => null,
        'states' => ['App\\Models\\Post' => ['policy' => 'App\\Policies\\PostPolicy', 'file' => '/srv/host/app/Policies/PostPolicy.php', 'callable' => ['view']]],
        'dead' => [],
    ]);
});

it('does not take a line for the command\'s own because one stands in it', function (): void {
    // The closing line is quoted in a line of text, and the command's own never came.
    Process::fake(['*' => Process::result(finProtectorStateOutput([
        ['asking' => 'App\\Models\\Post'],
        finProtectorStateOf('App\\Models\\Post', null),
        'Xdebug: wrote {"done":true}',
    ]), '', 0)]);

    $answer = app(PolicyProbe::class)->ask();

    expect($answer['checked'])->toBeFalse()
        ->and($answer['reason'])->toBe('the process ended with exit code 0 and without its closing line: Xdebug: wrote {"done":true}')
        ->and($answer['dead'])->toBe([]);
});

it('trusts the lines and never the exit code', function (): void {
    // Exit code 0 and no closing line: the process did not finish its list.
    Process::fake(['*' => Process::result(finProtectorStateOutput([
        ['asking' => 'App\\Models\\Post'],
        finProtectorStateOf('App\\Models\\Post', 'App\\Policies\\PostPolicy'),
    ]), '', 0)]);

    $unfinished = app(PolicyProbe::class)->ask();

    expect($unfinished['checked'])->toBeFalse()
        ->and($unfinished['reason'])->toBe('the process ended with exit code 0 and without its closing line')
        ->and($unfinished['dead'])->toBe([]);

    // A closing line and an exit code that is not 0: the list is whole.
    Process::fake(['*' => Process::result(finProtectorStateOutput([
        ['asking' => 'App\\Models\\Post'],
        finProtectorStateOf('App\\Models\\Post', 'App\\Policies\\PostPolicy'),
        ['done' => true],
    ]), '', 3)]);

    $finished = app(PolicyProbe::class)->ask();

    expect($finished['checked'])->toBeTrue()
        ->and($finished['reason'])->toBeNull()
        ->and(array_keys($finished['states']))->toBe(['App\\Models\\Post']);
});

it('says that it could not check where the process prints no line it can read, and throws nothing', function (): void {
    Process::fake(['*' => Process::result("\nCould not open input file: artisan\n", '', 1)]);

    $answer = app(PolicyProbe::class)->ask();

    expect($answer)->toBe([
        'checked' => false,
        'reason' => 'the process ended with exit code 1 and without its closing line: Could not open input file: artisan',
        'states' => [],
        'dead' => [],
    ]);

    Process::assertRanTimes(static fn (PendingProcess $process): bool => true, 1);
});

it('says that it could not check where the process cannot be started, with the reason', function (): void {
    Process::fake(static fn () => throw new ProcessLogicException('The Process class relies on proc_open, which is not available on your PHP installation.'));

    $answer = app(PolicyProbe::class)->ask();

    expect($answer)->toBe([
        'checked' => false,
        'reason' => 'the process could not be run: The Process class relies on proc_open, which is not available on your PHP installation',
        'states' => [],
        'dead' => [],
    ]);
});

it('says that it could not check where the process takes too long', function (): void {
    // Laravel turns Symfony's timeout into its own exception on the way out of run().
    Process::fake(static fn () => throw new SymfonyTimeout(new SymfonyProcess(['php']), SymfonyTimeout::TYPE_GENERAL));

    $answer = app(PolicyProbe::class)->ask();

    expect($answer)->toBe([
        'checked' => false,
        'reason' => 'the process took longer than 60 seconds',
        'states' => [],
        'dead' => [],
    ]);
});

it('asks at most once more per model: a process that dies on one model every time is not started a third time', function (): void {
    $runs = 0;

    // The process ignores what it is told to leave out, and dies on B again.
    Process::fake(function () use (&$runs) {
        $runs++;

        return Process::result(finProtectorStateOutput([
            ['asking' => 'App\\Models\\A'],
            finProtectorStateOf('App\\Models\\A', null),
            ['asking' => 'App\\Models\\B'],
            'PHP Fatal error:  Cannot redeclare App\\Policies\\BPolicy::view()',
        ]), '', 255);
    });

    $answer = app(PolicyProbe::class)->ask();

    expect($runs)->toBe(2)
        ->and($answer['checked'])->toBeFalse()
        ->and($answer['reason'])->toBe('the process ended at App\\Models\\B again')
        ->and($answer['dead'])->toBe(['App\\Models\\B' => 'PHP Fatal error:  Cannot redeclare App\\Policies\\BPolicy::view()'])
        ->and(array_keys($answer['states']))->toBe(['App\\Models\\A']);
});

it('leaves out every model it has seen the process die on, one more with each run, until the list is whole', function (): void {
    $runs = [];

    Process::fake(function (PendingProcess $process) use (&$runs) {
        $runs[] = array_slice((array) $process->command, 4);

        // Three models, none of whose policies loads. Each run dies on the first one it is not told to leave out.
        foreach (['App\\Models\\A', 'App\\Models\\B', 'App\\Models\\C'] as $model) {
            if (! in_array('--except='.$model, (array) $process->command, true)) {
                return Process::result(finProtectorStateOutput([['asking' => $model], "PHP Fatal error:  {$model} is broken"]), '', 255);
            }
        }

        return Process::result(finProtectorStateOutput([['done' => true]]));
    });

    $answer = app(PolicyProbe::class)->ask();

    expect($answer['checked'])->toBeTrue()
        ->and($answer['states'])->toBe([])
        ->and($answer['dead'])->toBe([
            'App\\Models\\A' => 'PHP Fatal error:  App\\Models\\A is broken',
            'App\\Models\\B' => 'PHP Fatal error:  App\\Models\\B is broken',
            'App\\Models\\C' => 'PHP Fatal error:  App\\Models\\C is broken',
        ])
        // As many runs as models, and one more.
        ->and($runs)->toBe([
            [],
            ['--except=App\\Models\\A'],
            ['--except=App\\Models\\A', '--except=App\\Models\\B'],
            ['--except=App\\Models\\A', '--except=App\\Models\\B', '--except=App\\Models\\C'],
        ]);
});

it('says whether a registered class loader answers from its class map alone', function (): void {
    $probe = app(PolicyProbe::class);

    expect($probe->classmapIsAuthoritative())->toBeFalse();

    $loader = new ClassLoader('/srv/fin-protector-authoritative/vendor');
    $loader->setClassMapAuthoritative(true);
    $loader->register();

    try {
        expect($probe->classmapIsAuthoritative())->toBeTrue();
    } finally {
        $loader->unregister();
    }

    expect($probe->classmapIsAuthoritative())->toBeFalse();
});

it('says the class map lacks a class only where a loader is authoritative and no class map holds the class', function (): void {
    $probe = app(PolicyProbe::class);
    $class = 'App\\Policies\\Vendor\\Media\\MediaPolicy';

    // No loader is authoritative: PHP looks for the class's file, so no map lacks it.
    expect($probe->classmapIsAuthoritative())->toBeFalse()
        ->and($probe->classmapLacks($class))->toBeFalse();

    $loader = new ClassLoader('/srv/fin-protector-authoritative/vendor');
    $loader->setClassMapAuthoritative(true);
    $loader->register();

    $other = new ClassLoader('/srv/fin-protector-second/vendor');
    $other->register();

    try {
        expect($probe->classmapLacks($class))->toBeTrue()
            ->and($probe->classmapLacks('\\'.$class))->toBeTrue();

        // Another class in the map changes nothing, and neither does the class in another case: Composer looks the name up as it is written.
        $loader->addClassMap(['App\\Policies\\Vendor\\Media\\VideoPolicy' => '/srv/host/app/Policies/Vendor/Media/VideoPolicy.php', strtolower($class) => '/srv/host/app/Policies/Vendor/Media/MediaPolicy.php']);

        expect($probe->classmapLacks($class))->toBeTrue()
            // The question asked no loader for the class's file: a loader that was asked remembers the class as not found.
            ->and((new ReflectionProperty(ClassLoader::class, 'missingClasses'))->getValue($other))->toBe([])
            ->and((new ReflectionProperty(ClassLoader::class, 'missingClasses'))->getValue($loader))->toBe([]);

        // The map of a loader that is not authoritative holds the class: some registered loader finds it.
        $other->addClassMap([$class => '/srv/host/app/Policies/Vendor/Media/MediaPolicy.php']);

        expect($probe->classmapLacks($class))->toBeFalse()
            ->and($probe->classmapLacks('\\'.$class))->toBeFalse();

        $other->unregister();

        expect($probe->classmapLacks($class))->toBeTrue();

        // The authoritative loader's own map holds it.
        $loader->addClassMap([$class => '/srv/host/app/Policies/Vendor/Media/MediaPolicy.php']);

        expect($probe->classmapLacks($class))->toBeFalse()
            ->and($probe->classmapLacks('App\\Policies\\Vendor\\Media\\AudioPolicy'))->toBeTrue();
    } finally {
        $other->unregister();
        $loader->unregister();
    }

    expect($probe->classmapLacks($class))->toBeFalse()
        ->and(class_exists($class, false))->toBeFalse();
});
