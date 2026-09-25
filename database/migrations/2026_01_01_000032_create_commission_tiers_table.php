<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_tiers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('min_clients')->unique();
            $table->decimal('percent', 5, 2);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        $now = now();

        DB::table('commission_tiers')->insert([
            ['name' => 'Inicial', 'min_clients' => 1, 'percent' => 20, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Bronze', 'min_clients' => 6, 'percent' => 25, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Prata', 'min_clients' => 16, 'percent' => 30, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Ouro', 'min_clients' => 31, 'percent' => 35, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_tiers');
    }
};
