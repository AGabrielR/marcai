<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('club_plans', function (Blueprint $table) {
            $table->json('weekdays')->nullable()->after('uses_per_cycle');
            $table->time('starts_at')->nullable()->after('weekdays');
            $table->time('ends_at')->nullable()->after('starts_at');
        });
    }

    public function down(): void
    {
        Schema::table('club_plans', function (Blueprint $table) {
            $table->dropColumn(['weekdays', 'starts_at', 'ends_at']);
        });
    }
};
