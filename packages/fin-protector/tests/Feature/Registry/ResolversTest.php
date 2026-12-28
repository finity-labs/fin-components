<?php

declare(strict_types=1);

use Acme\Audit\Resources\Entries\EntryResource;
use Filament\Facades\Filament;
use Filament\FilamentManager;
use Filament\Pages\Dashboard;
use Filament\Panel;
use FinityLabs\FinProtector\Contracts\BuildsPermissionKeys;
use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Contracts\ResolvesGroups;
use FinityLabs\FinProtector\Contracts\ResolvesLabels;
use FinityLabs\FinProtector\Editor\PermissionTree;
use FinityLabs\FinProtector\Enums\FindingType;
use FinityLabs\FinProtector\Enums\PolicyGap;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\Registry\GroupResolver;
use FinityLabs\FinProtector\Registry\KeyBuilder;
use FinityLabs\FinProtector\Registry\LabelResolver;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Registry\PermissionRegistry;
use FinityLabs\FinProtector\Tests\Fixtures\Keys\PinnedRoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Models\Post;
use FinityLabs\FinProtector\Tests\Fixtures\Policies\NamesSomePostKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\AbilityCountingGroups;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\BilingualLabels;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\ColonKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\DigitDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\FailingLabels;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\FitsNoContract;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\IntegerKeyDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\NonStringAbilitiesDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\NonTextAbilitiesOnPostsDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\NonTextKeyDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\RenamingDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\ShoutingLabels;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\StrayPanelDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\ThrowingDiscovery;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\UnbuildableGroups;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\WrappingGroups;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\WrappingKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Orders\OrderResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\PostResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Posts\Widgets\PostStats;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Shop\OrderItems\OrderItemResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resources\Things\ThingResource;
use FinityLabs\FinProtector\Tests\Fixtures\Staff\Resources\PostReviews\PostReviewResource;
use FinityLabs\FinProtector\Tests\Fixtures\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

it('lets a host\'s discovery drop a class, replace abilities and set exact keys', function (): void {
    Gate::policy(Post::class, NamesSomePostKeys::class);
    config()->set('fin-protector.resolvers', ['discovery' => RenamingDiscovery::class]);

    $posts = finProtectorEntry(PostResource::class, 'admin');
    $orders = finProtectorEntry(OrderResource::class, 'staff');

    expect(finProtectorEntry(PostReviewResource::class, 'staff'))->toBeNull()
        ->and($posts->keys)->toBe(['viewAny' => 'ViewAny:Post', 'update' => 'Update:Post'])
        ->and($posts->abilityLabels)->toBe(['viewAny' => 'List', 'update' => 'Edit'])
        ->and($posts->group)->toBe('Blog')
        ->and($posts->policy->gaps)->toBe(['viewAny' => PolicyGap::KeyNotNamed, 'update' => PolicyGap::KeyNotNamed])
        ->and($orders->keys['viewAny'])->toBe('ViewAny:Order')
        ->and($orders->keys['view'])->toBe('order.view')
        ->and(FinProtector::keys())->toContain('ViewAny:Post')
        ->and(FinProtector::keys())->not->toContain('post.viewAny')
        ->and(FinProtector::keys())->not->toContain('post.approve')
        ->and(FinProtector::find('acme.purge'))->not->toBeNull()
        ->and(FinProtector::collisions())->toBe([])
        ->and(FinProtector::findings())->toHaveCount(2);
});

it('builds every key with the host\'s builder, except the exact ones, and records an ability it fails on', function (): void {
    Filament::getPanel('staff')->resources([PinnedRoleResource::class, OrderItemResource::class]);
    config()->set('fin-protector.resolvers', ['keys' => ColonKeys::class]);
    config()->set('fin-protector.keys', ['format' => 'ignored', 'abilty_case' => 'pascal']);

    $orderItems = finProtectorEntry(OrderItemResource::class, 'staff');

    expect($orderItems->keys)->toBe(['viewAny' => 'ViewAny:OrderItem', 'view' => 'View:OrderItem', 'create' => 'Create:OrderItem', 'update' => 'Update:OrderItem'])
        ->and(array_keys($orderItems->abilityLabels))->toBe(['viewAny', 'view', 'create', 'update'])
        // An empty answer is kept with its label, so the editor can draw a box nobody can tick. A throw is not.
        ->and($orderItems->refused)->toBe(['delete' => ['reason' => 'empty', 'label' => 'Delete', 'key' => null]])
        ->and($orderItems->entity->abilities)->toContain('deleteAny')
        ->and(finProtectorRegistryFindings(OrderItemResource::class))->toBe([
            [FindingType::UnsafeKey, ['reason' => 'empty', 'ability' => 'delete'], 'staff'],
            [FindingType::ClassFailed, ['method' => 'key', 'message' => 'no key for deleteAny'], 'staff'],
        ])
        ->and(finProtectorEntry(PinnedRoleResource::class, 'staff')->keys['deleteAny'])->toBe('roles:purge')
        ->and(finProtectorEntry(PinnedRoleResource::class, 'staff')->keys['view'])->toBe('View:Role')
        // The block under keys belongs to the package's own builder. Under a host's builder it is not read, so nothing in it is reported.
        ->and(finProtectorRegistryFindings('keys.format'))->toBe([])
        ->and(finProtectorRegistryFindings('keys'))->toBe([]);
});

