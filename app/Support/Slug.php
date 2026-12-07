<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * The readable part of storefront URLs: /product/12-voltage-stabilizer-10kva.
 *
 * The id in front of it is what the storefront looks records up by, so a slug never has to be unique and
 * changing one never breaks an old link: the page just moves its canonical URL to the new one.
 */
class Slug
{
    public const MAX_LENGTH = 80;

    /**
     * A slug from the first of the given texts that produces one: the English name first, then the Arabic.
     * Only the part before the first "|" is used, because names are written as "Product | selling point | ...".
     */
    public static function from(?string ...$sources): ?string
    {
        foreach ($sources as $source) {
            $slug = static::make(Str::before((string) $source, '|'));

            if ($slug !== null) {
                return $slug;
            }
        }

        return null;
    }

    /**
     * Lower-case latin letters, digits and single hyphens, cut on a word boundary at MAX_LENGTH.
     * Arabic is transliterated. Returns null when nothing usable is left.
     */
    public static function make(?string $text): ?string
    {
        $slug = Str::slug(Str::ascii((string) $text, 'ar'));

        if (strlen($slug) > static::MAX_LENGTH) {
            $cut = substr($slug, 0, static::MAX_LENGTH + 1);
            $slug = str_contains($cut, '-') ? Str::beforeLast($cut, '-') : substr($slug, 0, static::MAX_LENGTH);
        }

        $slug = trim($slug, '-');

        return $slug === '' ? null : $slug;
    }
}
