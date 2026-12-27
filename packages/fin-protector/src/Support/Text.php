<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Support;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;
use Stringable;

/**
 * Text on its way to the reader.
 */
final class Text
{
    /**
     * Through Laravel's translator, in the current locale. A text that
     * happens to name a whole language file comes back as an array, and then
     * the text as written is kept.
     */
    public static function translate(string $text): string
    {
        if ($text === '') {
            return $text;
        }

        $translated = __($text);

        return is_string($translated) ? $translated : $text;
    }

    /**
     * What Filament hands back for a label, as plain text, or null when
     * there is none.
     */
    public static function plain(mixed $text): ?string
    {
        if ($text instanceof Htmlable) {
            $text = html_entity_decode(strip_tags($text->toHtml()), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        if ($text instanceof Stringable) {
            $text = (string) $text;
        }

        return is_string($text) && trim($text) !== '' ? $text : null;
    }

    /**
     * A text of someone else's on one line: every run of blanks, tabs and
     * line ends as one blank, and none at either end.
     */
    public static function oneLine(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $text));
    }

    /**
     * Whether a name is made only of digits, or is one PHP turns into an
     * integer as an array's key ("-5"). Such a name is never a key and
     * never an ability: it comes back out of an array as a number, and
     * spatie reads a number as an id.
     */
    public static function isNumber(mixed $name): bool
    {
        return is_int($name) || (is_string($name) && (ctype_digit($name) || (string) (int) $name === $name));
    }

    /**
     * "order-item", "OrderItem" and "acme.purge" as words, in sentence case:
     * "markAsPaid" reads "Mark as paid".
     */
    public static function headline(string $name): string
    {
        return Str::ucfirst(mb_strtolower(str($name)->replace(['.', ':', '/'], ' ')->headline()->toString()));
    }
}
