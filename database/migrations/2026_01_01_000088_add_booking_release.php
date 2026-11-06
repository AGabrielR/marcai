<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedTinyInteger('booking_window')->default(1)->after('max_advance_days');
            $table->unsignedTinyInteger('release_day')->default(20)->after('booking_window');
            $table->time('release_time')->default('09:00:00')->after('release_day');
            $table->boolean('release_confirmation')->default(false)->after('release_time');
            $table->date('released_month')->nullable()->after('release_confirmation');
            $table->date('release_notified_month')->nullable()->after('released_month');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['booking_window', 'release_day', 'release_time', 'release_confirmation', 'released_month', 'release_notified_month']);
        });
    }
};
