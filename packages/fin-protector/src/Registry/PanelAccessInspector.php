<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Registry;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use FinityLabs\FinProtector\Concerns\HasPanelAccess;
use Illuminate\Database\Eloquent\Model;
use PhpToken;
use ReflectionClass;
use ReflectionMethod;
use Throwable;

/**
 * Whether anything asks for a panel's access permission: reads the
 * canAccessPanel() of the user model of the panel's guard, as it is
 * written, and calls nothing. A reading is kept by guard, model and key,
 * and the container hands out one inspector per request or job.
 *
 * hidesTheHelper is true where the method that was read calls
 * $this->hasPanelPermission() on a model with the trait, and the method of
 * that name in force on the model is not the trait's own: one of the
 * model's, of a parent or of another trait. The call then asks for nothing.
 */
final class PanelAccessInspector
{
    /** The trait's own method answers. */
    public const TRAIT = 'trait';

    /** A method of the model's own that calls the trait's hasPanelPermission(). */
    public const HELPER = 'helper';

    /** A method of the model's own that names the key as text. */
    public const NAMES_KEY = 'names-key';

    /** A method of the model's own that does neither, also where it calls a hasPanelPermission() that is not the trait's. */
    public const OWN = 'own';

    /** The model has no canAccessPanel() at all. */
    public const NONE = 'none';

    /** No user model could be read for the guard. */
    public const UNREAD = 'unread';

    /** @var array<string, array{state: string, model: string|null, why: string|null, isFilamentUser: bool, usesTheTrait: bool, hidesTheHelper: bool, file: string|null}> */
    private array $read = [];

    /**
     * @return array{state: string, model: string|null, why: string|null, isFilamentUser: bool, usesTheTrait: bool, hidesTheHelper: bool, file: string|null}
     */
    public function inspect(Panel $panel, ?string $key): array
    {
        $guard = $panel->getAuthGuard();
        [$model, $why] = self::modelOf($guard);

        // The guard is part of the place: where no model can be read the reason names the guard.
        return $this->read[$guard."\0".$model."\0".$key] ??= $this->read($model, $why, $key);
    }

    /**
     * Whether the reading says that the permission is asked for, and that
     * Filament asks the method at all.
     *
     * @param  array{state: string, isFilamentUser: bool}  $reading
     */
    public static function asks(array $reading): bool
    {
        return $reading['isFilamentUser'] && in_array($reading['state'], [self::TRAIT, self::HELPER, self::NAMES_KEY], true);
    }

    /**
     * The Eloquent model the guard's provider names, read from the auth
     * config alone, or why none could be read.
     *
     * @return array{0: class-string<Model>|null, 1: string|null}
     */
    public static function modelOf(string $guard): array
    {
        $provider = config('auth.guards.'.$guard.'.provider');

        if (! is_string($provider) || $provider === '') {
            return [null, 'the guard '.$guard.' names no provider'];
        }

        $settings = config('auth.providers.'.$provider);

        if (! is_array($settings)) {
            return [null, 'the provider '.$provider.' of the guard '.$guard.' is not in config/auth.php'];
        }

        if (($settings['driver'] ?? null) !== 'eloquent') {
            return [null, 'the provider '.$provider.' of the guard '.$guard.' is not an Eloquent one'];
        }

        $model = $settings['model'] ?? null;

        if (! is_string($model) || ! class_exists($model) || ! is_a($model, Model::class, true)) {
            return [null, 'the provider '.$provider.' of the guard '.$guard.' names no model class'];
        }

        return [$model, null];
    }

