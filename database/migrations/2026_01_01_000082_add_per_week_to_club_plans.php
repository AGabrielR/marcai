<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('club_plans', function (Blueprint $table) {
            $table->boolean('per_week')->default(false)->after('uses_per_cycle');
        });
    }

    public function down(): void
    {
        Schema::table('club_plans', function (Blueprint $table) {
            $table->dropColumn('per_week');
        });
    }
};
