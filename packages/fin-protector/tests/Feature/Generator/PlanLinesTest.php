<?php

declare(strict_types=1);

use FinityLabs\FinProtector\Enums\PlanAction;
use FinityLabs\FinProtector\Enums\RegistrationState;
use FinityLabs\FinProtector\Enums\RowsState;
use FinityLabs\FinProtector\Generator\HostLayout;
use FinityLabs\FinProtector\Generator\PlanLines;
use FinityLabs\FinProtector\Generator\PolicyPlan;
use FinityLabs\FinProtector\Generator\Registration;
use FinityLabs\FinProtector\Generator\RegistrationPlan;
use FinityLabs\FinProtector\Generator\RowPlan;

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
        'a kept policy that is not in force' => new PolicyPlan($media, PlanAction::Keep, 'App\\Policies\\Vendor\\Media\\MediaPolicy', '/srv/host/app/Policies/Vendor/Media/MediaPolicy.php', source: '<?php', package: 'acme/media', notInForce: "not in force: Laravel gives no policy for {$media}"),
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

/**
 * The row plans this file reads, each under a name: one guard's rows as a
 * run found them, and as a run left them.
 *
 * @return array<string, RowPlan>
 */
function finProtectorLineRowPlans(): array
{
    $due = ['post.create', 'post.update', 'post.view'];
    $twins = ['post.viewAny' => 'Post.ViewAny'];
    $refused = ['bad|key' => ['character', '|'], '2024' => ['digits', '2024']];

    return [
        'rows due' => new RowPlan('web', due: $due, own: ['post.delete' => 7]),
        'rows created' => new RowPlan('web', due: $due, own: ['post.delete' => 7], created: $due, existed: []),
        'one row due' => new RowPlan('web', due: ['post.view']),
        'one row created' => new RowPlan('web', due: ['post.view'], created: ['post.view'], existed: []),
        'rows due, with a twin and refused keys' => new RowPlan('web', due: $due, twins: $twins, refused: $refused),
        'rows created, with a twin and refused keys' => new RowPlan('web', due: $due, twins: $twins, refused: $refused, created: $due, existed: []),
        'a twin and nothing due' => new RowPlan('web', own: ['post.view' => 3], twins: $twins),
        'a refused key and nothing due' => new RowPlan('counter', refused: ['bad|key' => ['character', '|']], created: [], existed: []),
        'nothing due' => new RowPlan('counter', own: ['post.view' => 3]),
        'nothing due, applied' => new RowPlan('counter', own: ['post.view' => 3], created: [], existed: []),
        'a row another request made' => new RowPlan('web', due: ['post.view', 'post.update'], created: ['post.update'], existed: ['post.view']),
        'a twin found at the write' => new RowPlan('web', due: ['post.view', 'Post.View'], twins: ['Post.View' => 'post.view'], created: ['post.view'], existed: []),
        'no tables' => new RowPlan('web', RowsState::NoTables),
        'no database' => new RowPlan('web', RowsState::NoDatabase, 'SQLSTATE[HY000] [2002] Connection refused (Connection: mysql, SQL: select 1).'),
        'a failed write' => new RowPlan('web', due: $due, twins: $twins, refused: $refused, failed: 'SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed.'),
    ];
}

it('words a guard\'s rows in one line: what was created or would be, what is stored in another spelling and what is refused, or why no row was looked at or made', function (string $plan, string $mode, string $right): void {
    $lines = app(PlanLines::class)->rows(finProtectorLineRowPlans()[$plan], $mode);

    expect($lines[0]['left'])->toBe('Rows '.finProtectorLineRowPlans()[$plan]->guard)
        ->and($lines[0]['right'])->toBe($right)
        ->and($lines[0]['quiet'])->toBeFalse();
})->with([
    'created' => ['rows created', 'run', '3 created'],
    'would be created' => ['rows due', 'dry-run', '3 would be created'],
    'one created' => ['one row created', 'run', '1 created'],
    'one would be created' => ['one row due', 'dry-run', '1 would be created'],
    'created, in production' => ['rows created', 'production', '3 created'],
    'created, with a twin and refused keys' => ['rows created, with a twin and refused keys', 'run', '3 created, 1 stored in another spelling, 2 refused'],
    'would be created, with a twin and refused keys' => ['rows due, with a twin and refused keys', 'dry-run', '3 would be created, 1 stored in another spelling, 2 refused'],
    'a twin and nothing due' => ['a twin and nothing due', 'dry-run', '0 would be created, 1 stored in another spelling'],
    'a refused key and nothing due' => ['a refused key and nothing due', 'run', '0 created, 1 refused'],
    // What the write found counts: a row another request made is not created, and a second spelling of a new name is a twin.
    'a row another request made' => ['a row another request made', 'run', '1 created'],
    'a twin found at the write' => ['a twin found at the write', 'run', '1 created, 1 stored in another spelling'],
    'skipped, no tables' => ['no tables', 'run', 'skipped: the permission tables are missing'],
    'skipped, no database' => ['no database', 'run', 'skipped: SQLSTATE[HY000] [2002] Connection refused (Connection: mysql, SQL: select 1)'],
    'not looked at, no tables' => ['no tables', 'dry-run', 'not looked at: the permission tables are missing'],
    'not looked at, no database' => ['no database', 'dry-run', 'not looked at: SQLSTATE[HY000] [2002] Connection refused (Connection: mysql, SQL: select 1)'],
    'not created' => ['a failed write', 'run', 'not created: SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed'],
]);

