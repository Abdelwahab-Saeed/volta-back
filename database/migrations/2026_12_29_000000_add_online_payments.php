<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online payment (Paymob). orders.payment_status says where the money is, apart from orders.status, which says
 * where the parcel is. Orders placed before this were all cash on delivery.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('payment_status', 20)->default('cod')->after('payment_method')->index();
        });

        // One row per payment attempt (and per successful Paymob transaction). No card data beyond its type.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->uuid('reference')->unique();
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('amount'); // piasters
            $table->string('intention_id')->nullable();
            $table->text('checkout_url')->nullable();
            $table->string('transaction_id')->nullable()->unique();
            $table->string('source_type', 50)->nullable();
            $table->json('client')->nullable(); // browser data for the Meta Purchase event, cleared once sent
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['payment_status']);
            $table->dropColumn('payment_status');
        });
    }
};
