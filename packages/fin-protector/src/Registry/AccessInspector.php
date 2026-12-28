<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Registry;

use Filament\Widgets\Widget;
use FinityLabs\FinProtector\Concerns\RequiresPermission;
use FinityLabs\FinProtector\Data\AccessReport;
use FinityLabs\FinProtector\Enums\AccessState;
use PhpToken;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

/**
 * Reads whether a page or a widget asks for the permission of its view box.
 * The method in force tells: the trait's, one of Filament's own classes', or
 * one the app or a package wrote. The last is read as tokens. That is a
 * reading of the source and not a proof: it finds the question and not what
 * is made of the answer, and a question that stands in another method is not
 * found.
 */
final class AccessInspector
{
    /**
     * @param  class-string  $class
     * @param  string|null  $key  the key of its view box, null where it has none
     *
     * @throws RuntimeException where the method in force is the app's or a package's and its source cannot be read
     */
    public function inspect(string $class, ?string $key): AccessReport
    {
        $asked = new ReflectionClass($class);
        $name = $asked->isSubclassOf(Widget::class) ? 'canView' : 'canAccess';
        $usesTrait = self::usesTrait($class);

        if (! $asked->hasMethod($name)) {
            return new AccessReport(AccessState::Open, $usesTrait, $name, $class);
        }

        $method = $asked->getMethod($name);
        $state = self::stateOf($method, $asked, $key);

        // PHP says nothing when a class's own method hides the one of its trait.
        if ($usesTrait && $state !== AccessState::Checked) {
            $state = AccessState::TraitReplaced;
        }

        return new AccessReport($state, $usesTrait, $name, $method->getDeclaringClass()->getName());
    }

    /**
     * Whether the class, one of its parents or a trait of theirs has the
     * trait.
     */
    public static function usesTrait(string $class): bool
    {
        return in_array(RequiresPermission::class, class_uses_recursive($class), true);
    }

    /**
     * @param  ReflectionClass<object>  $asked  the page or the widget that is looked at. The method can be a parent's
     */
    private static function stateOf(ReflectionMethod $method, ReflectionClass $asked, ?string $key): AccessState
    {
        if (self::isTheTraits($method)) {
            return AccessState::Checked;
        }

        $writer = $method->getDeclaringClass();

        if (str_starts_with($writer->getName(), 'Filament\\')) {
            return AccessState::Open;
        }

        $body = self::body($method);

        if (count($body) === 3 && $body[0]->is(T_RETURN) && strcasecmp($body[1]->text, 'true') === 0) {
            return AccessState::Open;
        }

        if (self::namesTheKey($body, $key) || self::asksTheTrait($body, $writer, $asked)) {
            return AccessState::Checked;
        }

        $parent = $writer->getParentClass();

        if ($parent === false || ! $parent->hasMethod($method->getName()) || ! self::asksTheParent($body, $method->getName())) {
            return AccessState::OwnRule;
        }

        $answer = self::stateOf($parent->getMethod($method->getName()), $asked, $key);

        return $answer === AccessState::Checked || self::handsTheAnswerOn($body, $method->getName()) ? $answer : AccessState::OwnRule;
    }

    /**
     * What stands between the method's braces.
     *
     * @return list<PhpToken>
     */
    private static function body(ReflectionMethod $method): array
    {
        foreach ($tokens = MethodSource::of($method) as $place => $token) {
            if ($token->text === '{') {
                return array_slice($tokens, $place + 1, -1);
            }
        }

        throw new RuntimeException('its source cannot be read');
    }

