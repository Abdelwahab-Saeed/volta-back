<?php

namespace App\Support;

/**
 * Plain text from the storefront's light format (## headings, - lists, **bold**, [text](/link)), for places
 * that show no formatting such as the Meta catalog feed. Mirrors toPlainText() in volta-app's src/lib/seo.js.
 */
class PlainText
{
    private const EMOJI = '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}\x{200D}]/u';

    public static function fromRichText(?string $text): string
    {
        $text = strip_tags((string) $text);
        $text = preg_replace('/^\s{0,3}#{1,6}\s+/mu', '', $text);         // headings
        $text = preg_replace('/^\s*[-*]\s+/mu', '', $text);               // list markers
        $text = preg_replace('/\[([^\]]*)\]\([^)]*\)/u', '$1', $text);     // [text](url) -> text
        $text = str_replace(['**', '__', '`'], '', $text);
        $text = preg_replace(self::EMOJI, '', $text);
        $text = preg_replace('/\s*[|•]\s*/u', ' - ', $text);
        $text = preg_replace('/\s+/u', ' ', $text);

        return trim($text, " \t\n\r\0\x0B-");
    }

    /** The first part of "Product | selling point | warranty", like shortName() in the storefront. */
    public static function shortName(?string $name, int $max = 150): string
    {
        return self::truncate(self::fromRichText(explode('|', (string) $name)[0]), $max);
    }

    /** Cuts on a word boundary and adds an ellipsis; texts that fit are returned as they are. */
    public static function truncate(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max - 1);
        $space = mb_strrpos($cut, ' ');
        if ($space !== false && $space > $max * 0.6) {
            $cut = mb_substr($cut, 0, $space);
        }

        return rtrim($cut, ' ,،.:;-').'…';
    }
}
