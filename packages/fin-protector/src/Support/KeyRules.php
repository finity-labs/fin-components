<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Support;

use Illuminate\Database\Schema\Builder as SchemaBuilder;

/**
 * Why a key cannot be a permission name. The one place that says so: the
 * registry asks it for its findings, and whatever else is handed a name
 * asks the same.
 *
 * It looks at one key. Two keys that differ only by case are a matter of
 * the keys together, and the editor's tree looks at that.
 */
final class KeyRules
{
    /** spatie reads each of these as a separator or a wildcard. */
    public const CHARACTERS = ['*', ',', '|'];

    /**
     * The first reason the key cannot be a permission name, or null for a
     * key that can: "empty", "digits", "character" or "length", looked for
     * in that order.
     */
    public static function refusal(string $key): ?string
    {
        return self::refusals($key)[0][0] ?? null;
    }

    /**
     * Every reason with its detail, as [reason, detail] rows in the order
     * empty, digits, character, length: one row per character found, with
     * the character, and the limit with a key that is too long. An empty
     * key has that one reason. No row for a key that can be a permission
     * name.
     *
     * @return list<array{0: string, 1: string|int|null}>
     */
    public static function refusals(string $key): array
    {
        if ($key === '') {
            return [['empty', null]];
        }

        $refusals = [];

        // spatie reads a number as an id, and PHP turns such a name into one as an array's key.
        if (Text::isNumber($key)) {
            $refusals[] = ['digits', null];
        }

        foreach (self::CHARACTERS as $character) {
            if (str_contains($key, $character)) {
                $refusals[] = ['character', $character];
            }
        }

        // The length a string column gets where a migration names none, which is how spatie's own migration makes the name.
        if (mb_strlen($key) > SchemaBuilder::$defaultStringLength) {
            $refusals[] = ['length', SchemaBuilder::$defaultStringLength];
        }

        return $refusals;
    }
}
