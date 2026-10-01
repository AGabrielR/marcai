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
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->unsignedTinyInteger('cycle')->default(1);
        });

        $updated = DB::table('plans')
            ->whereNull('deleted_at')
            ->where('name', 'Essencial')
            ->where('price', 89)
            ->update(['price' => 59, 'updated_at' => now()]);

        if ($updated > 0) {
            Log::channel('deploy')->info('Plano Essencial passou de R$ 89 para R$ 59. Assinaturas existentes mantêm o preço combinado.', ['planos' => $updated]);
        }
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn('cycle');
        });
    }
};
