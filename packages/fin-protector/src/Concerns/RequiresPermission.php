<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Concerns;

use Filament\Pages\Page;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Widgets\Widget;
use FinityLabs\FinProtector\Registry\KeyResolver;

/**
 * Closes a page or a widget to whoever does not hold its view permission,
 * and lists the class in the role editor. What the parent class asks still
 * counts: both have to say yes. A class that writes canAccess() or
 * canView() itself stands in the trait's place, and asks for the
 * permission with static::hasPermission().
 */
trait RequiresPermission
{
    /**
     * Filament asks canAccess() of a page and canView() of a widget. On any
     * other component, a login page for one, it asks neither, so the trait
     * does.
     */
    #[Unexposed]
    public function bootRequiresPermission(): void
    {
        abort_unless($this instanceof Page || $this instanceof Widget || static::canAccess(), 403);
    }

    /**
     * @param  array<string, mixed>  $parameters  what Filament hands a resource's page
     */
    #[Unexposed]
    public static function canAccess(array $parameters = []): bool
    {
        // The resolver is asked and not static::hasPermission(), so a method of that name on the class opens nothing by itself.
        return app(KeyResolver::class)->allows(static::class)
            && (! method_exists(parent::class, 'canAccess') || parent::canAccess($parameters));
    }

    /**
     * @param  mixed  ...$parameters  the tenant, on a tenant's profile page
     */
    #[Unexposed]
    public static function canView(mixed ...$parameters): bool
    {
        return app(KeyResolver::class)->allows(static::class)
            && (! method_exists(parent::class, 'canView') || parent::canView(...$parameters));
    }

    /**
     * Whether the one signed in on the current panel holds the permission
     * of that ability. Nobody signed in is a no.
     */
    #[Unexposed]
    public static function hasPermission(string $ability = 'view'): bool
    {
        return app(KeyResolver::class)->allows(static::class, $ability);
    }

    /**
     * The key the role editor shows for that ability, for a route, an
     * action's authorize() or a test.
     */
    #[Unexposed]
    public static function permissionKey(string $ability = 'view'): string
    {
        return app(KeyResolver::class)->key(static::class, $ability);
    }
}
