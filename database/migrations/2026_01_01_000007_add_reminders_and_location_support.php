<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedSmallInteger('reminder_minutes_before')->default(20)->after('max_advance_days');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('location_id')->nullable()->after('service_id')->constrained()->nullOnDelete();
            $table->timestamp('reminded_at')->nullable()->after('status');

            $table->index(['tenant_id', 'reminded_at']);
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropForeign(['location_id']);
            $table->dropIndex(['tenant_id', 'reminded_at']);
            $table->dropColumn(['location_id', 'reminded_at']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('reminder_minutes_before');
        });
    }
};
