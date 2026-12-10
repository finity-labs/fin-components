<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector;

use Filament\Contracts\Plugin;
use Filament\Panel;

class FinProtectorPlugin implements Plugin
{
    public const ID = 'fin-protector';

    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return self::ID;
    }

    public function register(Panel $panel): void {}

    public function boot(Panel $panel): void {}
}
