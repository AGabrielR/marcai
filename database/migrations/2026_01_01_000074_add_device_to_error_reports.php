<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('error_reports', function (Blueprint $table) {
            $table->string('device', 120)->nullable()->after('user_role');
            $table->string('user_agent', 500)->nullable()->after('device');
            $table->string('viewport', 20)->nullable()->after('user_agent');
            $table->boolean('translated')->nullable()->after('viewport');
        });
    }

    public function down(): void
    {
        Schema::table('error_reports', function (Blueprint $table) {
            $table->dropColumn(['device', 'user_agent', 'viewport', 'translated']);
        });
    }
};