it('shows a guard with nothing to create and nothing to name only to a run that asks for more', function (): void {
    $lines = app(PlanLines::class);
    $plans = finProtectorLineRowPlans();
    $nothing = ['left' => 'Rows counter', 'right' => 'nothing to create', 'quiet' => true];

    expect($lines->rows($plans['nothing due'], 'dry-run'))->toBe([$nothing])
        ->and($lines->rows($plans['nothing due, applied']))->toBe([$nothing])
        ->and($lines->rows($plans['nothing due, applied'], 'production'))->toBe([$nothing])
        // A guard with a key to name is always shown, also where nothing is due.
        ->and($lines->rows($plans['a twin and nothing due'], 'dry-run')[0]['quiet'])->toBeFalse()
        ->and($lines->rows($plans['a refused key and nothing due'])[0]['quiet'])->toBeFalse()
        // And so is a guard whose rows could not be looked at or made.
        ->and($lines->rows($plans['no tables']))->toBe([['left' => 'Rows web', 'right' => 'skipped: the permission tables are missing', 'quiet' => false]])
        ->and($lines->rows($plans['no database'], 'dry-run'))->toHaveCount(1);
});

it('lists each key on a line of its own for a run that asks for more: Row', function (): void {
    $lines = app(PlanLines::class);
    $plans = finProtectorLineRowPlans();

    expect($lines->rows($plans['rows created']))->toBe([
        ['left' => 'Rows web', 'right' => '3 created', 'quiet' => false],
        ['left' => 'Row post.create', 'right' => 'created on web', 'quiet' => true],
        ['left' => 'Row post.update', 'right' => 'created on web', 'quiet' => true],
        ['left' => 'Row post.view', 'right' => 'created on web', 'quiet' => true],
    ])
        ->and($lines->rows($plans['rows due'], 'dry-run'))->toBe([
            ['left' => 'Rows web', 'right' => '3 would be created', 'quiet' => false],
            ['left' => 'Row post.create', 'right' => 'would be created on web', 'quiet' => true],
            ['left' => 'Row post.update', 'right' => 'would be created on web', 'quiet' => true],
            ['left' => 'Row post.view', 'right' => 'would be created on web', 'quiet' => true],
        ])
        // Only a key the write created is listed: not one another request made, and none of a write that failed.
        ->and(array_column($lines->rows($plans['a row another request made']), 'left'))->toBe(['Rows web', 'Row post.update'])
        ->and(array_column($lines->rows($plans['a failed write']), 'left'))->not->toContain('Row post.create', 'Row post.update', 'Row post.view');
});

it('names a row stored in another spelling on a line of its own, in every kind of run: Twin', function (): void {
    $lines = app(PlanLines::class);
    $plans = finProtectorLineRowPlans();
    $twin = ['left' => 'Twin post.viewAny', 'right' => 'stored as Post.ViewAny on web: a check for post.viewAny finds no row', 'quiet' => false];

    expect($lines->rows($plans['a twin and nothing due'], 'dry-run'))->toBe([
        ['left' => 'Rows web', 'right' => '0 would be created, 1 stored in another spelling', 'quiet' => false],
        $twin,
    ])
        ->and($lines->rows($plans['a twin and nothing due']))->toContain($twin)
        ->and($lines->rows($plans['a twin and nothing due'], 'production'))->toContain($twin)
        ->and($lines->rows($plans['a failed write']))->toContain($twin)
        ->and($lines->rows($plans['a twin found at the write']))->toContain(['left' => 'Twin Post.View', 'right' => 'stored as post.view on web: a check for Post.View finds no row', 'quiet' => false]);
});

it('names a refused key with its reason on a line of its own, in every kind of run: Refused', function (string|int $key, array $refusal, string $left, string $right): void {
    $lines = app(PlanLines::class);
    $plan = new RowPlan('desk-guard', refused: [$key => $refusal]);
    $line = ['left' => $left, 'right' => $right, 'quiet' => false];

    expect($lines->rows($plan))->toBe([['left' => 'Rows desk-guard', 'right' => '0 created, 1 refused', 'quiet' => false], $line])
        ->and($lines->rows($plan, 'dry-run'))->toBe([['left' => 'Rows desk-guard', 'right' => '0 would be created, 1 refused', 'quiet' => false], $line])
        ->and($lines->rows($plan->with(failed: 'refused'))[1])->toBe($line);
})->with([
    'empty' => ['', ['empty', null], 'Refused', 'no row on desk-guard: the key is empty'],
    'digits' => [2024, ['digits', '2024'], 'Refused 2024', 'no row on desk-guard: the key is made of digits only'],
    'character' => ['a|b,c', ['character', ','], 'Refused a|b,c', 'no row on desk-guard: the key holds *, a comma or |'],
    'length' => [str_repeat('k', 300), ['length', 255], 'Refused '.str_repeat('k', 300), 'no row on desk-guard: the key is longer than 255 characters'],
    'case' => ['Export', ['case', 'EXPORT, export'], 'Refused Export', 'no row on desk-guard: it differs from EXPORT, export only by case'],
]);

