<?php

namespace App\Support;

/**
 * Phone numbers typed in the admin settings (hotline, WhatsApp).
 *
 * They are stored the way people read them in Egypt ("01287484676") and turned into
 * international links by the storefront. Admins paste numbers from anywhere, so a number is
 * cleaned before it is validated: Arabic-Indic digits become 0-9 and spaces, dashes, dots and
 * brackets are dropped ("٠١٢ 8748-4676" -> "01287484676").
 */
class ContactNumber
{
    /** An Egyptian mobile (WhatsApp needs one): 010/011/012/015 + 8 digits, or the same with +20. */
    public const MOBILE = '/^(01[0125]\d{8}|\+201[0125]\d{8})$/';

    /** Any number a customer can call: a local number, a short hotline (19xxx) or an international one. */
    public const PHONE = '/^(0\d{8,10}|1\d{4}|\+\d{8,15})$/';

    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $digits = strtr($value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);

        $clean = preg_replace('/[\s\-().]+/u', '', $digits);

        // "00201..." is the same as "+201...".
        if (str_starts_with($clean, '00')) {
            $clean = '+'.substr($clean, 2);
        }

        return $clean === '' ? null : $clean;
    }
}
