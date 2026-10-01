<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            $table->boolean('uses_other_system')->default(false);
            $table->string('current_system', 80)->nullable();
            $table->boolean('whatsapp_invalid')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            $table->dropColumn(['uses_other_system', 'current_system', 'whatsapp_invalid']);
        });
    }
};
