<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Generator;

use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Foundation\Auth\User as BaseUser;
use ReflectionClass;
use Throwable;

/**
 * What $authUser is typed with in a policy: Laravel's base user class, or
 * the contract where the base class would not take every user of the panels
 * that offer the model.
 *
 * A panel's user class is read as make:policy reads it: the panel's guard,
 * that guard's provider, that provider's model, from the config alone. No
 * panel is booted and no guard is resolved.
 *
 * The type is the base class where every one of those classes extends it,
 * also where the panels share one user class of their own. Where one does
 * not extend it, or a panel leads to no class at all, a method typed with
 * the base class would end in a TypeError for that panel's users, so the
 * type is the contract every user that can be asked can() satisfies.
 */
final class UserType
{
    /**
     * @param  list<string>  $panels  the ids of the panels that offer the model
     *
     * @return array{class: class-string, note: string|null} the note says why the type is the contract, for a line under -v
     */
    public function for(array $panels): array
    {
        $found = [];
        $without = [];

        foreach (array_unique($panels) as $panel) {
            $class = $this->userClassOf($panel);

            if ($class === null) {
                $without[] = $panel;
            } else {
                $found[$class] = $class;
            }
        }

        $found = array_values($found);
        $contract = '$authUser is typed with the contract '.Authorizable::class.': ';

        if ($found === [] && $without === []) {
            return ['class' => Authorizable::class, 'note' => $contract.'no panel is named'];
        }

        if ($without !== []) {
            return [
                'class' => Authorizable::class,
                'note' => $contract.'no user class is known for '
                    .(count($without) === 1 ? 'the panel ' : 'the panels ').implode(', ', $without)
                    .($found === [] ? '' : ' (found for the others: '.implode(', ', $found).')'),
            ];
        }

        $apart = array_values(array_filter($found, static fn (string $class): bool => ! is_a($class, BaseUser::class, true)));

        if ($apart === []) {
            return ['class' => BaseUser::class, 'note' => null];
        }

        return [
            'class' => Authorizable::class,
            'note' => $contract.implode(' and ', $apart).(count($apart) === 1 ? ' does' : ' do').' not extend '.BaseUser::class,
        ];
    }

    /**
     * The user class of a panel's guard, under the class's own name, or null
     * where the config leads to none: no such panel, no such guard, no
     * provider, a provider without a model, or a model that names no class.
     *
     * @return class-string|null
     */
    private function userClassOf(string $panel): ?string
    {
        try {
            $guard = Filament::getPanel($panel)?->getAuthGuard();
            $provider = $guard === null ? null : config("auth.guards.{$guard}.provider");
            $model = is_string($provider) ? config("auth.providers.{$provider}.model") : null;

            if (! is_string($model) || $model === '' || ! class_exists($model)) {
                return null;
            }

            return (new ReflectionClass($model))->getName();
        } catch (Throwable) {
            // A panel that cannot be read, or a class whose file fails while it loads: no class is known.
            return null;
        }
    }
}
