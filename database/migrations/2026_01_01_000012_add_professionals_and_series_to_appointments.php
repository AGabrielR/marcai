<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->boolean('professionals_enabled')->default(false)->after('locations_enabled');
            $table->boolean('reviews_enabled')->default(true)->after('professionals_enabled');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('professional_id')->nullable()->after('location_id')->constrained()->nullOnDelete();
            $table->foreignId('series_id')->nullable()->after('professional_id')->constrained('appointment_series')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropForeign(['professional_id']);
            $table->dropForeign(['series_id']);
            $table->dropColumn(['professional_id', 'series_id']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['professionals_enabled', 'reviews_enabled']);
        });
    }
};
