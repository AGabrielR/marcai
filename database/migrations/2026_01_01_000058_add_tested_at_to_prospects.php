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
        Schema::table('prospects', function (Blueprint $table) {
            $table->timestamp('tested_at')->nullable();
        });

        $marked = 0;

        foreach (DB::table('prospects')->whereNull('deleted_at')->whereNotNull('demo_tenant_id')->get(['id', 'demo_tenant_id', 'status']) as $prospect) {
            $last = DB::table('appointments')->where('tenant_id', $prospect->demo_tenant_id)->whereNull('deleted_at')->max('created_at');

            if (! $last) {
                continue;
            }

            $data = ['tested_at' => $last];

            if (in_array((int) $prospect->status, [1, 2], true)) {
                $data['status'] = 7;
                $data['next_follow_up_on'] = now()->toDateString();
                $marked++;
            }

            DB::table('prospects')->where('id', $prospect->id)->update($data);
        }

        if ($marked > 0) {
            Log::channel('deploy')->info('Prospecção: contatos que já tinham testado a página passaram para Testou a página.', ['contatos' => $marked]);
        }
    }

    public function down(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            $table->dropColumn('tested_at');
        });
    }
};
