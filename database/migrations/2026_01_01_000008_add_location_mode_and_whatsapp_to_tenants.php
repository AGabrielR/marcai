<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->boolean('locations_enabled')->default(false)->after('reminder_minutes_before');
            $table->text('whatsapp_template')->nullable()->after('locations_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['locations_enabled', 'whatsapp_template']);
        });
    }
};
