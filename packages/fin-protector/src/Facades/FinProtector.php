<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Facades;

use FinityLabs\FinProtector\Registry\PermissionRegistry;
use Illuminate\Support\Facades\Facade;

/**
 * @method static list<string> keys()
 * @method static array<string, \FinityLabs\FinProtector\Data\Permission> permissions()
 * @method static \FinityLabs\FinProtector\Data\Permission|null find(string $key)
 * @method static list<\FinityLabs\FinProtector\Data\EntityEntry> entities()
 * @method static list<\FinityLabs\FinProtector\Data\Finding> findings()
 * @method static list<\FinityLabs\FinProtector\Data\Collision> collisions()
 * @method static void forget()
 *
 * @see PermissionRegistry
 */
class FinProtector extends Facade
{
    /**
     * The registry lives for one request or one job, so the facade asks the
     * container every time and keeps no copy of its own.
     *
     * @var bool
     */
    protected static $cached = false;

    protected static function getFacadeAccessor(): string
    {
        return PermissionRegistry::class;
    }
}
