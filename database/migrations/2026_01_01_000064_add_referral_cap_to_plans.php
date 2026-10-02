<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedTinyInteger('referral_max_percent')->default(50);
        });

        $caps = ['Essencial' => 20, 'Profissional' => 30, 'Negócio' => 50];

        foreach ($caps as $name => $cap) {
            DB::table('plans')->where('name', $name)->update(['referral_max_percent' => $cap]);
        }

        if (DB::table('plans')->exists()) {
            Log::channel('deploy')->info('Teto do desconto por indicação definido por plano.', $caps);
        }
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn('referral_max_percent');
        });
    }
};
