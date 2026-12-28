<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Registry;

use PhpToken;
use ReflectionMethod;
use Throwable;

/**
 * A method's own source as tokens, wherever it is written: in the class, in
 * a parent or in a trait. Blanks and comments are left out.
 */
final class MethodSource
{
    /**
     * From the function keyword to the brace that closes the method. Empty
     * where there is no body to read: an abstract method, one of PHP's own,
     * a file that is gone.
     *
     * @return list<PhpToken>
     */
    public static function of(ReflectionMethod $method): array
    {
        try {
            $file = $method->getFileName();
            $lines = ! $method->isAbstract() && is_string($file) && is_file($file) ? file($file) : false;

            if ($lines === false || $method->getStartLine() === false) {
                return [];
            }

            $source = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
            $tokens = array_values(array_filter(PhpToken::tokenize('<?php '.$source), static fn (PhpToken $token): bool => ! $token->isIgnorable()));

            return self::upToItsEnd(array_slice($tokens, self::start($tokens, $method->getName())));
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * What stands between the quotes of a text.
     */
    public static function literal(PhpToken $token): string
    {
        return stripcslashes(substr($token->text, 1, -1));
    }

    /**
     * Where the method begins. More than one can start on its first line, so
     * it is the one of that name. A trait can hand a method on under another
     * name, and then the first is taken.
     *
     * @param  list<PhpToken>  $tokens
     */
    private static function start(array $tokens, string $name): int
    {
        $first = null;

        foreach ($tokens as $place => $token) {
            if (! $token->is(T_FUNCTION)) {
                continue;
            }

            $first ??= $place;
            $named = $tokens[$place + 1] ?? null;

            // function &rows()
            if ($named?->text === '&') {
                $named = $tokens[$place + 2] ?? null;
            }

            if ($named !== null && strcasecmp($named->text, $name) === 0) {
                return $place;
            }
        }

        return $first ?? count($tokens);
    }

    /**
     * More can stand on the last line than the method, so it is cut at the
     * brace that closes it.
     *
     * @param  list<PhpToken>  $tokens
     *
     * @return list<PhpToken>
     */
    private static function upToItsEnd(array $tokens): array
    {
        $depth = 0;

        foreach ($tokens as $place => $token) {
            // By its id and not by its text: a brace alone can be a piece of a text too, as in "{$name}}".
            if (in_array($token->id, [ord('{'), T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true)) {
                $depth++;
            } elseif ($token->id === ord('}') && --$depth === 0) {
                return array_slice($tokens, 0, $place + 1);
            }
        }

        return [];
    }
}
