<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Generator\HostLayout;
use FinityLabs\FinProtector\Generator\PlanLines;
use FinityLabs\FinProtector\Generator\PolicyPlan;

/**
 * A plan as the line a run prints for it, and the plans of a run as its
 * closing count: the sentences of the command, as plain strings.
 *
 * Every plan here is made by hand, so each sentence is pinned without a
 * host tree and without a run. The layout is a made-up project: a path is
 * only ever turned into its form from the project root.
 */
beforeEach(function (): void {
    app()->instance(HostLayout::class, new HostLayout(
        basePath: '/srv/host',
        appPath: '/srv/host/app',
        appNamespace: 'App\\',
        vendorPaths: ['/srv/host/vendor'],
    ));
});

/**
 * The plans this file reads, each under a name.
 *
 * @return array<string, PolicyPlan>
 */
function finProtectorLinePlans(): array
{
    $methods = static function (array $names): array {
        $texts = [];

        foreach ($names as $name) {
            $texts[$name] = "public function {$name}(AuthUser \$authUser): bool\n{\n    return \$authUser->can('post.{$name}');\n}";
        }

        return $texts;
    };

    $model = 'App\\Models\\Post';
    $policy = 'App\\Policies\\PostPolicy';
    $file = '/srv/host/app/Policies/PostPolicy.php';
    $media = 'Acme\\Media\\Models\\Media';
    $old = ['viewAny' => 'public function viewAny(User $user): bool { return true; }', 'view' => 'public function view(User $user): bool { return false; }'];

    return [
        'a new file' => new PolicyPlan($model, PlanAction::Create, $policy, $file, add: $methods(['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny', 'publish', 'archive']), result: '<?php'),
        'a new file with one method' => new PolicyPlan($model, PlanAction::Create, $policy, $file, add: $methods(['viewAny']), result: '<?php'),
        'methods added' => new PolicyPlan($model, PlanAction::Add, $policy, $file, add: $methods(['publish', 'archive']), source: '<?php', result: '<?php'),
        'methods replaced' => new PolicyPlan($model, PlanAction::Replace, $policy, $file, replace: $methods(['viewAny', 'view']), old: $old, source: '<?php', result: '<?php'),
        'methods replaced and added' => new PolicyPlan($model, PlanAction::Replace, $policy, $file, add: $methods(['publish']), replace: $methods(['viewAny', 'view']), old: $old, source: '<?php', result: '<?php'),
        'a kept policy' => new PolicyPlan($model, PlanAction::Keep, $policy, $file, source: '<?php'),
        'a kept policy with a note' => new PolicyPlan($model, PlanAction::Keep, $policy, $file, notes: ['view does not name post.view', 'archive is for an ability no resource declares'], source: '<?php'),
        'a kept policy that is not in force' => new PolicyPlan($media, PlanAction::Keep, 'App\\Policies\\Vendor\\Media\\MediaPolicy', '/srv/host/app/Policies/Vendor/Media/MediaPolicy.php', notes: ["not in force: Laravel gives no policy for {$media}: register it with Gate::policy()"], source: '<?php', package: 'acme/media'),
        'a kept policy with a refusal' => new PolicyPlan($model, PlanAction::Keep, $policy, $file, refused: ['publish has two keys (a.publish, b.publish): no method'], source: '<?php'),
        'a kept policy with an aside' => new PolicyPlan($model, PlanAction::Keep, $policy, $file, asides: ['it has a before() method, which may answer first'], source: '<?php'),
        'a kept policy in a package' => new PolicyPlan($media, PlanAction::Keep, 'Acme\\Media\\Policies\\MediaPolicy', package: 'acme/media'),
        'a skipped model' => new PolicyPlan($model, PlanAction::Skip, refused: ['app/Policies/PostPolicy.php does not parse: syntax error, unexpected token "}" on line 9', 'before cannot be a method name'], notes: ['a note after the reasons']),
        'a skipped report' => new PolicyPlan($media, PlanAction::Skip, 'Acme\\Media\\Policies\\MediaPolicy', notes: ['policy Acme\\Media\\Policies\\MediaPolicy is in a package (acme/media) and is not edited', 'it lacks deleteAny'], package: 'acme/media'),
        'a plan that was not written' => new PolicyPlan($model, PlanAction::Skip, $policy, $file, add: $methods(['publish']), refused: ['not written: the file is not writable'], source: '<?php'),
        'a resource without its model' => new PolicyPlan('App\\Filament\\Resources\\GhostResource', PlanAction::Skip, refused: ['its model class does not exist']),
        'a new file with all there is to say' => new PolicyPlan(
            $model,
            PlanAction::Create,
            $policy,
            $file,
            add: $methods(['viewAny', 'view']),
            notes: ["until now App\\Policies\\PostPolicy, the policy of {$model}, answered", 'a second note'],
            warnings: ['app/Policies/News/PostPolicy.php looks like this model\'s policy from before a move'],
            asides: ['$authUser is typed with the contract Illuminate\\Contracts\\Auth\\Access\\Authorizable: App\\Models\\Clerk does not extend Illuminate\\Foundation\\Auth\\User'],
            refused: ['publish has two keys (a.publish, b.publish): no method'],
            result: '<?php',
        ),
        'a model that looks moved' => new PolicyPlan('App\\Models\\Blog\\Post', PlanAction::Create, 'App\\Policies\\Blog\\PostPolicy', '/srv/host/app/Policies/Blog/PostPolicy.php', add: $methods(['viewAny']), warnings: ['app/Policies/News/PostPolicy.php looks like this model\'s policy from before a move'], result: '<?php'),
    ];
}

