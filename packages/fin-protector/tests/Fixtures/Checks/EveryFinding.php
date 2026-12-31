<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Checks;

use FinityLabs\FinProtector\Enums\CheckLevel;
use FinityLabs\FinProtector\Enums\CheckType;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Generator\PolicyText;
use FinityLabs\FinProtector\Roles\PermissionRows;
use FinityLabs\FinProtector\Tests\Fixtures\Generator\HostTree;
use Illuminate\Foundation\Auth\User as BaseUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use LogicException;
use Spatie\Permission\PermissionRegistrar;

/**
 * One host that holds every kind of finding one tree can hold, with what a
 * check of it must find. It stands on the two panels of GeneratorTestCase:
 * desk on the guard web and counter on the guard counter, neither strict.
 *
 * What must be found is worked out from what make() built, wrote, deleted
 * and stored. The checker is never asked. Where the database decides how a
 * row reads, the database is asked whether two names are one row.
 *
 * What is found of pages and widgets is AccessFindingsTest's.
 */
final class EveryFinding
{
    /**
     * @param  array<string, string>  $names  a short word => a class, a file from the project's root, or a key
     * @param  list<string>  $unheld  the keys with a row of their own on the guard web that no role holds, but for the one stored in capitals
     * @param  int  $onCounter  how many keys the guard counter is offered, each with a row no role holds
     */
    private function __construct(
        public readonly HostTree $tree,
        public readonly array $names,
        private readonly array $unheld,
        private readonly int $onCounter,
    ) {}

    /**
     * Builds the tree, the registrations, the config and the rows.
     */
    public static function make(): self
    {
        $tree = HostTree::make();
        $package = "Acme{$tree->id}\\Media\\";
        $vendor = $tree->root.'Policies\\Vendor\\Media\\';

        $names = [
            'post' => $tree->model('Models\\Post'),
            'tag' => $tree->model('Models\\Tag'),
            'invoice' => $tree->model('Models\\Invoice'),
            'page' => $tree->model('Models\\Page'),
            'memo' => $tree->model('Models\\Memo'),
            'media' => $tree->packageModel('acme/media', $package, 'Models\\Media'),
            'video' => $tree->packageModel('acme/media', $package, 'Models\\Video'),
            'audio' => $tree->packageModel('acme/media', $package, 'Models\\Audio'),
            'clip' => $tree->packageModel('acme/media', $package, 'Models\\Clip'),
            'postPolicy' => $tree->root.'Policies\\PostPolicy',
            'invoicePolicy' => $tree->root.'Policies\\InvoicePolicy',
            'pagePolicy' => $tree->root.'Policies\\PagePolicy',
            'memoPolicy' => $tree->root.'Policies\\MemoPolicy',
            'orphanPolicy' => $tree->root.'Policies\\OrphanPolicy',
            'mediaPolicy' => $vendor.'MediaPolicy',
            'videoPolicy' => $vendor.'VideoPolicy',
            'audioPolicy' => $vendor.'AudioPolicy',
            'clipPolicy' => $vendor.'ClipPolicy',
            'otherAudioPolicy' => $tree->root.'Policies\\Listening\\AudioPolicy',
            'provider' => 'app/Providers/ProtectorPolicyServiceProvider.php',
            'pagePolicyFile' => 'app/Policies/PagePolicy.php',
            'clipPolicyFile' => 'app/Policies/Vendor/Media/ClipPolicy.php',
            'orphanPolicyFile' => 'app/Policies/OrphanPolicy.php',
            'audioPolicyFile' => 'app/Policies/Vendor/Media/AudioPolicy.php',
            'excluded' => 'App\\Filament\\OldPage',
            'heldRow' => 'export-reports',
            'loneRow' => 'ViewAny:Gone',
            'elsewhereRow' => 'api-only',
        ];

        $keys = self::resources($tree, $names);

        $names += [
            'postView' => $keys['post']['view'],
            'tagViewAny' => $keys['tag']['viewAny'],
            'invoiceView' => $keys['invoice']['view'],
            'invoicePublish' => $keys['invoice']['publish'],
            'pageViewAny' => $keys['page']['viewAny'],
            'pageView' => $keys['page']['view'],
            'pageUpdate' => $keys['page']['update'],
            'pageDeleteAny' => $keys['page']['deleteAny'],
            'storedInvoiceView' => strtoupper($keys['invoice']['view']),
        ];

        self::policies($tree, $names, $keys);

        // A key of a resource claimed by the config too, and an entry that names nothing.
        config()->set('fin-protector.custom', [$names['postView'] => []]);
        config()->set('fin-protector.exclude', [$names['excluded']]);

        self::nextReading($tree);
        self::rows($names, array_values($keys['post']));
        self::nextReading($tree);

        $onWeb = array_merge(...array_values(array_map('array_values', $keys)));

        return new self(
            $tree,
            $names,
            array_values(array_diff($onWeb, array_values($keys['post']), [$names['tagViewAny'], $names['invoiceView']])),
            count($keys['post']),
        );
    }