it('gives a guard\'s lines in the order Rows, Row, Twin, Refused, and ends no column of them with a full stop or a colon', function (): void {
    $lines = app(PlanLines::class);
    $plans = finProtectorLineRowPlans();

    expect(array_column($lines->rows($plans['rows created, with a twin and refused keys']), 'left'))->toBe([
        'Rows web', 'Row post.create', 'Row post.update', 'Row post.view', 'Twin post.viewAny', 'Refused bad|key', 'Refused 2024',
    ])
        ->and(array_column($lines->rows($plans['rows due, with a twin and refused keys'], 'dry-run'), 'quiet'))->toBe([false, true, true, true, false, false, false])
        ->and(array_column($lines->rows($plans['a failed write']), 'left'))->toBe(['Rows web', 'Twin post.viewAny', 'Refused bad|key', 'Refused 2024']);

    foreach ($plans as $name => $plan) {
        foreach (['run', 'dry-run', 'production'] as $mode) {
            foreach ($lines->rows($plan, $mode) as $line) {
                expect($line['left'])->not->toMatch('/[.:?!]$/', "{$name}, {$mode}")
                    ->and($line['right'])->not->toMatch('/[.:?!]$/', "{$name}, {$mode}")
                    ->and($line['right'])->not->toBe('');
            }
        }
    }
});

it('counts the row lines to look at: each Twin and each Refused line, and none for a guard that was not looked at', function (): void {
    $lines = app(PlanLines::class);
    $plans = finProtectorLineRowPlans();

    expect($lines->rowsToLookAt([]))->toBe(0)
        ->and($lines->rowsToLookAt([$plans['rows due'], $plans['nothing due']]))->toBe(0)
        ->and($lines->rowsToLookAt([$plans['a twin and nothing due']]))->toBe(1)
        ->and($lines->rowsToLookAt([$plans['rows created, with a twin and refused keys'], $plans['a refused key and nothing due'], $plans['nothing due']]))->toBe(4)
        ->and($lines->rowsToLookAt([$plans['a failed write']]))->toBe(3)
        ->and($lines->rowsToLookAt([$plans['no tables'], $plans['no database']]))->toBe(0);
});

it('closes a row run on its count: the rows created, the rows to create after a dry run, or that there are none, and then the lines to look at', function (): void {
    $lines = app(PlanLines::class);
    $plans = finProtectorLineRowPlans();

    expect($lines->rowCount([$plans['rows created'], $plans['one row created']]))->toBe('4 rows created.')
        ->and($lines->rowCount([$plans['one row created'], $plans['nothing due, applied']]))->toBe('1 row created.')
        ->and($lines->rowCount([$plans['rows due'], $plans['one row due']], 'dry-run'))->toBe('4 rows to create.')
        ->and($lines->rowCount([$plans['one row due'], $plans['nothing due']], 'dry-run'))->toBe('1 row to create.')
        ->and($lines->rowCount([$plans['nothing due, applied']]))->toBe('No rows to create.')
        ->and($lines->rowCount([$plans['nothing due']], 'dry-run'))->toBe('No rows to create.')
        ->and($lines->rowCount([]))->toBe('No rows to create.')
        // A run in production creates rows: it counts as any real run.
        ->and($lines->rowCount([$plans['rows created']], 'production'))->toBe('3 rows created.')
        ->and($lines->rowCount([$plans['rows created, with a twin and refused keys'], $plans['nothing due, applied']]))->toBe('3 rows created. 3 to look at.')
        ->and($lines->rowCount([$plans['rows due, with a twin and refused keys']], 'dry-run'))->toBe('3 rows to create. 3 to look at.')
        ->and($lines->rowCount([$plans['a twin and nothing due']], 'dry-run'))->toBe('No rows to create. 1 to look at.')
        ->and($lines->rowCount([$plans['a refused key and nothing due']]))->toBe('No rows to create. 1 to look at.')
        // Rows were due and none was made: that is not "none to create".
        ->and($lines->rowCount([$plans['a failed write']]))->toBe('0 rows created. 3 to look at.')
        ->and($lines->rowCount([$plans['a row another request made']]))->toBe('1 row created.');
});

// ---- the registration's lines, the note, the waiting phrase ---------------------------------------------------------

/**
 * A registration plan made by hand for the made-up project: the lines
 * given, how the entry stands, and who waits.
 *
 * @param  list<Registration>  $lines
 * @param  array<string, list<string>>  $waiting
 */
function finProtectorLineRegistration(array $lines = [], ?RegistrationState $entry = null, ?string $entryReason = null, array $waiting = []): RegistrationPlan
{
    return new RegistrationPlan(
        registrations: $lines,
        providerClass: 'App\\Providers\\ProtectorPolicyServiceProvider',
        providerFile: '/srv/host/app/Providers/ProtectorPolicyServiceProvider.php',
        listFile: $entryReason === RegistrationPlan::NO_LIST ? null : '/srv/host/bootstrap/providers.php',
        entry: $entry,
        entryReason: $entryReason,
        waiting: $waiting,
    );
}

/**
 * The plans the note's tests read: a policy that is written and that
 * Laravel does not give for its model, as the planner hands it over, and
 * plans that have no such note.
 *
 * @return array<string, PolicyPlan>
 */