it('hands a host\'s builder the ability as written, and applies the ability\'s case only inside the package\'s own builder', function (): void {
    Filament::getPanel('staff')->resources([OrderItemResource::class]);
    WrappingKeys::$asked = [];
    config()->set('fin-protector.resolvers', ['keys' => WrappingKeys::class]);
    config()->set('fin-protector.keys', ['format' => '{ability}:{model}', 'case' => 'pascal', 'ability_case' => 'pascal']);

    expect(finProtectorEntry(OrderItemResource::class, 'staff')->keys)->toBe([
        'viewAny' => 'ViewAny:OrderItem',
        'view' => 'View:OrderItem',
        'create' => 'Create:OrderItem',
        'update' => 'Update:OrderItem',
        'delete' => 'Delete:OrderItem',
        'deleteAny' => 'purge:deleteAny',
    ])
        ->and(array_values(array_unique(WrappingKeys::$asked)))->toContain('viewAny', 'deleteAny')
        ->and(WrappingKeys::$asked)->not->toContain('ViewAny');
});

it('lets a host wrap the package\'s own class for groups and for labels', function (): void {
    Filament::getPanel('staff')->resources([EntryResource::class]);
    config()->set('fin-protector.resolvers', ['groups' => WrappingGroups::class, 'labels' => ShoutingLabels::class]);

    expect(finProtectorEntry(EntryResource::class, 'staff')->group)->toBe('Audit trail')
        ->and(finProtectorEntry(PostResource::class, 'admin')->group)->toBe('Blog')
        ->and(finProtectorEntry(PostResource::class, 'admin')->label)->toBe('POSTS')
        ->and(finProtectorEntry(PostResource::class, 'admin')->abilityLabels['update'])->toBe('Edit');
});

it('keeps the package\'s own classes closed and their contracts typed', function (): void {
    foreach ([PanelDiscovery::class, KeyBuilder::class, GroupResolver::class, LabelResolver::class, PermissionRegistry::class] as $class) {
        expect((new ReflectionClass($class))->isFinal())->toBeTrue();
    }

    expect(array_values(class_implements(PanelDiscovery::class)))->toBe([DiscoversPermissions::class])
        ->and(array_values(class_implements(KeyBuilder::class)))->toBe([BuildsPermissionKeys::class])
        ->and(array_values(class_implements(GroupResolver::class)))->toBe([ResolvesGroups::class])
        ->and(array_values(class_implements(LabelResolver::class)))->toBe([ResolvesLabels::class]);
});

it('asks a label resolver for the word over each of Filament\'s columns through its contract', function (): void {
    $method = (new ReflectionClass(ResolvesLabels::class))->getMethod('standardAbilityLabel');

    expect(array_map(fn (ReflectionParameter $parameter): array => [$parameter->getName(), (string) $parameter->getType()], $method->getParameters()))->toBe([['ability', 'string']])
        ->and((string) $method->getReturnType())->toBe('string');
});

it('records a resolver the config names that cannot be used, and goes on with the package\'s own', function (string $name, mixed $class, ?string $message): void {
    config()->set('fin-protector.resolvers', [$name => $class]);

    expect(finProtectorEntry(OrderResource::class, 'staff')->keys['view'])->toBe('order.view')
        ->and(finProtectorRegistryFindings('resolvers.'.$name))->toHaveCount(1)
        ->and(finProtectorRegistryFindings('resolvers.'.$name)[0][0])->toBe(FindingType::ResolverFailed)
        ->and(finProtectorRegistryFindings('resolvers.'.$name)[0][1]['message'])->toBe($message);
})->with([
    'a class that does not exist' => ['discovery', 'App\\Protector\\Gone', null],
    'a class of the wrong contract' => ['keys', WrappingGroups::class, null],
    'not a class name' => ['labels', ['a', 'list'], null],
    'a class the container cannot build' => ['groups', UnbuildableGroups::class, 'groups cannot be built'],
]);

