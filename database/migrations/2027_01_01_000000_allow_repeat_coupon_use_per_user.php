<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A customer may use the same coupon on any number of orders, but only once per order.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The new index comes first: MySQL needs one that starts with coupon_id for its foreign key.
        Schema::table('coupon_user', function (Blueprint $table) {
            $table->unique(['coupon_id', 'order_id']);
        });
        Schema::table('coupon_user', function (Blueprint $table) {
            $table->dropUnique(['coupon_id', 'user_id']);
        });
    }

    public function down(): void
    {
        // The old rule holds one row per customer: keep the first use. The orders keep their own coupon_code.
        $firstUses = DB::table('coupon_user')->selectRaw('MIN(id) as id')->groupBy('coupon_id', 'user_id')->pluck('id');
        DB::table('coupon_user')->whereNotIn('id', $firstUses)->delete();

        Schema::table('coupon_user', function (Blueprint $table) {
            $table->unique(['coupon_id', 'user_id']);
        });
        Schema::table('coupon_user', function (Blueprint $table) {
            $table->dropUnique(['coupon_id', 'order_id']);
        });
    }
};