function finProtectorLineNoted(): array
{
    $media = 'Acme\\Media\\Models\\Media';
    $post = 'App\\Models\\Post';
    $method = ['viewAny' => "public function viewAny(AuthUser \$authUser): bool\n{\n    return \$authUser->can('media.viewAny');\n}"];

    return [
        'a package\'s' => new PolicyPlan($media, PlanAction::Keep, 'App\\Policies\\Vendor\\Media\\MediaPolicy', '/srv/host/app/Policies/Vendor/Media/MediaPolicy.php', source: '<?php', package: 'acme/media', notInForce: "not in force: Laravel gives no policy for {$media}"),
        'an app model\'s' => new PolicyPlan($post, PlanAction::Keep, 'App\\Policies\\PostPolicy', '/srv/host/app/Policies/PostPolicy.php', source: '<?php', notInForce: "not in force: Laravel gives no policy for {$post}"),
        'a package\'s, with more to say' => new PolicyPlan($media, PlanAction::Add, 'App\\Policies\\Vendor\\Media\\MediaPolicy', '/srv/host/app/Policies/Vendor/Media/MediaPolicy.php', add: $method, notes: ['view does not name media.view'], refused: ['publish has two keys (a.publish, b.publish): no method'], source: '<?php', result: '<?php', package: 'acme/media', notInForce: "not in force: Laravel gives no policy for {$media}"),
        'a new file for a package\'s model' => new PolicyPlan($media, PlanAction::Create, 'App\\Policies\\Vendor\\Media\\MediaPolicy', '/srv/host/app/Policies/Vendor/Media/MediaPolicy.php', add: $method, notes: ['a policy that only a panel registers is not seen from the console'], result: '<?php', package: 'acme/media'),
        'a new file for an app model' => new PolicyPlan($post, PlanAction::Create, 'App\\Policies\\PostPolicy', '/srv/host/app/Policies/PostPolicy.php', add: $method, result: '<?php'),
        'a kept policy with nothing to say' => new PolicyPlan($media, PlanAction::Keep, 'App\\Policies\\Vendor\\Media\\MediaPolicy', '/srv/host/app/Policies/Vendor/Media/MediaPolicy.php', source: '<?php', package: 'acme/media'),
    ];
}

it('ends a model\'s line with what the registration notes about that model, after the plan\'s own asides, and only for a run that asks for more', function (): void {
    $lines = app(PlanLines::class);
    $noted = finProtectorLineNoted();
    $kept = finProtectorLinePlans()['a kept policy with an aside'];

    $notRead = 'the host\'s policy guess could not be read';
    $notAsked = 'the host\'s policy guess could not be asked about App\\Models\\Post: the guess is closed';

    $bare = new RegistrationPlan;
    // The plan holds the notes under the model's name as a policy plan spells it. A line finds them whatever the case.
    $registration = new RegistrationPlan(asidesByModel: ['App\\Models\\Post' => [$notRead, $notAsked]]);
    $spelledOtherwise = new RegistrationPlan(asidesByModel: ['\\app\\models\\POST' => [$notRead]]);

    foreach (['run', 'dry-run', 'production'] as $mode) {
        $new = $noted['a new file for an app model'];

        // A run that does not ask reads the line as it is without the notes.
        expect($lines->line($new, $mode, false, $registration))->toBe($lines->line($new, $mode, false, $bare), $mode)
            ->and($lines->line($kept, $mode, false, $registration))->toBe($lines->line($kept, $mode, false, $bare), $mode)
            // A run that asks gets them at the line's end, in the plan's order.
            ->and($lines->line($new, $mode, true, $registration)['right'])->toBe($lines->line($new, $mode, true, $bare)['right'].'; '.$notRead.'; '.$notAsked, $mode)
            ->and($lines->line($new, $mode, true, $spelledOtherwise)['right'])->toBe($lines->line($new, $mode, true, $bare)['right'].'; '.$notRead, $mode)
            // Another model's line says nothing of them.
            ->and($lines->line($noted['a new file for a package\'s model'], $mode, true, $registration))->toBe($lines->line($noted['a new file for a package\'s model'], $mode, true, $bare), $mode);
    }

    // The plan's own asides come first. A kept policy with nothing else to say stays a line for a run that asks for more.
    expect($lines->line($kept, 'run', true, $registration)['right'])->toBe('nothing to add; it has a before() method, which may answer first; '.$notRead.'; '.$notAsked)
        ->and($lines->line($kept, 'run', true, $registration)['quiet'])->toBeTrue()
        ->and($lines->line($noted['a new file for an app model'], 'dry-run', true, $registration)['right'])->toBe('1 method; '.$notRead.'; '.$notAsked)
        // With no registration plan there is nothing to add to a line.
        ->and($lines->line($kept, 'run', true)['right'])->toBe('nothing to add; it has a before() method, which may answer first');
});

