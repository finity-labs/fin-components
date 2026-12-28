<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Registry;

use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Resources\Pages\Page as ResourcePage;
use Filament\Resources\Resource;
use Filament\Widgets\Widget;
use FinityLabs\FinProtector\Contracts\BuildsPermissionKeys;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Enums\EntityType;
use FinityLabs\FinProtector\Support\KeyRules;
use FinityLabs\FinProtector\Support\Text;
use Illuminate\Contracts\Auth\Access\Authorizable;
use InvalidArgumentException;
use LogicException;
use Throwable;

/**
 * The keys of one class, from that class and the config alone, by the steps
 * the registry takes for it. The registry is not read, so a check on a
 * request costs one class and not the whole app. What only the app as a
 * whole shows is not seen here: another class with the same key, a discovery
 * class of the host's that changes one, and how a page or a widget is
 * registered.
 */
final class KeyResolver
{
    /** @var array<string, array<string, string|null>> by panel and class: ability => key, null where the key cannot be a permission name */
    private array $keys = [];

    /** @var array<string, true> by panel and class, those that are being read at this moment */
    private array $reading = [];

    /** @var mixed the package's config as it was when the keys were built */
    private mixed $settings = null;

    public function __construct(
        private readonly PanelDiscovery $discovery,
        private readonly PanelContext $context,
        private readonly HostResolver $resolvers,
    ) {}

    /**
     * The key of one ability, as the editor shows it. A class that has no
     * box of its own, and a key that cannot be a permission name, give a
     * name no role can be given in the editor, so a check for it refuses.
     *
     * @throws InvalidArgumentException for an ability the class does not have
     */
    public function key(string $class, string $ability = 'view'): string
    {
        // Never the key of a resource's model: a role can hold that one.
        if (self::hasNoBox($class)) {
            return self::closed($class, $ability);
        }

        $keys = $this->keys($class, is_a($class, Widget::class, true) ? EntityType::Widget : EntityType::Page);

        if (! array_key_exists($ability, $keys)) {
            throw new InvalidArgumentException($class.' has no ability ['.$ability.']. It has: '.implode(', ', array_keys($keys)).'.');
        }

        return $keys[$ability] ?? self::closed($class, $ability);
    }

    /**
     * Every ability of the class with its key, or with null where the key
     * cannot be a permission name. Read with the current panel, or with the
     * default one outside a panel.
     *
     * @return array<string, string|null>
     */
    public function keys(string $class, EntityType $type): array
    {
        // While nothing changed the config this is one and the same array, and PHP compares no value of it.
        $settings = config('fin-protector');

        if ($settings !== $this->settings) {
            $this->keys = [];
            $this->settings = $settings;
        }

        $panel = self::panel();
        $place = $panel?->getId()."\0".$class;

        if (isset($this->keys[$place])) {
            return $this->keys[$place];
        }

        // Its own declaration asks for its key, a description that shows it for one. Without this the two would ask each other without end. The reader catches it and drops that one field.
        if (isset($this->reading[$place])) {
            throw new LogicException($class.' asks for its own key while its declaration is read.');
        }

        $this->reading[$place] = true;

        try {
            return $this->keys[$place] = $this->read($type, $class, $panel);
        } finally {
            unset($this->reading[$place]);
        }
    }

    /**
     * Whether the one signed in holds the permission of an ability: on the
     * current panel, or on the default one outside a panel. Nobody signed
     * in, and an app with no panel to ask, is a no.
     *
     * @throws InvalidArgumentException for an ability the class does not have
     */
    public function allows(string $class, string $ability = 'view'): bool
    {
        // The key first, so a slip in the ability's name is told to a guest as well.
        $key = $this->key($class, $ability);
        $user = self::panel()?->auth()->user();

        return $user instanceof Authorizable && $user->can($key);
    }

    /**
     * The keys of a resource the editor lists, as the registry's first entry
     * for it has them: read in the first panel that carries it and is not
     * left out, whichever panel is current. None for a resource that is left
     * out.
     *
     * @return array<string, string>
     */
    public function ofResource(string $class): array
    {
        if (in_array($class, self::listOf('exclude'), true)) {
            return [];
        }

        $skipped = self::listOf('exclude_panels');

        foreach (Filament::getPanels() as $panel) {
            if (in_array($panel->getId(), $skipped, true)) {
                continue;
            }

            if (isset(PanelDiscovery::resourcesOf($panel)[$class])) {
                return $this->context->within($panel, fn (): array => array_filter($this->keys($class, EntityType::Resource), is_string(...)));
            }
        }

        return [];
    }

    /**
     * One key as it is built, for the registry and for a class by itself:
     * the exact key where one is given, else the builder's answer. A number
     * is read as the text it would be stored as.
     */
    public static function build(Entity $entity, string $ability, BuildsPermissionKeys $builder): mixed
    {
        $key = $entity->keys[$ability] ?? $builder->key($entity, $ability);

        return Text::isNumber($key) ? (string) $key : $key;
    }

    /**
     * Whether a class has no box for itself: a resource's boxes are its
     * model's, and a resource's own page is never listed.
     */
    public static function hasNoBox(string $class): bool
    {
        return is_a($class, Resource::class, true) || is_a($class, ResourcePage::class, true);
    }

    /**
     * What the config leaves out, under exclude or exclude_panels, as the
     * registry reads it: a setting that is no array leaves nothing out, and
     * neither does an entry that names nothing.
     *
     * @return list<string>
     */
    public static function listOf(string $setting): array
    {
        $value = config('fin-protector.'.$setting);

        return is_array($value) ? array_values(array_filter($value, PanelDiscovery::isName(...))) : [];
    }

    /**
     * @return array<string, string|null>
     */
    private function read(EntityType $type, string $class, ?Panel $panel): array
    {
        $read = function () use ($type, $class, $panel): array {
            // What is wrong with the setting is the registry's to tell.
            $findings = [];
            $builder = $this->resolvers->make('keys', BuildsPermissionKeys::class, KeyBuilder::class, $findings);
            $entity = $this->discovery->entity($type, $class, (string) $panel?->getId());
            $registration = $type === EntityType::Resource && $panel !== null ? PanelDiscovery::resourcesOf($panel)[$class] ?? null : null;

            // entity() does not say how a class is registered, and a builder of the app's can read it. For a resource the panel's own lists say it.
            if ($registration !== null) {
                $entity = $entity->with(registeredPlainly: $registration['plain'], configurationKeys: $registration['keys']);
            }

            $keys = [];

            foreach ($entity->abilities as $ability) {
                try {
                    $key = self::build($entity, $ability, $builder);
                } catch (Throwable) {
                    $key = null;
                }

                // The two the registry gives no box for. A key it only warns of has one.
                $keys[$ability] = is_string($key) && ! in_array(KeyRules::refusal($key), ['empty', 'digits'], true) ? $key : null;
            }

            return $keys;
        };

        return $panel === null ? $read() : $this->context->within($panel, $read);
    }

    /**
     * A name no role is given by the editor.
     */
    private static function closed(string $class, string $ability): string
    {
        return $class.'::'.$ability;
    }

    /**
     * The panel of the request, or the default one outside a panel. Null
     * where the app marks none as its default, which Filament would answer
     * with an exception.
     */
    private static function panel(): ?Panel
    {
        $current = Filament::getCurrentPanel();

        if ($current !== null) {
            return $current;
        }

        foreach (Filament::getPanels() as $panel) {
            if ($panel->isDefault()) {
                return $panel;
            }
        }

        return null;
    }
}
