<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Panel;
use Filament\PanelRegistry;
use Filament\Resources\ResourceConfiguration;
use FinityLabs\FinProtector\Contracts\BuildsPermissionKeys;
use FinityLabs\FinProtector\Contracts\DiscoversPermissions;
use FinityLabs\FinProtector\Data\DiscoveryResult;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Facades\FinProtector;
use FinityLabs\FinProtector\FinProtectorPlugin;
use FinityLabs\FinProtector\Registry\PanelDiscovery;
use FinityLabs\FinProtector\Resources\Roles\RoleResource;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\ColonKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\DigitKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\PanelNamingKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\RegistrationKeys;
use FinityLabs\FinProtector\Tests\Fixtures\Resolvers\WrappingKeys;

/**
 * The keys of the registry's first entry for the Roles screen, which are the
 * ones the editor shows, and none where no entry is there. Never read
 * through permissionKeys(), which is what they are compared with.
 *
 * @return array<string, string>
 */
function finProtectorEditorRoleKeys(): array
{
    foreach (FinProtector::entities() as $entry) {
        if ($entry->entity->class === RoleResource::class) {
            return $entry->keys;
        }
    }

    return [];
}

it('asks for the keys the editor shows for the Roles screen, under every setting and on every panel', function (): void {
    $panels = array_keys(Filament::getPanels());
    $carrying = array_values(array_filter($panels, fn (string $panel): bool => in_array(RoleResource::class, Filament::getPanel($panel)->getResources(), true)));

    expect(count($carrying))->toBeGreaterThan(1);

    $throwing = get_class(new class implements BuildsPermissionKeys
    {
        public function key(Entity $entity, string $ability): string
        {
            return $ability === 'delete' ? throw new RuntimeException('no key for delete') : $entity->panel.'.'.$ability;
        }
    });

    $settings = [
        'as shipped' => [],
        'the screen left out' => ['exclude' => [RoleResource::class]],
        'exclude with a text' => ['exclude' => RoleResource::class],
        'exclude with null' => ['exclude' => null],
        'the first panel left out' => ['exclude_panels' => [$carrying[0]]],
        'all panels but the last left out' => ['exclude_panels' => array_slice($carrying, 0, -1)],
        'every panel left out' => ['exclude_panels' => $panels],
        'exclude_panels with a text' => ['exclude_panels' => $carrying[0]],
        'key settings' => ['keys' => ['format' => '{ability}:{model}', 'case' => 'pascal', 'ability_case' => 'pascal']],
        'key settings that say nothing' => ['keys' => ['format' => '{nothing}', 'case' => 'loud', 'ability_case' => 7]],
        'key settings that are no array' => ['keys' => 'none'],
        'an override with a base' => ['overrides' => [RoleResource::class => ['key' => 'roles', 'add' => ['audit']]]],
        'an override with exact keys' => ['overrides' => [RoleResource::class => ['keys' => ['viewAny' => 'see roles', 'delete' => '7']]]],
        'an override with only' => ['overrides' => [RoleResource::class => ['only' => ['viewAny', 'view']]]],
        'an override with except' => ['overrides' => [RoleResource::class => ['except' => ['replicate']]]],
        'an override that is no array' => ['overrides' => [RoleResource::class => 'x']],
        'overrides that are no array' => ['overrides' => 'x'],
        'default abilities' => ['default_abilities' => ['viewAny', 'view']],
        'default abilities that are no array' => ['default_abilities' => 'x'],
        'a builder that is silent on one ability' => ['resolvers' => ['keys' => ColonKeys::class]],
        'a builder that answers one ability with digits' => ['resolvers' => ['keys' => DigitKeys::class]],
        'a builder around the package\'s own' => ['resolvers' => ['keys' => WrappingKeys::class]],
        'a builder that names the current panel' => ['resolvers' => ['keys' => PanelNamingKeys::class]],
        'that builder, the first panel left out' => ['resolvers' => ['keys' => PanelNamingKeys::class], 'exclude_panels' => [$carrying[0]]],
        'a builder that throws for one ability' => ['resolvers' => ['keys' => $throwing]],
        'resolvers that are no array' => ['resolvers' => 'x'],
    ];

    $shipped = config('fin-protector');
    $different = [];

    foreach ($settings as $setting => $values) {
        config()->set('fin-protector', [...$shipped, ...$values]);

        foreach ([null, ...$panels] as $panel) {
            Filament::setCurrentPanel($panel === null ? null : Filament::getPanel($panel));

            // Both are asked under these settings, and neither from what the last ones built.
            FinProtector::forget();

            $asked = RoleResource::permissionKeys();
            $shown = finProtectorEditorRoleKeys();

            if ($asked !== $shown) {
                $different[$setting.', '.($panel ?? 'no panel').' current'] = ['asked' => $asked, 'shown' => $shown];
            }
        }
    }

    expect($different)->toBe([]);
});

