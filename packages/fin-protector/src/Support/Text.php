<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Support;

use Illuminate\Contracts\Support\Htmlable;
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
     * "order-item", "OrderItem" and "acme.purge" as words.
     */
    public static function headline(string $name): string
    {
        return str($name)->replace(['.', ':', '/'], ' ')->headline()->toString();
    }
}
