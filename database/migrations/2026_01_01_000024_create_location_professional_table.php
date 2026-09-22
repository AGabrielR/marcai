<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('location_professional', function (Blueprint $table) {
            $table->id();
            $table->foreignId('professional_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->unique(['professional_id', 'location_id']);
        });

        DB::table('professionals')
            ->whereNotNull('location_id')
            ->orderBy('id')
            ->chunkById(200, function ($professionals) {
                foreach ($professionals as $professional) {
                    DB::table('location_professional')->insert([
                        'professional_id' => $professional->id,
                        'location_id' => $professional->location_id,
                    ]);
                }
            });

        Schema::table('professionals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('location_id');
        });
    }

    public function down(): void
    {
        Schema::table('professionals', function (Blueprint $table) {
            $table->foreignId('location_id')->nullable()->after('tenant_id')->constrained()->nullOnDelete();
        });

        Schema::dropIfExists('location_professional');
    }
};