it('names its three kinds of run', function (): void {
    expect([PlanLines::RUN, PlanLines::DRY_RUN, PlanLines::PRODUCTION])->toBe(['run', 'dry-run', 'production']);
});

it('words a plan\'s line by what the run does with it: the first word, the file from the project root or the model, and the detail', function (string $plan, string $mode, string $left, string $right): void {
    $line = app(PlanLines::class)->line(finProtectorLinePlans()[$plan], $mode);

    expect($line['left'])->toBe($left)
        ->and($line['right'])->toBe($right);
})->with([
    'a new file, written' => ['a new file', 'run', 'Created app/Policies/PostPolicy.php', '8 methods'],
    'a new file, in a dry run' => ['a new file', 'dry-run', 'Would create app/Policies/PostPolicy.php', '8 methods'],
    'a new file, in production' => ['a new file', 'production', 'Missing app/Policies/PostPolicy.php', 'not created in production: 8 methods'],
    'one method, written' => ['a new file with one method', 'run', 'Created app/Policies/PostPolicy.php', '1 method'],
    'one method, in a dry run' => ['a new file with one method', 'dry-run', 'Would create app/Policies/PostPolicy.php', '1 method'],
    'one method, in production' => ['a new file with one method', 'production', 'Missing app/Policies/PostPolicy.php', 'not created in production: 1 method'],
    'methods added, written' => ['methods added', 'run', 'Added app/Policies/PostPolicy.php', 'publish, archive'],
    'methods added, in a dry run' => ['methods added', 'dry-run', 'Would add app/Policies/PostPolicy.php', 'publish, archive'],
    'methods added, in production' => ['methods added', 'production', 'Missing app/Policies/PostPolicy.php', 'not added in production: publish, archive'],
    'methods replaced, written' => ['methods replaced', 'run', 'Replaced app/Policies/PostPolicy.php', 'viewAny, view'],
    'methods replaced, in a dry run' => ['methods replaced', 'dry-run', 'Would replace app/Policies/PostPolicy.php', 'viewAny, view'],
    'methods replaced, in production' => ['methods replaced', 'production', 'Missing app/Policies/PostPolicy.php', 'not replaced in production: viewAny, view'],
    'replaced and added, written' => ['methods replaced and added', 'run', 'Replaced app/Policies/PostPolicy.php', 'viewAny, view; added publish'],
    'replaced and added, in a dry run' => ['methods replaced and added', 'dry-run', 'Would replace app/Policies/PostPolicy.php', 'viewAny, view; added publish'],
    'replaced and added, in production' => ['methods replaced and added', 'production', 'Missing app/Policies/PostPolicy.php', 'not replaced in production: viewAny, view; not added in production: publish'],
    'kept, in a run' => ['a kept policy', 'run', 'Kept app/Policies/PostPolicy.php', 'nothing to add'],
    'kept, in a dry run' => ['a kept policy', 'dry-run', 'Kept app/Policies/PostPolicy.php', 'nothing to add'],
    'kept, in production' => ['a kept policy', 'production', 'Kept app/Policies/PostPolicy.php', 'nothing to add'],
    'skipped, in a run' => ['a resource without its model', 'run', 'Skipped App\\Filament\\Resources\\GhostResource', 'its model class does not exist'],
    'skipped, in a dry run' => ['a resource without its model', 'dry-run', 'Skipped App\\Filament\\Resources\\GhostResource', 'its model class does not exist'],
    'skipped, in production' => ['a resource without its model', 'production', 'Skipped App\\Filament\\Resources\\GhostResource', 'its model class does not exist'],
]);