it('words the registration\'s lines: Registered, Would register, Listed, Would list, Not registered, Not listed in its two forms, and Missing in its two forms', function (): void {
    $lines = app(PlanLines::class);

    $media = 'Acme\\Media\\Models\\Media';
    $policy = 'App\\Policies\\Vendor\\Media\\MediaPolicy';
    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $entry = 'App\\Providers\\ProtectorPolicyServiceProvider::class';

    $due = finProtectorLineRegistration([new Registration($media, $policy, RegistrationState::Due)], RegistrationState::Due);

    expect($lines->registration($due, 'run'))->toBe([
        ['left' => "Registered {$media}", 'right' => "{$policy} in {$provider}", 'quiet' => false],
        ['left' => "Listed {$provider}", 'right' => 'bootstrap/providers.php', 'quiet' => false],
    ])
        ->and($lines->registration($due, 'dry-run'))->toBe([
            ['left' => "Would register {$media}", 'right' => "{$policy} in {$provider}", 'quiet' => false],
            ['left' => "Would list {$provider}", 'right' => 'bootstrap/providers.php', 'quiet' => false],
        ])
        // In production neither is written: each is a line about the provider's file.
        ->and($lines->registration($due, 'production'))->toBe([
            ['left' => "Missing {$provider}", 'right' => "not registered in production: {$media}", 'quiet' => false],
            ['left' => "Missing {$provider}", 'right' => 'not listed in production', 'quiet' => false],
        ]);

    // A call that cannot be written: the reason, then the call to add. The same in every kind of run, and no entry is asked for.
    $reason = 'app/Providers/ProtectorPolicyServiceProvider.php: boot() returns before its end';
    $blocked = finProtectorLineRegistration([new Registration($media, $policy, RegistrationState::Blocked, reason: $reason)]);
    $notRegistered = [['left' => "Not registered {$media}", 'right' => "{$reason}: add Gate::policy(\\{$media}::class, \\{$policy}::class); to a provider's boot()", 'quiet' => false]];

    expect($lines->registration($blocked, 'run'))->toBe($notRegistered)
        ->and($lines->registration($blocked, 'dry-run'))->toBe($notRegistered)
        ->and($lines->registration($blocked, 'production'))->toBe($notRegistered);

    // An entry that cannot be written: the reason, then the entry to add. A call that is there has no line.
    $there = [new Registration($media, $policy, RegistrationState::There)];
    $unread = finProtectorLineRegistration($there, RegistrationState::Blocked, 'bootstrap/providers.php returns no plain list');
    $notListed = [['left' => "Not listed {$provider}", 'right' => "bootstrap/providers.php returns no plain list: add {$entry} to bootstrap/providers.php", 'quiet' => false]];

    expect($lines->registration($unread, 'run'))->toBe($notListed)
        ->and($lines->registration($unread, 'dry-run'))->toBe($notListed)
        ->and($lines->registration($unread, 'production'))->toBe($notListed);

    // An app with no list: the entry goes to the config, by hand.
    $noList = finProtectorLineRegistration($there, RegistrationState::Blocked, RegistrationPlan::NO_LIST);

    expect($lines->registration($noList, 'run'))->toBe([
        ['left' => "Not listed {$provider}", 'right' => "there is no bootstrap/providers.php: add {$entry} to the providers list in config/app.php", 'quiet' => false],
    ])
        // A call and an entry that are there, and a call that names another class, have no line of the registration.
        ->and($lines->registration(finProtectorLineRegistration($there, RegistrationState::There), 'run'))->toBe([])
        ->and($lines->registration(finProtectorLineRegistration([new Registration($media, $policy, RegistrationState::Another, named: 'App\\Policies\\MediaRules')]), 'dry-run'))->toBe([])
        ->and($lines->registration(finProtectorLineRegistration(), 'run'))->toBe([]);
});

it('gives the registration\'s lines in the order of the calls, then the entry, and ends no column of them with a full stop or a colon', function (): void {
    $lines = app(PlanLines::class);

    $plan = finProtectorLineRegistration([
        new Registration('Acme\\Media\\Models\\Media', 'App\\Policies\\Vendor\\Media\\MediaPolicy', RegistrationState::Due),
        new Registration('Acme\\Media\\Models\\Folder', 'App\\Policies\\Vendor\\Media\\FolderPolicy', RegistrationState::There),
        new Registration('Acme\\Media\\Models\\Video', 'App\\Policies\\Vendor\\Media\\VideoPolicy', RegistrationState::Due),
    ], RegistrationState::Due, waiting: ['Acme\\Media\\Models\\Video' => [RegistrationPlan::WAITS_FOR_CONFIG]]);

    expect(array_column($lines->registration($plan, 'run'), 'left'))->toBe([
        'Registered Acme\\Media\\Models\\Media',
        'Registered Acme\\Media\\Models\\Video',
        'Listed app/Providers/ProtectorPolicyServiceProvider.php',
    ]);

    $blocked = finProtectorLineRegistration(
        [new Registration('Acme\\Media\\Models\\Media', 'App\\Policies\\Vendor\\Media\\MediaPolicy', RegistrationState::Blocked, reason: 'the file is not writable')],
        RegistrationState::Blocked,
        RegistrationPlan::NO_LIST,
    );

    foreach ([$plan, $blocked] as $registration) {
        foreach (['run', 'dry-run', 'production'] as $mode) {
            foreach ($lines->registration($registration, $mode) as $line) {
                expect($line['left'])->not->toMatch('/[.:?!]$/', $mode)
                    ->and($line['right'])->not->toMatch('/[.:?!]$/', $mode)
                    ->and($line['right'])->not->toBe('')
                    ->and($line['quiet'])->toBeFalse();
            }
        }
    }
});

