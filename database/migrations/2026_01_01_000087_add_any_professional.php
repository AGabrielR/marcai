<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->boolean('any_professional_enabled')->default(true)->after('professionals_enabled');
            $table->unsignedTinyInteger('any_professional_rule')->default(1)->after('any_professional_enabled');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->boolean('auto_assigned')->default(false)->after('professional_id');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn('auto_assigned');
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['any_professional_enabled', 'any_professional_rule']);
        });
    }
};
