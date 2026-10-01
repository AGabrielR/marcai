<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->timestamp('link_shared_at')->nullable();
            $table->timestamp('onboarding_dismissed_at')->nullable();
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->unsignedTinyInteger('channel')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn('channel');
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['link_shared_at', 'onboarding_dismissed_at']);
        });
    }
};