it('puts what was refused and then the notes after the detail, joined by a semicolon, and the asides only for a run that asks for more', function (): void {
    $lines = app(PlanLines::class);
    $plans = finProtectorLinePlans();
    $plan = $plans['a new file with all there is to say'];

    $said = '2 methods; publish has two keys (a.publish, b.publish): no method; until now App\\Policies\\PostPolicy, the policy of App\\Models\\Post, answered; a second note';
    $aside = '$authUser is typed with the contract Illuminate\\Contracts\\Auth\\Access\\Authorizable: App\\Models\\Clerk does not extend Illuminate\\Foundation\\Auth\\User';

    expect($lines->line($plan)['right'])->toBe($said)
        ->and($lines->line($plan, 'run', true)['right'])->toBe($said.'; '.$aside)
        ->and($lines->line($plan, 'dry-run')['right'])->toBe($said)
        ->and($lines->line($plan, 'dry-run', true)['right'])->toBe($said.'; '.$aside)
        ->and($lines->line($plan, 'production')['right'])->toBe('not created in production: '.$said)
        // A skipped model's detail is what was refused. Its notes follow.
        ->and($lines->line($plans['a skipped model'])['right'])->toBe('app/Policies/PostPolicy.php does not parse: syntax error, unexpected token "}" on line 9; before cannot be a method name; a note after the reasons')
        ->and($lines->line($plans['a skipped report'])['right'])->toBe('policy Acme\\Media\\Policies\\MediaPolicy is in a package (acme/media) and is not edited; it lacks deleteAny')
        // A kept policy with something to say says that, and not that nothing is to add.
        ->and($lines->line($plans['a kept policy with a note'])['right'])->toBe('view does not name post.view; archive is for an ability no resource declares')
        ->and($lines->line($plans['a kept policy with a refusal'])['right'])->toBe('publish has two keys (a.publish, b.publish): no method')
        ->and($lines->line($plans['a kept policy with an aside'])['right'])->toBe('nothing to add')
        ->and($lines->line($plans['a kept policy with an aside'], 'run', true)['right'])->toBe('nothing to add; it has a before() method, which may answer first');
});

it('shows a kept policy with nothing to say only to a run that asks for more, and every other line always', function (string $plan, bool $quiet): void {
    $lines = app(PlanLines::class);

    foreach (['run', 'dry-run', 'production'] as $mode) {
        expect($lines->line(finProtectorLinePlans()[$plan], $mode)['quiet'])->toBe($quiet, $mode)
            ->and($lines->line(finProtectorLinePlans()[$plan], $mode, true)['quiet'])->toBe($quiet, $mode.', verbose');
    }
})->with([
    'a kept policy' => ['a kept policy', true],
    'a kept policy in a package' => ['a kept policy in a package', true],
    'a kept policy with an aside' => ['a kept policy with an aside', true],
    'a kept policy with a note' => ['a kept policy with a note', false],
    'a kept policy that is not in force' => ['a kept policy that is not in force', false],
    'a kept policy with a refusal' => ['a kept policy with a refusal', false],
    'a new file' => ['a new file', false],
    'methods added' => ['methods added', false],
    'methods replaced' => ['methods replaced', false],
    'a skipped model' => ['a skipped model', false],
    'a skipped report' => ['a skipped report', false],
    'a plan that was not written' => ['a plan that was not written', false],
]);

