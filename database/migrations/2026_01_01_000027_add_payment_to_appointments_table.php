<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable()->after('status');
            $table->unsignedTinyInteger('payment_method')->nullable()->after('paid_at');
            $table->timestamp('charged_at')->nullable()->after('payment_method');

            $table->index(['tenant_id', 'paid_at']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->boolean('payment_alerts_enabled')->default(true)->after('reviews_enabled');
            $table->unsignedSmallInteger('payment_alert_hours')->default(24)->after('payment_alerts_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'paid_at']);
            $table->dropColumn(['paid_at', 'payment_method', 'charged_at']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['payment_alerts_enabled', 'payment_alert_hours']);
        });
    }
};