it('does not print the note where the run brings the policy into force', function (): void {
    $lines = app(PlanLines::class);
    $plan = finProtectorLineNoted()['a package\'s'];

    $media = $plan->model;
    $policy = (string) $plan->policy;

    $brings = [
        'the call is due and the entry is due' => finProtectorLineRegistration([new Registration($media, $policy, RegistrationState::Due)], RegistrationState::Due),
        'the call is due and the entry is there' => finProtectorLineRegistration([new Registration($media, $policy, RegistrationState::Due)], RegistrationState::There),
        'the call is there and the entry is due' => finProtectorLineRegistration([new Registration($media, $policy, RegistrationState::There)], RegistrationState::Due),
    ];

    foreach ($brings as $case => $registration) {
        foreach (['run', 'dry-run', 'production'] as $mode) {
            $line = $lines->line($plan, $mode, false, $registration);

            // Nothing is left to say of a kept policy: its line is one for a run that asks for more.
            expect($line['right'])->toBe('nothing to add', "{$case}, {$mode}")
                ->and($line['quiet'])->toBeTrue("{$case}, {$mode}");
        }
    }

    // A plan with more to say keeps the rest, in its order.
    expect($lines->line(finProtectorLineNoted()['a package\'s, with more to say'], 'run', false, $brings['the call is due and the entry is due'])['right'])
        ->toBe('viewAny; publish has two keys (a.publish, b.publish): no method; view does not name media.view');
});

it('prints the note as it is where the call or the entry is blocked, or there is no list', function (): void {
    $lines = app(PlanLines::class);
    $plan = finProtectorLineNoted()['a package\'s'];

    $media = $plan->model;
    $policy = (string) $plan->policy;
    $note = "not in force: Laravel gives no policy for {$media}";

    $blocked = [
        'the call is blocked' => finProtectorLineRegistration([new Registration($media, $policy, RegistrationState::Blocked, reason: 'the file is not writable')]),
        'the entry is blocked' => finProtectorLineRegistration([new Registration($media, $policy, RegistrationState::Due)], RegistrationState::Blocked, 'the file is not writable'),
        'the call is there and the entry is blocked' => finProtectorLineRegistration([new Registration($media, $policy, RegistrationState::There)], RegistrationState::Blocked, 'the file is not writable'),
        'there is no list' => finProtectorLineRegistration([new Registration($media, $policy, RegistrationState::Due)], RegistrationState::Blocked, RegistrationPlan::NO_LIST),
    ];

    foreach ($blocked as $case => $registration) {
        foreach (['run', 'dry-run', 'production'] as $mode) {
            $line = $lines->line($plan, $mode, false, $registration);

            // No hint: the Not registered or the Not listed line gives what to add.
            expect($line['right'])->toBe($note, "{$case}, {$mode}")
                ->and($line['quiet'])->toBeFalse("{$case}, {$mode}");
        }
    }
});

it('prints the note as it is where the call and the entry are there, followed by the waiting phrase where the plan knows one', function (): void {
    $lines = app(PlanLines::class);
    $plan = finProtectorLineNoted()['a package\'s'];

    $media = $plan->model;
    $there = [new Registration($media, (string) $plan->policy, RegistrationState::There)];
    $note = "not in force: Laravel gives no policy for {$media}";

    expect($lines->line($plan, 'run', false, finProtectorLineRegistration($there, RegistrationState::There))['right'])->toBe($note)
        ->and($lines->line($plan, 'dry-run', false, finProtectorLineRegistration($there, RegistrationState::There))['right'])->toBe($note)
        ->and($lines->line($plan, 'run', false, finProtectorLineRegistration($there, RegistrationState::There, waiting: [$media => [RegistrationPlan::WAITS_FOR_CONFIG]]))['right'])
        ->toBe($note.'; the config is cached: run php artisan config:cache')
        ->and($lines->line($plan, 'run', false, finProtectorLineRegistration($there, RegistrationState::There, waiting: [$media => [RegistrationPlan::WAITS_FOR_CLASS_MAP]]))['right'])
        ->toBe($note.'; the class map is authoritative: run composer dump-autoload')
        ->and($lines->line($plan, 'run', false, finProtectorLineRegistration($there, RegistrationState::There))['quiet'])->toBeFalse();
});

it('follows the note with the provider\'s sentence where the provider names another class for the model, and prints that sentence on its own for a plan with no note', function (): void {
    $lines = app(PlanLines::class);
    $plans = finProtectorLineNoted();
    $plan = $plans['a package\'s'];

    $media = $plan->model;
    $names = 'app/Providers/ProtectorPolicyServiceProvider.php names App\\Policies\\MediaRules for this model';
    $another = finProtectorLineRegistration([new Registration($media, (string) $plan->policy, RegistrationState::Another, named: 'App\\Policies\\MediaRules')]);

    foreach (['run', 'dry-run', 'production'] as $mode) {
        expect($lines->line($plan, $mode, false, $another)['right'])->toBe("not in force: Laravel gives no policy for {$media}; {$names}", $mode)
            ->and($lines->line($plan, $mode, false, $another)['quiet'])->toBeFalse($mode);
    }

    // A policy the run creates has no note to end: the sentence is the model's report, before the plan's other notes.
    $created = $plans['a new file for a package\'s model'];

    expect($lines->line($created, 'run', false, $another)['right'])->toBe("1 method; {$names}; a policy that only a panel registers is not seen from the console")
        ->and($lines->line($created, 'dry-run', false, $another)['right'])->toBe("1 method; {$names}; a policy that only a panel registers is not seen from the console")
        ->and($lines->line($created, 'run', false, $another)['right'])->not->toContain('not in force')
        // A kept policy with nothing else to say is shown for it.
        ->and($lines->line($plans['a kept policy with nothing to say'], 'run', false, $another))->toBe([
            'left' => 'Kept app/Policies/Vendor/Media/MediaPolicy.php',
            'right' => $names,
            'quiet' => false,
        ]);
});