it('names the model where a line is about no file of the app: a kept policy in a package, and every skipped model', function (): void {
    $lines = app(PlanLines::class);
    $plans = finProtectorLinePlans();

    expect($lines->line($plans['a kept policy in a package'])['left'])->toBe('Kept Acme\\Media\\Models\\Media')
        ->and($lines->line($plans['a kept policy that is not in force'])['left'])->toBe('Kept app/Policies/Vendor/Media/MediaPolicy.php')
        ->and($lines->line($plans['a skipped model'])['left'])->toBe('Skipped App\\Models\\Post')
        ->and($lines->line($plans['a skipped report'])['left'])->toBe('Skipped Acme\\Media\\Models\\Media')
        // A plan the applier could not write still names its file. Its line is about the model: nothing was written there.
        ->and($lines->line($plans['a plan that was not written'])['left'])->toBe('Skipped App\\Models\\Post')
        ->and($lines->line($plans['a plan that was not written'])['right'])->toBe('not written: the file is not writable');
});

it('ends no column with a full stop, a colon, a question mark or an exclamation mark, which the line\'s component would drop without a word', function (): void {
    $lines = app(PlanLines::class);
    $columns = 0;

    foreach (finProtectorLinePlans() as $name => $plan) {
        foreach (['run', 'dry-run', 'production'] as $mode) {
            foreach ([false, true] as $verbose) {
                $line = $lines->line($plan, $mode, $verbose);

                expect($line['left'])->not->toMatch('/[.:?!]$/', "{$name}, {$mode}")
                    ->and($line['right'])->not->toMatch('/[.:?!]$/', "{$name}, {$mode}")
                    ->and($line['left'])->not->toBe('')
                    ->and($line['right'])->not->toBe('');

                $columns += 2;
            }
        }

        $warning = $lines->warning($plan);

        if ($warning !== null) {
            expect($warning['left'])->not->toMatch('/[.:?!]$/', $name)
                ->and($warning['right'])->not->toMatch('/[.:?!]$/', $name);

            $columns += 2;
        }
    }

    expect($columns)->toBe(count(finProtectorLinePlans()) * 12 + 4);
});

it('counts every model once by its line\'s first word, in the words of the kind of run', function (string $mode, string $count): void {
    $plans = finProtectorLinePlans();

    $run = [
        $plans['a new file'],
        $plans['methods added'],
        $plans['methods replaced'],
        $plans['a kept policy'],
        $plans['a kept policy in a package'],
        $plans['a resource without its model'],
    ];

    expect(app(PlanLines::class)->count($run, $mode))->toBe($count);
})->with([
    'a run' => ['run', '6 models: 1 created, 1 added to, 1 replaced, 2 kept, 1 skipped. 1 to look at.'],
    'a dry run' => ['dry-run', '6 models: 1 to create, 1 to add to, 1 to replace in, 2 kept, 1 skipped. 1 to look at.'],
    'production' => ['production', '6 models: 3 missing, 2 kept, 1 skipped. 1 to look at.'],
]);