    /**
     * The errors and warnings a check must find, in print order, for the
     * database the test runs on.
     *
     * @return list<array{type: CheckType, subject: string, guard: ?string}>
     */
    public function expected(): array
    {
        $names = $this->names;

        $expected = [
            self::finding(CheckType::SameKey, $names['postView']),
            self::finding(CheckType::NoPolicy, $names['tag']),
            self::finding(CheckType::NoMethod, $names['invoicePublish']),
            self::finding(CheckType::PolicyMethodNotPublic, $names['pageUpdate']),
            self::finding(CheckType::PolicyNotInForce, $names['clip']),
            self::finding(CheckType::PolicyClassGone, $names['video']),
            self::finding(CheckType::PolicyNotMade, $names['memo']),
            self::finding(CheckType::UnmatchedConfigEntry, $names['excluded']),
            self::finding(CheckType::StaleKey, $names['pageViewAny']),
            self::finding(CheckType::AnswersYes, $names['pageDeleteAny']),
            self::finding(CheckType::CallOutranked, $names['audio']),
            self::finding(CheckType::NoRow, $names['tagViewAny'], 'web'),
            self::finding($this->takesTheTwoForOne() ? CheckType::RowInAnotherSpelling : CheckType::NoRow, $names['invoiceView'], 'web'),
        ];

        $place = static fn (array $finding): string => ($finding['type']->level() === CheckLevel::Error ? '0' : '1')
            ."\0".$finding['subject']."\0".$finding['type']->value."\0".$finding['guard'];

        usort($expected, static fn (array $one, array $other): int => strcmp($place($one), $place($other)));

        return $expected;
    }

    /**
     * Per note type's name, how many notes a check must find.
     *
     * @return array<string, int>
     */
    public function expectedNotes(): array
    {
        return [
            // view, create and delete of the page's policy, and its before() method.
            CheckType::CustomRule->value => 4,
            // The two rows stored by hand; the name in capitals where the database tells it from the key.
            CheckType::UndeclaredRow->value => $this->takesTheTwoForOne() ? 2 : 3,
            CheckType::UnheldKey->value => count($this->unheld) + $this->onCounter,
            // The orphan, and the file whose call is outranked.
            CheckType::UnusedPolicyFile->value => 2,
            // The two panels of the test base, which ask for no access permission.
            CheckType::PanelOpen->value => 2,
        ];
    }

    /**
     * Whether the database takes the name stored in capitals for the key.
     */
    public function takesTheTwoForOne(): bool
    {
        return app(PermissionRows::class)->sameRow($this->names['invoiceView'], 'web') !== null;
    }

    /**
     * @return array{type: CheckType, subject: string, guard: ?string}
     */
    private static function finding(CheckType $type, string $subject, ?string $guard = null): array
    {
        return ['type' => $type, 'subject' => $subject, 'guard' => $guard];
    }

    /**
     * The resources, and the keys the registry builds for each on the desk.
     *
     * @param  array<string, string>  $names
     *
     * @return array<string, array<string, string>> the model's short word => ability => key
     */
    private static function resources(HostTree $tree, array $names): array
    {
        $resources = [
            'post' => $tree->resource($names['post']),
            'tag' => $tree->resource($names['tag'], only: ['viewAny']),
            'invoice' => $tree->resource($names['invoice'], only: ['viewAny', 'view'], add: ['publish']),
            'page' => $tree->resource($names['page']),
        ];

        foreach (['memo', 'media', 'video', 'audio', 'clip'] as $model) {
            $resources[$model] = $tree->resource($names[$model], only: ['viewAny']);
        }

        $tree->resource($names['post'], panel: 'counter');

        return array_map(static fn (string $resource): array => finProtectorKeysOf($tree, $resource), $resources);
    }

