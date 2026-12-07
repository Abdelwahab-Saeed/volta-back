<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the store's contact details to the settings so the dashboard can change them. Until now the
 * storefront had them written in its code.
 *
 * The hotline and email keep the values the site showed; WhatsApp moves to the new number. A key that
 * already has a row is left alone, so running this again never overwrites what an admin saved.
 */
return new class extends Migration
{
    private const DEFAULTS = [
        'phone' => '01222245464',
        'whatsapp' => '01287484676',
        'email' => 'info@volta-eg.com',
    ];

    public function up(): void
    {
        foreach (self::DEFAULTS as $key => $value) {
            if (DB::table('settings')->where('key', $key)->doesntExist()) {
                DB::table('settings')->insert([
                    'key' => $key,
                    'value' => $value,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', array_keys(self::DEFAULTS))->delete();
    }
};