it('never builds a class the config names that is not of the contract', function (): void {
    config()->set('fin-protector.resolvers', ['keys' => FitsNoContract::class]);

    // The constructor throws, and its message would be the finding's. A null message says nothing built the class.
    expect(finProtectorEntry(OrderResource::class, 'staff')->keys['view'])->toBe('order.view')
        ->and(finProtectorRegistryFindings('resolvers.keys'))->toBe([
            [FindingType::ResolverFailed, ['class' => FitsNoContract::class, 'expected' => BuildsPermissionKeys::class, 'message' => null], null],
        ]);
});

it('names the type of a resolver entry that is no class name, and the contract it was read for', function (): void {
    config()->set('fin-protector.resolvers', ['labels' => ['a', 'list']]);

    expect(finProtectorRegistryFindings('resolvers.labels'))->toBe([
        [FindingType::ResolverFailed, ['class' => 'array', 'expected' => ResolvesLabels::class, 'message' => null], null],
    ]);
});

it('records a discovery class that throws, and reads with the package\'s own', function (): void {
    config()->set('fin-protector.resolvers', ['discovery' => ThrowingDiscovery::class]);

    expect(finProtectorEntry(OrderResource::class, 'staff'))->not->toBeNull()
        ->and(finProtectorRegistryFindings('resolvers.discovery'))->toBe([
            [FindingType::ResolverFailed, ['class' => ThrowingDiscovery::class, 'message' => 'discovery failed'], null],
        ]);
});

it('records its own discovery throwing, and reads as empty instead of throwing', function (): void {
    $manager = Filament::getFacadeRoot();

    // Filament's manager with one answer that throws: the one the discovery asks for before it reads a panel.
    Filament::swap(new class extends FilamentManager
    {
        public function getCurrentPanel(): ?Panel
        {
            throw new RuntimeException('no current panel');
        }
    });

    try {
        $entities = FinProtector::entities();
    } finally {
        Filament::swap($manager);
    }

    expect($entities)->toBe([])
        ->and(FinProtector::keys())->toBe([])
        ->and(FinProtector::collisions())->toBe([])
        ->and(FinProtector::findings())->toHaveCount(1)
        ->and(finProtectorRegistryFindings('resolvers.discovery'))->toBe([
            [FindingType::ResolverFailed, ['class' => PanelDiscovery::class, 'message' => 'no current panel'], null],
        ]);
});

it('records an entry a host\'s discovery returns on a panel that is not registered, and leaves it out', function (): void {
    config()->set('fin-protector.resolvers', ['discovery' => StrayPanelDiscovery::class]);

    expect(finProtectorRegistryFindings(OrderResource::class))->toBe([
        [FindingType::ResolverFailed, ['message' => 'Panel [backstage] is not registered'], 'backstage'],
    ])
        ->and(finProtectorEntry(OrderResource::class, 'backstage'))->toBeNull()
        ->and(FinProtector::find('backstage.order.view'))->toBeNull()
        ->and(finProtectorEntry(OrderResource::class, 'staff')->keys['view'])->toBe('order.view')
        ->and(FinProtector::find('order.view')->panels)->toBe(['staff']);
});

it('records an ability and keys made only of digits that a host\'s discovery hands over, and reads everything else', function (): void {
    config()->set('fin-protector.resolvers.discovery', DigitDiscovery::class);

    expect(finProtectorEntry(OrderResource::class, 'staff')->keys)->toBe([
        'view' => 'order.view',
        'create' => 'order.create',
        'update' => 'order.update',
        'delete' => 'order.delete',
        'deleteAny' => 'order.deleteAny',
    ])
        ->and(finProtectorRegistryFindings(OrderResource::class))->toBe([
            [FindingType::UnsafeKey, ['reason' => 'digits', 'ability' => 'viewAny', 'key' => '123'], 'staff'],
            [FindingType::InvalidValue, ['layer' => 'discovery', 'field' => 'abilities', 'expected' => 'an ability that is not made only of digits', 'ability' => '2025'], 'staff'],
            [FindingType::InvalidValue, ['layer' => 'discovery', 'field' => 'abilities', 'expected' => 'an ability that is not made only of digits', 'ability' => '-5'], 'staff'],
        ])
        ->and(finProtectorRegistryFindings('555'))->toBe([[FindingType::InvalidValue, ['layer' => 'discovery', 'field' => 'custom', 'expected' => 'a key that is not made only of digits', 'sources' => ['config']], null]])
        ->and(finProtectorEntry(OrderResource::class, 'staff')->refused)->toBe(['viewAny' => ['reason' => 'digits', 'label' => 'List', 'key' => '123']])
        ->and(FinProtector::find('555'))->toBeNull()
        ->and(FinProtector::keys())->toContain('post.viewAny');
});