it('asks for them on a panel the editor keeps because its id is only digits', function (): void {
    $panels = array_keys(Filament::getPanels());
    app(PanelRegistry::class)->register(Panel::make()->id('2024')->path('2024')->plugin(FinProtectorPlugin::make()));

    // The registry takes a name made only of digits for a mistake in the config, so that panel is not left out with the others.
    config()->set('fin-protector.exclude_panels', [...$panels, '2024']);

    expect(RoleResource::permissionKeys())->toBe(finProtectorEditorRoleKeys())
        ->and(RoleResource::permissionKeys())->toHaveKey('viewAny', 'laravel-permission.role.viewAny');
});

it('asks for them where the app\'s key builder reads how the Roles screen is registered', function (Closure $resources, string $viewAny): void {
    $others = array_keys(Filament::getPanels());
    app(PanelRegistry::class)->register(Panel::make()->id('registered')->path('registered')->resources($resources()));

    // That panel is the only one left in, so the screen's first entry is the one registered there.
    config()->set('fin-protector.exclude_panels', $others);
    config()->set('fin-protector.resolvers', ['keys' => RegistrationKeys::class]);

    foreach ([null, 'registered', $others[0]] as $panel) {
        Filament::setCurrentPanel($panel === null ? null : Filament::getPanel($panel));
        FinProtector::forget();

        expect(RoleResource::permissionKeys())->toBe(finProtectorEditorRoleKeys(), ($panel ?? 'no panel').' current')
            ->and(RoleResource::permissionKeys())->toHaveKey('viewAny', $viewAny);
    }
})->with([
    'by its name' => [fn (): array => [RoleResource::class], 'plain/0/0/laravel-permission.role.viewAny'],
    // What make('team') gives on a role resource of the app's own that names a $configurationClass.
    'as a configuration alone' => [fn (): array => [ResourceConfiguration::make(RoleResource::class, 'team')], 'other/1/0/laravel-permission.role.viewAny'],
    'as two configurations' => [fn (): array => [ResourceConfiguration::make(RoleResource::class, 'team'), ResourceConfiguration::make(RoleResource::class, 'office')], 'other/2/0/laravel-permission.role.viewAny'],
    'by its name and as a configuration' => [fn (): array => [RoleResource::class, ResourceConfiguration::make(RoleResource::class, 'team')], 'plain/1/0/laravel-permission.role.viewAny'],
]);

it('asks for the keys a discovery class of the app\'s gave the Roles screen', function (): void {
    $renaming = get_class(new class(app(PanelDiscovery::class)) implements DiscoversPermissions
    {
        public function __construct(private readonly PanelDiscovery $default) {}

        public function discover(): DiscoveryResult
        {
            $result = $this->default->discover();

            return $result->with(entities: array_map(
                fn (Entity $entity): Entity => $entity->class === RoleResource::class ? $entity->with(keys: ['viewAny' => 'ViewAny:Role']) : $entity,
                $result->entities,
            ));
        }
    });

    config()->set('fin-protector.resolvers', ['discovery' => $renaming]);

    expect(RoleResource::permissionKeys()['viewAny'])->toBe('ViewAny:Role')
        ->and(RoleResource::permissionKeys()['view'])->toBe('laravel-permission.role.view')
        ->and(RoleResource::permissionKeys())->toBe(finProtectorEditorRoleKeys());
});
