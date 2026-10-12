<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedule_blocks', function (Blueprint $table) {
            $table->boolean('pauses_access')->default(false)->after('professional_id');
        });
    }

    public function down(): void
    {
        Schema::table('schedule_blocks', function (Blueprint $table) {
            $table->dropColumn('pauses_access');
        });
    }
};