it('records each ability that is no text that a host\'s discovery hands over, leaves it out and throws nothing', function (): void {
    config()->set('fin-protector.resolvers.discovery', NonStringAbilitiesDiscovery::class);

    $keys = FinProtector::keys();
    $tree = app(PermissionTree::class)->for('web');
    $orders = array_values(array_filter($tree['sections'][1]['groups'][0]['rows'], fn (array $row): bool => $row['label'] === 'Orders'))[0];

    expect($keys)->toContain('order.viewAny', 'order.deleteAny', 'post.viewAny')
        ->and(array_keys(FinProtector::permissions()))->toBe($keys)
        ->and(finProtectorEntry(OrderResource::class, 'staff')->keys)->toBe([
            'viewAny' => 'order.viewAny',
            'view' => 'order.view',
            'create' => 'order.create',
            'update' => 'order.update',
            'delete' => 'order.delete',
            'deleteAny' => 'order.deleteAny',
        ])
        ->and(finProtectorEntry(OrderResource::class, 'staff')->refused)->toBe([])
        // Left out of the entry too, so whatever reads the entry meets text only.
        ->and(finProtectorEntry(OrderResource::class, 'staff')->entity->abilities)->toBe(['viewAny', 'view', 'create', 'update', 'delete', 'deleteAny'])
        // The row is drawn with its six boxes, each offered.
        ->and(array_map(fn (array $cell): string => $tree['keys'][$cell[0]], $orders['boxes']))->toBe(['order.viewAny', 'order.view', 'order.create', 'order.update', 'order.delete', 'order.deleteAny'])
        ->and(finProtectorRegistryFindings(OrderResource::class))->toBe([
            [FindingType::InvalidValue, ['layer' => 'discovery', 'field' => 'abilities', 'expected' => 'string', 'given' => 'array'], 'staff'],
            [FindingType::InvalidValue, ['layer' => 'discovery', 'field' => 'abilities', 'expected' => 'string', 'given' => 'float'], 'staff'],
            [FindingType::InvalidValue, ['layer' => 'discovery', 'field' => 'abilities', 'expected' => 'string', 'given' => 'bool'], 'staff'],
            [FindingType::InvalidValue, ['layer' => 'discovery', 'field' => 'abilities', 'expected' => 'string', 'given' => 'null'], 'staff'],
            [FindingType::InvalidValue, ['layer' => 'discovery', 'field' => 'abilities', 'expected' => 'string', 'given' => 'stdClass'], 'staff'],
        ]);
});

it('records an exact key that is no text that a host\'s discovery hands over, and builds that ability\'s key as if none was given', function (): void {
    config()->set('fin-protector.resolvers.discovery', NonTextKeyDiscovery::class);

    $tree = app(PermissionTree::class)->for('web');
    $orders = array_values(array_filter($tree['sections'][1]['groups'][0]['rows'], fn (array $row): bool => $row['label'] === 'Orders'))[0];

    expect(finProtectorEntry(OrderResource::class, 'staff')->keys)->toBe([
        'viewAny' => 'order.viewAny',
        'view' => 'order.view',
        'create' => 'order.create',
        'update' => 'order.update',
        'delete' => 'order.delete',
        'deleteAny' => 'order.deleteAny',
    ])
        // No box without a name, and none that nobody can tick.
        ->and(finProtectorEntry(OrderResource::class, 'staff')->refused)->toBe([])
        ->and(finProtectorEntry(OrderResource::class, 'staff')->entity->keys)->toBe([])
        ->and(array_map(fn (array $cell): string => $tree['keys'][$cell[0]], $orders['boxes']))->toBe(['order.viewAny', 'order.view', 'order.create', 'order.update', 'order.delete', 'order.deleteAny'])
        ->and(finProtectorRegistryFindings(OrderResource::class))->toBe([
            [FindingType::InvalidValue, ['layer' => 'discovery', 'field' => 'keys', 'expected' => 'string', 'given' => 'float', 'ability' => 'view'], 'staff'],
            [FindingType::InvalidValue, ['layer' => 'discovery', 'field' => 'keys', 'expected' => 'string', 'given' => 'bool', 'ability' => 'create'], 'staff'],
            [FindingType::InvalidValue, ['layer' => 'discovery', 'field' => 'keys', 'expected' => 'string', 'given' => 'array', 'ability' => 'update'], 'staff'],
            [FindingType::InvalidValue, ['layer' => 'discovery', 'field' => 'keys', 'expected' => 'string', 'given' => 'stdClass', 'ability' => 'delete'], 'staff'],
        ]);
});

