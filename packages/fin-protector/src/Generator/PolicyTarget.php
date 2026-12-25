<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

/**
 * Where one model's policy goes: the class and its file. Where no target
 * could be worked out, both are null and the reason says why.
 */
final class PolicyTarget
{
    /**
     * @param  string|null  $class  the policy class, or null with a reason
     * @param  string|null  $file  its absolute path, or null with a reason
     * @param  string|null  $package  the model's Composer package by its full name ("spatie/laravel-permission"), or null for a model of the app
     * @param  string|null  $reason  why there is no target, or null
     */
    public function __construct(
        public readonly ?string $class,
        public readonly ?string $file,
        public readonly ?string $package,
        public readonly ?string $reason = null,
    ) {}
}