it('prints every number of the count also when it is 0, says model for one, and adds up to the number of plans', function (): void {
    $lines = app(PlanLines::class);
    $plans = finProtectorLinePlans();
    $kept = $plans['a kept policy'];

    expect($lines->count([$kept, $kept]))->toBe('2 models: 0 created, 0 added to, 0 replaced, 2 kept, 0 skipped.')
        ->and($lines->count([$kept, $kept], 'dry-run'))->toBe('2 models: 0 to create, 0 to add to, 0 to replace in, 2 kept, 0 skipped.')
        ->and($lines->count([$kept, $kept], 'production'))->toBe('2 models: 0 missing, 2 kept, 0 skipped.')
        ->and($lines->count([$kept]))->toBe('1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped.')
        ->and($lines->count([$plans['a new file']], 'dry-run'))->toBe('1 model: 1 to create, 0 to add to, 0 to replace in, 0 kept, 0 skipped.')
        ->and($lines->count([$plans['a new file']], 'production'))->toBe('1 model: 1 missing, 0 kept, 0 skipped.')
        ->and($lines->count([]))->toBe('0 models: 0 created, 0 added to, 0 replaced, 0 kept, 0 skipped.');

    // Over every plan of this file, in each kind of run: the numbers after the colon add up to the number before it.
    $all = array_values($plans);

    foreach (['run', 'dry-run', 'production'] as $mode) {
        $count = $lines->count($all, $mode);

        preg_match('/^(\d+) models: (.+?)\.( \d+ to look at\.)?$/', $count, $parts);
        preg_match_all('/\d+/', $parts[2] ?? '', $numbers);

        expect($parts)->not->toBe([], $count)
            ->and((int) $parts[1])->toBe(count($all))
            ->and(array_sum(array_map('intval', $numbers[0])))->toBe(count($all), $count);
    }
});

it('says how many models are to look at: each one with a note, a refusal or a warning, and each one the check after the write named, once', function (): void {
    $lines = app(PlanLines::class);
    $plans = finProtectorLinePlans();

    // Each plan of a run is another model's.
    $kept = $plans['a kept policy']->with(model: 'App\\Models\\Order');
    $noted = $plans['a kept policy that is not in force'];
    $refused = $plans['a kept policy with a refusal']->with(model: 'App\\Models\\Invoice');
    $moved = $plans['a model that looks moved'];
    $aside = $plans['a kept policy with an aside']->with(model: 'App\\Models\\Comment');
    $reported = $plans['a skipped report']->with(model: 'Acme\\Media\\Models\\Folder');

    expect($lines->count([$kept, $noted]))->toEndWith(' skipped. 1 to look at.')
        ->and($lines->count([$kept, $refused]))->toEndWith(' skipped. 1 to look at.')
        ->and($lines->count([$kept, $moved]))->toEndWith(' skipped. 1 to look at.')
        ->and($lines->count([$noted, $refused, $moved, $reported]))->toEndWith(' skipped. 4 to look at.')
        // An aside is no note: it is said only to a run that asks for more.
        ->and($lines->count([$kept, $aside]))->toEndWith(' skipped.')
        // A model the check named counts, and a model that has a note already is not counted twice for it.
        ->and($lines->count([$kept, $plans['a new file']], 'run', ['App\\Models\\Post']))->toBe('2 models: 1 created, 0 added to, 0 replaced, 1 kept, 0 skipped. 1 to look at.')
        ->and($lines->count([$noted, $kept], 'run', ['Acme\\Media\\Models\\Media']))->toBe('2 models: 0 created, 0 added to, 0 replaced, 2 kept, 0 skipped. 1 to look at.')
        ->and($lines->count([$noted, $plans['a new file']], 'run', ['App\\Models\\Post', 'App\\Models\\Post']))->toEndWith(' skipped. 2 to look at.')
        // The plan with everything to say is one model too.
        ->and($lines->count([$plans['a new file with all there is to say']], 'dry-run'))->toBe('1 model: 1 to create, 0 to add to, 0 to replace in, 0 kept, 0 skipped. 1 to look at.');
});