it('hands a host\'s group resolver the cleaned entry of the resource that shows a widget, not the one discovery gave', function (): void {
    config()->set('fin-protector.resolvers', ['discovery' => NonTextAbilitiesOnPostsDiscovery::class, 'groups' => AbilityCountingGroups::class]);

    expect(finProtectorEntry(PostStats::class, 'admin')?->group)->toBe('PostResource: viewAny, view, create, update, delete, restore, restoreAny, forceDelete, forceDeleteAny, publish')
        ->and(finProtectorRegistryFindings(PostStats::class))->toBe([]);
});

it('reads an exact key that a host\'s discovery hands over as a number like the text of that number: refused as made only of digits', function (): void {
    config()->set('fin-protector.resolvers.discovery', IntegerKeyDiscovery::class);

    $asNumber = [finProtectorRegistryFindings(ThingResource::class), finProtectorEntry(ThingResource::class, 'admin')->refused, finProtectorEntry(ThingResource::class, 'admin')->keys];

    expect($asNumber[0])->toBe([[FindingType::UnsafeKey, ['reason' => 'digits', 'ability' => 'view', 'key' => '123'], 'admin']])
        ->and($asNumber[1])->toBe(['view' => ['reason' => 'digits', 'label' => 'View', 'key' => '123']])
        ->and(FinProtector::keys())->each->toBeString();

    // The same key as text, from the config.
    config()->set('fin-protector.resolvers.discovery', null);
    config()->set('fin-protector.overrides', [ThingResource::class => ['keys' => ['view' => '123']]]);
    FinProtector::forget();

    expect([finProtectorRegistryFindings(ThingResource::class), finProtectorEntry(ThingResource::class, 'admin')->refused, finProtectorEntry(ThingResource::class, 'admin')->keys])->toBe($asNumber);
});

it('records resolvers that is not an array, and reads with the package\'s own four classes', function (): void {
    config()->set('fin-protector.resolvers', ShoutingLabels::class);

    expect(finProtectorRegistryFindings('resolvers'))->toBe([
        [FindingType::InvalidValue, ['layer' => 'config', 'field' => 'resolvers', 'expected' => 'array'], null],
    ])
        ->and(finProtectorEntry(PostResource::class, 'admin')->label)->toBe('Posts')
        ->and(finProtectorEntry(PostResource::class, 'admin')->group)->toBe('Blog')
        ->and(finProtectorEntry(OrderResource::class, 'staff')->keys['view'])->toBe('order.view')
        ->and(FinProtector::findings())->toHaveCount(3);
});

it('records a name under resolvers that is none of the four', function (): void {
    config()->set('fin-protector.resolvers', ['key' => KeyBuilder::class]);

    expect(finProtectorRegistryFindings('resolvers'))->toBe([
        [FindingType::UnknownArgument, ['layer' => 'config', 'argument' => 'key'], null],
    ]);
});

it('reads a host file that names one resolver and leaves the others out', function (): void {
    config()->set('fin-protector.resolvers', ['labels' => ShoutingLabels::class]);

    expect(finProtectorEntry(PostResource::class, 'admin')->label)->toBe('POSTS')
        ->and(finProtectorEntry(PostResource::class, 'admin')->keys['viewAny'])->toBe('post.viewAny')
        ->and(FinProtector::findings())->toHaveCount(2);
});

