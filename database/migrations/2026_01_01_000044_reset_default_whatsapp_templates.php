<?php

use App\Support\WhatsAppMessage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    public function up(): void
    {
        $reset = DB::table('tenants')
            ->whereNotNull('whatsapp_template')
            ->get(['id', 'whatsapp_template'])
            ->filter(fn ($tenant) => WhatsAppMessage::isDefault($tenant->whatsapp_template))
            ->pluck('id');

        if ($reset->isNotEmpty()) {
            DB::table('tenants')->whereIn('id', $reset)->update(['whatsapp_template' => null]);
        }

        Log::channel('deploy')->info('Mensagens de WhatsApp iguais ao texto padrao voltaram a seguir o padrao do modo.', [
            'negocios' => $reset->count(),
        ]);
    }

    public function down(): void
    {
    }
};