    /**
     * @return array{state: string, model: string|null, why: string|null, isFilamentUser: bool, usesTheTrait: bool, hidesTheHelper: bool, file: string|null}
     */
    private function read(?string $model, ?string $why, ?string $key): array
    {
        if ($model === null) {
            return ['state' => self::UNREAD, 'model' => null, 'why' => $why, 'isFilamentUser' => false, 'usesTheTrait' => false, 'hidesTheHelper' => false, 'file' => null];
        }

        $usesTheTrait = in_array(HasPanelAccess::class, class_uses_recursive($model), true);
        $file = (new ReflectionClass($model))->getFileName() ?: null;
        $base = ['model' => $model, 'why' => null, 'isFilamentUser' => is_a($model, FilamentUser::class, true), 'usesTheTrait' => $usesTheTrait, 'hidesTheHelper' => false, 'file' => $file];

        if (! method_exists($model, 'canAccessPanel')) {
            return ['state' => self::NONE, ...$base];
        }

        try {
            $method = new ReflectionMethod($model, 'canAccessPanel');
            $state = $this->stateOf($method, $usesTheTrait, $key);

            // The helper in force on the model that is read, not on the class that wrote canAccessPanel(): a child can hide it beside its parent's method.
            if ($state !== self::HELPER || self::isTheTraits(new ReflectionMethod($model, 'hasPanelPermission'))) {
                return ['state' => $state, ...$base];
            }

            // The call reaches a method that is not the trait's, so it asks for nothing. The method is read again as one that calls no helper, and only a key it names counts then: where it also hands on to the trait's method, nothing tells which of the two answers.
            $again = $this->stateOf($method, false, $key);

            return ['state' => $again === self::NAMES_KEY ? self::NAMES_KEY : self::OWN, ...$base, 'hidesTheHelper' => true];
        } catch (Throwable) {
            return ['state' => self::OWN, ...$base];
        }
    }

    /**
     * PHP says that the class which uses a trait declares the trait's
     * methods, and says nothing when another method hides one of them. Only
     * the file tells whose code it is.
     */
    private static function isTheTraits(ReflectionMethod $method): bool
    {
        return $method->getFileName() === (new ReflectionClass(HasPanelAccess::class))->getFileName();
    }

    /**
     * A method that only hands on to its parent's is read as the parent's.
     */
    private function stateOf(ReflectionMethod $method, bool $usesTheTrait, ?string $key, int $depth = 0): string
    {
        if ($method->getFileName() === (new ReflectionClass(HasPanelAccess::class))->getFileName()) {
            return self::TRAIT;
        }

        $tokens = MethodSource::of($method);
        $names = false;

        foreach ($tokens as $place => $token) {
            // $this->hasPanelPermission(...), of the trait and of nothing else.
            if ($usesTheTrait
                && $token->is(T_STRING)
                && strcasecmp($token->text, 'hasPanelPermission') === 0
                && ($tokens[$place + 1] ?? null)?->text === '('
                && ($tokens[$place - 1] ?? null)?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])
                && ($tokens[$place - 2] ?? null)?->text === '$this') {
                return self::HELPER;
            }

            if ($key !== null && $token->is(T_CONSTANT_ENCAPSED_STRING) && MethodSource::literal($token) === $key) {
                $names = true;
            }
        }

        if ($names) {
            return self::NAMES_KEY;
        }

        $parent = $method->getDeclaringClass()->getParentClass();

        if ($depth < 5 && $parent !== false && $parent->hasMethod('canAccessPanel') && self::callsParent($tokens)) {
            return $this->stateOf($parent->getMethod('canAccessPanel'), $usesTheTrait, $key, $depth + 1);
        }

        return self::OWN;
    }

    /**
     * @param  list<PhpToken>  $tokens
     */
    private static function callsParent(array $tokens): bool
    {
        foreach ($tokens as $place => $token) {
            $name = $tokens[$place + 2] ?? null;

            if ($token->is(T_STRING) && strcasecmp($token->text, 'parent') === 0
                && ($tokens[$place + 1] ?? null)?->is(T_DOUBLE_COLON)
                && $name !== null
                && strcasecmp($name->text, 'canAccessPanel') === 0) {
                return true;
            }
        }

        return false;
    }
}
