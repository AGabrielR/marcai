<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_charges', function (Blueprint $table) {
            $table->string('pay_token', 40)->nullable()->unique()->after('paid_by_id');
            $table->string('gateway_order_id', 64)->nullable()->after('pay_token');
            $table->text('pix_code')->nullable()->after('gateway_order_id');
            $table->decimal('pix_amount', 10, 2)->nullable()->after('pix_code');
            $table->timestamp('pix_expires_at')->nullable()->after('pix_amount');
            $table->decimal('paid_amount', 10, 2)->nullable()->after('pix_expires_at');
            $table->string('paid_via', 20)->nullable()->after('paid_amount');
            $table->string('gateway_payment_id', 64)->nullable()->after('paid_via');
        });
    }

    public function down(): void
    {
        Schema::table('subscription_charges', function (Blueprint $table) {
            $table->dropUnique(['pay_token']);
            $table->dropColumn(['pay_token', 'gateway_order_id', 'pix_code', 'pix_amount', 'pix_expires_at', 'paid_amount', 'paid_via', 'gateway_payment_id']);
        });
    }
};
