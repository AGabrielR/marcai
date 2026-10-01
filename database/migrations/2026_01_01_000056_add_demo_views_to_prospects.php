<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            $table->unsignedInteger('demo_views')->default(0);
            $table->timestamp('demo_first_viewed_at')->nullable();
            $table->timestamp('demo_last_viewed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            $table->dropColumn(['demo_views', 'demo_first_viewed_at', 'demo_last_viewed_at']);
        });
    }
};