it('prints the note with the ending it had before where no call is planned for the model: the hint for a package\'s model, none for an app model', function (): void {
    $lines = app(PlanLines::class);
    $plans = finProtectorLineNoted();

    $media = $plans['a package\'s']->model;
    $post = $plans['an app model\'s']->model;

    // Another model's policy answers for the package's model, so no call is planned over it.
    $answered = $plans['a package\'s']->with(notInForce: "not in force: Laravel gives App\\Policies\\MediaPolicy for {$media}", gave: 'App\\Policies\\MediaPolicy');
    $none = finProtectorLineRegistration();

    foreach (['run', 'dry-run', 'production'] as $mode) {
        expect($lines->line($answered, $mode, false, $none)['right'])->toBe("not in force: Laravel gives App\\Policies\\MediaPolicy for {$media}: register it with Gate::policy()", $mode)
            ->and($lines->line($plans['an app model\'s'], $mode, false, $none)['right'])->toBe("not in force: Laravel gives no policy for {$post}", $mode);
    }

    // Followed by the waiting phrase where the plan knows one.
    expect($lines->line($plans['an app model\'s'], 'run', false, finProtectorLineRegistration(waiting: [$post => [RegistrationPlan::WAITS_FOR_CLASS_MAP]]))['right'])
        ->toBe("not in force: Laravel gives no policy for {$post}; the class map is authoritative: run composer dump-autoload")
        ->and($lines->line($answered, 'run', false, finProtectorLineRegistration(waiting: [$media => [RegistrationPlan::WAITS_FOR_CLASS_MAP]]))['right'])
        ->toBe("not in force: Laravel gives App\\Policies\\MediaPolicy for {$media}: register it with Gate::policy(); the class map is authoritative: run composer dump-autoload");
});

it('puts the note after what was refused and before the plan\'s other notes, and prints it with no registration plan as it was printed before there was one', function (): void {
    $lines = app(PlanLines::class);
    $plans = finProtectorLineNoted();

    $media = $plans['a package\'s']->model;
    $post = $plans['an app model\'s']->model;
    $more = $plans['a package\'s, with more to say'];

    // No registration plan: the hint for a package's model, none for an app model.
    expect($lines->line($plans['a package\'s'])['right'])->toBe("not in force: Laravel gives no policy for {$media}: register it with Gate::policy()")
        ->and($lines->line($plans['a package\'s'])['quiet'])->toBeFalse()
        ->and($lines->line($plans['an app model\'s'])['right'])->toBe("not in force: Laravel gives no policy for {$post}")
        ->and($lines->line($plans['an app model\'s'], 'dry-run', true)['right'])->toBe("not in force: Laravel gives no policy for {$post}")
        // The detail, what was refused, the note, the other notes.
        ->and($lines->line($more)['right'])->toBe("viewAny; publish has two keys (a.publish, b.publish): no method; not in force: Laravel gives no policy for {$media}: register it with Gate::policy(); view does not name media.view")
        // The same place where a registration plan leaves the note standing.
        ->and($lines->line($more, 'run', false, finProtectorLineRegistration([new Registration($media, (string) $more->policy, RegistrationState::Blocked, reason: 'the file is not writable')]))['right'])
        ->toBe("viewAny; publish has two keys (a.publish, b.publish): no method; not in force: Laravel gives no policy for {$media}; view does not name media.view");
});

it('ends the Registered line with the waiting phrase, puts it on the model\'s own line where the run prints no such line for the model, and says the class map first', function (): void {
    $lines = app(PlanLines::class);
    $plans = finProtectorLineNoted();
    $plan = $plans['a package\'s'];

    $media = $plan->model;
    $policy = (string) $plan->policy;
    $provider = 'app/Providers/ProtectorPolicyServiceProvider.php';
    $config = 'the config is cached: run php artisan config:cache';
    $map = 'the class map is authoritative: run composer dump-autoload';

    $due = [new Registration($media, $policy, RegistrationState::Due)];
    $waits = finProtectorLineRegistration($due, RegistrationState::Due, waiting: [$media => [$config]]);

    // On the line of the call, after a semicolon, and then not on the model's own line.
    expect($lines->registration($waits, 'run')[0])->toBe(['left' => "Registered {$media}", 'right' => "{$policy} in {$provider}; {$config}", 'quiet' => false])
        ->and($lines->registration($waits, 'dry-run')[0])->toBe(['left' => "Would register {$media}", 'right' => "{$policy} in {$provider}; {$config}", 'quiet' => false])
        ->and($lines->line($plan, 'run', false, $waits)['right'])->toBe('nothing to add')
        ->and($lines->line($plan, 'dry-run', false, $waits)['right'])->toBe('nothing to add');

    // Both phrases, in the plan's order: the class map first.
    $both = finProtectorLineRegistration($due, RegistrationState::Due, waiting: [$media => [$map, $config]]);

    expect($lines->registration($both, 'run')[0]['right'])->toBe("{$policy} in {$provider}; {$map}; {$config}");

    // A run that only lists the provider prints no line of the call: the phrase is a report on the model's own line.
    $listed = finProtectorLineRegistration([new Registration($media, $policy, RegistrationState::There)], RegistrationState::Due, waiting: [$media => [$config]]);

    expect($lines->registration($listed, 'run'))->toBe([['left' => "Listed {$provider}", 'right' => 'bootstrap/providers.php', 'quiet' => false]])
        ->and($lines->line($plan, 'run', false, $listed))->toBe(['left' => 'Kept app/Policies/Vendor/Media/MediaPolicy.php', 'right' => $config, 'quiet' => false]);

    // An app model that needs no call has no such line either: the phrase ends its own line.
    $created = $plans['a new file for an app model'];
    $onItsOwn = finProtectorLineRegistration(waiting: [$created->model => [$map]]);

    expect($lines->line($created, 'run', false, $onItsOwn)['right'])->toBe("1 method; {$map}")
        ->and($lines->line($created, 'dry-run', false, $onItsOwn)['right'])->toBe("1 method; {$map}")
        // In production no call is written, so the run prints no Registered line to carry the phrase.
        ->and($lines->line($plan, 'production', false, $waits)['right'])->toBe($config)
        ->and($lines->registration($waits, 'production')[0]['right'])->toBe("not registered in production: {$media}");
});