    /**
     * @param  list<PhpToken>  $body
     */
    private static function namesTheKey(array $body, ?string $key): bool
    {
        foreach ($body as $token) {
            if ($token->is(T_CONSTANT_ENCAPSED_STRING) && MethodSource::literal($token) === $key) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the class calls on itself a method whose code is the trait's,
     * under whatever name, and for view. With no ability it is for view, and
     * an ability that cannot be read counts as view too: a variable, a sum of
     * texts, a constant of another class.
     *
     * @param  list<PhpToken>  $body
     * @param  ReflectionClass<object>  $writer
     * @param  ReflectionClass<object>  $asked
     */
    private static function asksTheTrait(array $body, ReflectionClass $writer, ReflectionClass $asked): bool
    {
        foreach ($body as $place => $token) {
            if (! $token->is(T_STRING) || ! isset($body[$place - 2], $body[$place + 2]) || ! $body[$place - 1]->is([T_DOUBLE_COLON, T_OBJECT_OPERATOR]) || $body[$place + 1]->text !== '(') {
                continue;
            }

            $on = self::named($body[$place - 2], $writer, $asked);

            if ($on === null || ! $on->hasMethod($token->text) || ! self::isTheTraits($on->getMethod($token->text))) {
                continue;
            }

            // By its own name a class asks for its own permission, and that is not a child's.
            if ($writer->getName() !== $asked->getName() && strcasecmp($body[$place - 2]->text, $writer->getShortName()) === 0) {
                continue;
            }

            if (in_array(self::ability(array_slice($body, $place + 2), $writer, $asked), [null, 'view'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The class a method means by the word before the two colons or the
     * arrow. Null for every other class: another page's permission is not
     * this one's.
     *
     * @param  ReflectionClass<object>  $writer
     * @param  ReflectionClass<object>  $asked
     *
     * @return ReflectionClass<object>|null
     */
    private static function named(PhpToken $word, ReflectionClass $writer, ReflectionClass $asked): ?ReflectionClass
    {
        return match (strtolower($word->text)) {
            'static', '$this' => $asked,
            'self', strtolower($writer->getShortName()) => $writer,
            'parent' => $writer->getParentClass() ?: null,
            default => null,
        };
    }

    /**
     * The ability a call names, as a text or as a constant of the class.
     * Null where it names none or it cannot be read.
     *
     * @param  list<PhpToken>  $tokens  what follows the opening bracket
     * @param  ReflectionClass<object>  $writer
     * @param  ReflectionClass<object>  $asked
     */
    private static function ability(array $tokens, ReflectionClass $writer, ReflectionClass $asked): mixed
    {
        // hasPermission(ability: 'export')
        if (($tokens[1] ?? null)?->text === ':') {
            $tokens = array_slice($tokens, 2);
        }

        $endsAt = static fn (int $place): bool => in_array(($tokens[$place] ?? null)?->text, [')', ','], true);

        if ($endsAt(1) && $tokens[0]->is(T_CONSTANT_ENCAPSED_STRING)) {
            return MethodSource::literal($tokens[0]);
        }

        $on = $endsAt(3) && $tokens[1]->is(T_DOUBLE_COLON) ? self::named($tokens[0], $writer, $asked) : null;

        return $on?->hasConstant($tokens[2]->text) ? $on->getConstant($tokens[2]->text) : null;
    }

    /**
     * PHP says that the class which uses a trait declares the trait's
     * methods. Only the file tells whose code it is.
     */
    private static function isTheTraits(ReflectionMethod $method): bool
    {
        return $method->getFileName() === (new ReflectionClass(RequiresPermission::class))->getFileName();
    }

    /**
     * @param  list<PhpToken>  $body
     */
    private static function asksTheParent(array $body, string $method): bool
    {
        foreach ($body as $place => $token) {
            if (strcasecmp($token->text, 'parent') === 0 && ($body[$place + 1] ?? null)?->is(T_DOUBLE_COLON) && strcasecmp(($body[$place + 2] ?? null)->text ?? '', $method) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether "return parent::canAccess(...);" is the whole body.
     *
     * @param  list<PhpToken>  $body
     */
    private static function handsTheAnswerOn(array $body, string $method): bool
    {
        if (! $body[0]->is(T_RETURN) || strcasecmp($body[1]->text, 'parent') !== 0 || strcasecmp(($body[3] ?? null)->text ?? '', $method) !== 0) {
            return false;
        }

        $depth = 0;

        foreach (array_slice($body, 4) as $place => $token) {
            $depth += match ($token->id) {
                ord('(') => 1,
                ord(')') => -1,
                default => 0,
            };

            // The bracket that closes the call, with the semicolon after it and nothing more.
            if ($depth === 0) {
                return $place + 6 === count($body);
            }
        }

        return false;
    }
}
