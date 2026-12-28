<?php

namespace App\Enums;

use App\Services\Paymob\PaymobClient;

enum PaymentMethod: string
{
    case CASH = 'cash';
    case ONLINE = 'online'; // Paymob: cards and wallets, chosen on its page

    /** What checkout accepts right now: online only when Paymob is set up and switched on. */
    public static function available(): array
    {
        return app(PaymobClient::class)->enabled() ? self::values() : [self::CASH->value];
    }

    /**
     * Get all enum values as an array
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
