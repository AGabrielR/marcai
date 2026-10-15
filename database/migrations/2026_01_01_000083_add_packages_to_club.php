<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('club_plans', function (Blueprint $table) {
            $table->boolean('per_package')->default(false)->after('per_week');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('club_charge_id')->nullable()->after('club_membership_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('club_charge_id');
        });

        Schema::table('club_plans', function (Blueprint $table) {
            $table->dropColumn('per_package');
        });
    }
};