it('gives an ability its name as words when the host\'s label resolver throws for it, and records it', function (): void {
    config()->set('fin-protector.resolvers', ['labels' => FailingLabels::class]);
    config()->set('fin-protector.overrides', [OrderResource::class => ['add' => ['markPaid' => 'fails', 'refund' => 'Refund the order']]]);

    $orders = finProtectorEntry(OrderResource::class, 'staff');

    expect($orders->abilityLabels['markPaid'])->toBe('Mark paid')
        ->and($orders->abilityLabels['refund'])->toBe('Refund the order')
        ->and($orders->abilityLabels['viewAny'])->toBe('List')
        ->and($orders->keys['markPaid'])->toBe('order.markPaid')
        ->and(FinProtector::find('order.markPaid')->label)->toBe('Mark paid')
        ->and(finProtectorRegistryFindings(OrderResource::class))->toBe([
            [FindingType::ClassFailed, ['method' => 'abilityLabel', 'message' => 'ability label failed'], 'staff'],
        ]);
});

it('gives an entry no description when the host\'s label resolver throws for it, and records it', function (): void {
    config()->set('fin-protector.resolvers', ['labels' => FailingLabels::class]);
    config()->set('fin-protector.overrides', [OrderResource::class => ['description' => 'fails'], PostResource::class => ['description' => 'Everything on the blog']]);

    $orders = finProtectorEntry(OrderResource::class, 'staff');

    expect($orders->description)->toBeNull()
        ->and($orders->label)->toBe('Orders')
        ->and($orders->keys['view'])->toBe('order.view')
        ->and(finProtectorEntry(PostResource::class, 'staff')->description)->toBe('Everything on the blog')
        ->and(finProtectorRegistryFindings(OrderResource::class))->toBe([
            [FindingType::ClassFailed, ['method' => 'description', 'message' => 'description failed'], 'staff'],
        ]);
});

it('labels a custom permission by its key as words when the host\'s label resolver throws for it, and records it', function (): void {
    config()->set('fin-protector.resolvers', ['labels' => FailingLabels::class]);
    config()->set('fin-protector.custom', ['impersonate-users' => ['label' => 'fails'], 'reports.export' => ['label' => 'Export reports']]);

    expect(FinProtector::find('impersonate-users')->label)->toBe('Impersonate users')
        ->and(FinProtector::find('reports.export')->label)->toBe('Export reports')
        ->and(FinProtector::find('acme.purge')->label)->toBe('Purge the media library')
        ->and(finProtectorRegistryFindings('impersonate-users'))->toBe([
            [FindingType::ClassFailed, ['method' => 'customLabel', 'message' => 'custom label failed'], null],
        ]);
});

it('lets a label resolver read the permissions in another language while they are read in this one', function (): void {
    config()->set('fin-protector.resolvers', ['labels' => BilingualLabels::class]);
    config()->set('fin-protector.overrides', [OrderResource::class => ['label' => 'fin-protector::editor.general']]);

    expect(finProtectorEntry(OrderResource::class, 'staff')->label)->toBe('General / Allgemein')
        ->and(array_filter(FinProtector::findings(), fn ($finding): bool => $finding->type === FindingType::ClassFailed))->toBe([]);
});

it('runs discovery once per build', function (): void {
    config()->set('fin-protector.resolvers', ['discovery' => RenamingDiscovery::class]);
    RenamingDiscovery::$runs = 0;

    FinProtector::keys();
    FinProtector::find('order.view');
    FinProtector::entities();
    FinProtector::collisions();

    expect(RenamingDiscovery::$runs)->toBe(1);

    app()->setLocale('fr');
    FinProtector::entities();

    expect(RenamingDiscovery::$runs)->toBe(2);

    FinProtector::forget();
    FinProtector::entities();

    expect(RenamingDiscovery::$runs)->toBe(3);
});

it('runs no discovery when the app boots or when a panel page is served, and one on the first read', function (): void {
    config()->set('fin-protector.resolvers', ['discovery' => RenamingDiscovery::class]);
    RenamingDiscovery::$runs = 0;

    expect(app()->resolved(PermissionRegistry::class))->toBeFalse();

    $user = User::create(['name' => 'Probe', 'email' => 'probe@example.com']);

    $this->actingAs($user)->get('/admin')->assertOk();
    $this->actingAs($user)->get('/admin/things/archive')->assertOk();
    $this->usesPanel('admin', $user);
    Livewire::test(Dashboard::class)->assertOk();

    expect(app()->resolved(PermissionRegistry::class))->toBeFalse()
        ->and(RenamingDiscovery::$runs)->toBe(0);

    FinProtector::keys();

    expect(app()->resolved(PermissionRegistry::class))->toBeTrue()
        ->and(RenamingDiscovery::$runs)->toBe(1);
});
