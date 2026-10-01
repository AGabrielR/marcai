<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('club_plans', function (Blueprint $table) {
            $table->boolean('includes_delivery')->default(false)->after('uses_per_cycle');
        });

        Schema::table('appointment_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('club_quantity')->default(0)->after('quantity');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->decimal('club_amount', 10, 2)->nullable()->after('club_membership_id');
        });

        DB::table('appointments')
            ->whereNotNull('club_membership_id')
            ->update(['club_amount' => DB::raw('price')]);
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn('club_amount');
        });

        Schema::table('appointment_items', function (Blueprint $table) {
            $table->dropColumn('club_quantity');
        });

        Schema::table('club_plans', function (Blueprint $table) {
            $table->dropColumn('includes_delivery');
        });
    }
};
