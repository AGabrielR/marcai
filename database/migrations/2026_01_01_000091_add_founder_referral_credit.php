<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->boolean('founder')->default(false)->after('cycle');
        });

        Schema::table('subscription_charges', function (Blueprint $table) {
            $table->foreignId('referral_tenant_id')->nullable()->after('amount')->constrained('tenants')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('subscription_charges', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referral_tenant_id');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn('founder');
        });
    }
};
