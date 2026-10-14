<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('club_standing_orders', function (Blueprint $table) {
            $table->unsignedTinyInteger('fulfillment')->nullable()->change();
            $table->foreignId('service_id')->nullable()->after('location_id')->constrained()->nullOnDelete();
            $table->foreignId('professional_id')->nullable()->after('service_id')->constrained()->nullOnDelete();
            $table->date('generated_until')->nullable()->after('active');
        });
    }

    public function down(): void
    {
        Schema::table('club_standing_orders', function (Blueprint $table) {
            $table->dropColumn('generated_until');
            $table->dropConstrainedForeignId('professional_id');
            $table->dropConstrainedForeignId('service_id');
        });
    }
};