it('gives a model that looks moved a line of its own for above its plan\'s line, and keeps the sentence off that line', function (): void {
    $lines = app(PlanLines::class);
    $plans = finProtectorLinePlans();
    $moved = $plans['a model that looks moved'];

    expect($lines->warning($plans['a new file']))->toBeNull()
        ->and($lines->warning($plans['a kept policy with a note']))->toBeNull()
        ->and($lines->warning($moved))->toBe([
            'left' => 'Looks moved App\\Models\\Blog\\Post',
            'right' => 'app/Policies/News/PostPolicy.php looks like this model\'s policy from before a move',
        ])
        // More than one, should a plan ever hold two.
        ->and($lines->warning($moved->with(warnings: ['one', 'two']))['right'])->toBe('one; two');

    // The plan's own line is the line of any new file, in each kind of run, and the model is one to look at in each.
    foreach (['run' => 'Created', 'dry-run' => 'Would create', 'production' => 'Missing'] as $mode => $word) {
        $line = $lines->line($moved, $mode, true);

        expect($line['left'])->toBe($word.' app/Policies/Blog/PostPolicy.php')
            ->and($line['right'])->not->toContain('looks like')
            ->and($line['quiet'])->toBeFalse()
            ->and($lines->count([$moved], $mode))->toEndWith(' skipped. 1 to look at.');
    }
});

it('gives the methods a forced run would replace as they stand, each under its name and four blanks in, in the order they are replaced', function (): void {
    $lines = app(PlanLines::class);

    $viewAny = "public function viewAny(User \$user): bool\n    {\n        return true;\n    }";
    $view = "public function view(User \$user, Post \$post): bool\n    {\n        if (\$post->draft) {\n            return false;\n        }\n\n        return \$user->can('post.view');\n    }";

    $source = "<?php\n\nclass PostPolicy\n{\n    // A comment above is not the method's.\n    {$view}\n\n    {$viewAny}\n}\n";

    $plan = new PolicyPlan(
        'App\\Models\\Post',
        PlanAction::Replace,
        'App\\Policies\\PostPolicy',
        '/srv/host/app/Policies/PostPolicy.php',
        replace: ['viewAny' => 'new', 'view' => 'new'],
        old: ['view' => $view, 'viewAny' => $viewAny],
        source: $source,
        result: '<?php',
    );

    // Each line is the file's own line, four blanks in: the first line of a method has its place in the file again.
    expect($lines->standing($plan))->toBe([
        'viewAny, as it stands:',
        '        public function viewAny(User $user): bool',
        '        {',
        '            return true;',
        '        }',
        'view, as it stands:',
        '        public function view(User $user, Post $post): bool',
        '        {',
        '            if ($post->draft) {',
        '                return false;',
        '            }',
        '    ',
        '            return $user->can(\'post.view\');',
        '        }',
    ]);

    // A file with tabs and with the line ends of another system is read the same way.
    $tabbed = "public function viewAny(User \$user): bool\r\n\t{\r\n\t\treturn true;\r\n\t}";

    expect($lines->standing($plan->with(replace: ['viewAny' => 'new'], old: ['viewAny' => $tabbed], source: "<?php\r\n\r\nclass PostPolicy\r\n{\r\n\t{$tabbed}\r\n}\r\n")))->toBe([
        'viewAny, as it stands:',
        "    \tpublic function viewAny(User \$user): bool",
        "    \t{",
        "    \t\treturn true;",
        "    \t}",
    ])
        // A method that shares its first line with something else, and a plan with no source, start at the method.
        ->and($lines->standing($plan->with(replace: ['viewAny' => 'new'], old: ['viewAny' => 'public function viewAny(): bool { return true; }'], source: "<?php\nclass P { public function viewAny(): bool { return true; } }\n")))->toBe([
            'viewAny, as it stands:',
            '    public function viewAny(): bool { return true; }',
        ])
        ->and($lines->standing($plan->with(replace: ['viewAny' => 'new'], old: ['viewAny' => $viewAny], source: null)))->toBe([
            'viewAny, as it stands:',
            '    public function viewAny(User $user): bool',
            '        {',
            '            return true;',
            '        }',
        ])
        // Nothing replaced, nothing shown.
        ->and($lines->standing(finProtectorLinePlans()['methods added']))->toBe([])
        ->and($lines->standing(finProtectorLinePlans()['a kept policy']))->toBe([]);
});