it('counts a model once whatever names it: its note, the waiting phrase, a Not registered line or the check after the write; and a Not listed line as one', function (): void {
    $lines = app(PlanLines::class);
    $plans = finProtectorLineNoted();
    $noted = $plans['a package\'s'];
    $plain = $plans['a kept policy with nothing to say'];

    $media = $noted->model;
    $policy = (string) $noted->policy;
    $config = RegistrationPlan::WAITS_FOR_CONFIG;

    $due = [new Registration($media, $policy, RegistrationState::Due)];
    $there = [new Registration($media, $policy, RegistrationState::There)];
    $blocked = [new Registration($media, $policy, RegistrationState::Blocked, reason: 'the file is not writable')];

    $one = '1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped. 1 to look at.';
    $two = '1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped. 2 to look at.';
    $none = '1 model: 0 created, 0 added to, 0 replaced, 1 kept, 0 skipped.';

    // With no registration plan the note counts, as it did before there was one.
    expect($lines->count([$noted]))->toBe($one)
        // The note is dropped where the run brings the policy into force, and then it is not counted.
        ->and($lines->count([$noted], 'run', [], [], finProtectorLineRegistration($due, RegistrationState::Due)))->toBe($none)
        ->and($lines->count([$noted], 'run', [], [], finProtectorLineRegistration($there, RegistrationState::Due)))->toBe($none)
        // A model that waits is one to look at, on whichever line the phrase stands.
        ->and($lines->count([$noted], 'run', [], [], finProtectorLineRegistration($due, RegistrationState::Due, waiting: [$media => [$config]])))->toBe($one)
        ->and($lines->count([$noted], 'run', [], [], finProtectorLineRegistration($there, RegistrationState::Due, waiting: [$media => [$config]])))->toBe($one)
        // The note that stands, with the phrase, and the check after the write: still one.
        ->and($lines->count([$noted], 'run', [], [], finProtectorLineRegistration($there, RegistrationState::There)))->toBe($one)
        ->and($lines->count([$noted], 'run', [$media], [], finProtectorLineRegistration($there, RegistrationState::There, waiting: [$media => [$config]])))->toBe($one)
        ->and($lines->count([$noted], 'run', [$media], [], finProtectorLineRegistration($due, RegistrationState::Due, waiting: [$media => [$config]])))->toBe($one)
        // A Not registered line is about its model: once with a note, and once without one.
        ->and($lines->count([$noted], 'run', [], [], finProtectorLineRegistration($blocked)))->toBe($one)
        ->and($lines->count([$plain], 'run', [], [], finProtectorLineRegistration($blocked)))->toBe($one)
        ->and($lines->count([$plain], 'dry-run', [], [], finProtectorLineRegistration($blocked)))->toBe('1 model: 0 to create, 0 to add to, 0 to replace in, 1 kept, 0 skipped. 1 to look at.')
        // A call that names another class makes the model one to look at, with a note or without.
        ->and($lines->count([$noted], 'run', [], [], finProtectorLineRegistration([new Registration($media, $policy, RegistrationState::Another, named: 'App\\Policies\\MediaRules')])))->toBe($one)
        ->and($lines->count([$plain], 'run', [], [], finProtectorLineRegistration([new Registration($media, $policy, RegistrationState::Another, named: 'App\\Policies\\MediaRules')])))->toBe($one)
        // A Not listed line counts one, beside the model whose note stands for it.
        ->and($lines->count([$noted], 'run', [], [], finProtectorLineRegistration($due, RegistrationState::Blocked, 'the file is not writable')))->toBe($two)
        ->and($lines->count([$noted], 'run', [], [], finProtectorLineRegistration($there, RegistrationState::Blocked, RegistrationPlan::NO_LIST)))->toBe($two)
        ->and($lines->count([$plain], 'run', [], [], finProtectorLineRegistration($there, RegistrationState::Blocked, RegistrationPlan::NO_LIST)))->toBe($one)
        // A model with nothing said of it and a registration that has nothing to do is not counted.
        ->and($lines->count([$plain], 'run', [], [], finProtectorLineRegistration($there, RegistrationState::There)))->toBe($none)
        ->and($lines->count([$plain], 'run', [], [], finProtectorLineRegistration()))->toBe($none);
});