    /**
     * The policies, the provider with its calls, and what the application
     * has registered once that provider and a later one of the host's ran.
     *
     * @param  array<string, string>  $names
     * @param  array<string, array<string, string>>  $keys
     */
    private static function policies(HostTree $tree, array $names, array $keys): void
    {
        $text = app(PolicyText::class);
        $generated = static fn (string $policy, string $model, array $abilities): string => $text->newFile($names[$policy], $names[$model], BaseUser::class, $abilities);

        $tree->policy($names['postPolicy'], $generated('postPolicy', 'post', $keys['post']));
        $tree->policy($names['invoicePolicy'], $generated('invoicePolicy', 'invoice', array_diff_key($keys['invoice'], ['publish' => true])));
        $tree->policy($names['pagePolicy'], self::editedByHand($generated('pagePolicy', 'page', $keys['page']), $keys['page']));

        $tree->policy($names['memoPolicy'], finProtectorPolicyCode($names['memoPolicy'], "    public function __construct()\n    {\n        throw new \\RuntimeException('the memos are closed');\n    }\n"));
        $tree->policy($names['orphanPolicy'], finProtectorPolicyCode($names['orphanPolicy'], finProtectorMethods(['viewAny' => 'orphan.viewAny']), [BaseUser::class.' as User']));

        foreach (['mediaPolicy' => 'media', 'audioPolicy' => 'audio', 'otherAudioPolicy' => 'audio', 'clipPolicy' => 'clip'] as $policy => $model) {
            $tree->policy($names[$policy], $generated($policy, $model, $keys[$model]));
        }

        // The video's policy has its call and no file. The clip's has its file and no call.
        $calls = '';

        foreach (['media', 'video', 'audio'] as $model) {
            $calls .= "        Gate::policy(\n            \\{$names[$model]}::class,\n            \\{$names[$model.'Policy']}::class,\n        );\n";

            Gate::policy($names[$model], $names[$model.'Policy']);
        }

        $tree->provider("<?php\n\nnamespace {$tree->root}Providers;\n\nuse Illuminate\\Support\\Facades\\Gate;\nuse Illuminate\\Support\\ServiceProvider;\n\n"
            ."class ProtectorPolicyServiceProvider extends ServiceProvider\n{\n    public function boot(): void\n    {\n{$calls}    }\n}\n");
        $tree->providers("<?php\n\nuse {$tree->root}Providers\\AppServiceProvider;\nuse {$tree->root}Providers\\ProtectorPolicyServiceProvider;\n\nreturn [\n    AppServiceProvider::class,\n    ProtectorPolicyServiceProvider::class,\n];\n");
        $tree->loadedProvider();

        Gate::policy($names['audio'], $names['otherAudioPolicy']);
    }

    /**
     * The page's generated policy after a developer's edits: one method of
     * each kind a check tells apart.
     *
     * @param  array<string, string>  $keys
     */
    private static function editedByHand(string $code, array $keys): string
    {
        $edits = [
            "->can('{$keys['viewAny']}')" => "->can('view_any_page')",
            "->can('{$keys['view']}')" => "->can('view_page') && \$page->exists",
            "->can('{$keys['create']}')" => "->hasPermissionTo('create_page')",
            'public function update(' => 'protected function update(',
            "->can('{$keys['delete']}')" => '->can(self::DELETE)',
            "return \$authUser->can('{$keys['deleteAny']}');" => 'return true;',
            "class PagePolicy\n{\n" => "class PagePolicy\n{\n    private const DELETE = '{$keys['delete']}';\n\n    public function before(): ?bool\n    {\n        return null;\n    }\n\n",
        ];

        foreach ($edits as $from => $to) {
            if (substr_count($code, $from) !== 1) {
                throw new LogicException("The generated policy does not hold this once: {$from}");
            }

            $code = str_replace($from, $to, $code);
        }

        return $code;
    }

    /**
     * Every key's row, then what a check has to find among the rows.
     *
     * @param  array<string, string>  $names
     * @param  list<string>  $held  the keys the role editor holds
     */
    private static function rows(array $names, array $held): void
    {
        finProtectorRowsInPlace();

        $permission = app(PermissionRegistrar::class)->getPermissionClass();
        $role = app(PermissionRegistrar::class)->getRoleClass();

        DB::table('permissions')->where('guard_name', 'web')->whereIn('name', [$names['tagViewAny'], $names['invoiceView']])->delete();

        foreach ([$names['storedInvoiceView'], $names['heldRow'], $names['loneRow']] as $name) {
            $permission::query()->create(['name' => $name, 'guard_name' => 'web']);
        }

        $permission::query()->create(['name' => $names['elsewhereRow'], 'guard_name' => 'api']);

        $role::query()->create(['name' => 'editor', 'guard_name' => 'web'])
            ->permissions()
            ->attach(DB::table('permissions')->where('guard_name', 'web')->whereIn('name', [...$held, $names['heldRow']])->pluck('id')->all());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * What a new process starts with: a loader that remembers no class it
     * did not find, and a registry that has read nothing.
     */
    private static function nextReading(HostTree $tree): void
    {
        $tree->renewLoader();

        FinProtector::forget();
    }
}
