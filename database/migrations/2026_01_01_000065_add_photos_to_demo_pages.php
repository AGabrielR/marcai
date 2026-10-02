<?php

use App\Support\DemoTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    public function up(): void
    {
        $pages = DB::table('prospects')
            ->join('tenants', 'tenants.id', '=', 'prospects.demo_tenant_id')
            ->whereNotNull('tenants.demo_expires_on')
            ->whereNull('prospects.deleted_at')
            ->get(['tenants.id as tenant_id', 'prospects.niche']);

        $updated = 0;

        foreach ($pages as $page) {
            foreach (DemoTemplates::get((string) $page->niche)['items'] as $item) {
                $path = DemoTemplates::photoPath($item[4] ?? null);

                if (! $path) {
                    continue;
                }

                $updated += DB::table('services')
                    ->where('tenant_id', $page->tenant_id)
                    ->where('name', $item[0])
                    ->whereNull('image_path')
                    ->update(['image_path' => $path]);
            }
        }

        if ($pages->isNotEmpty()) {
            Log::channel('deploy')->info('Páginas de demonstração ganharam fotos de exemplo.', ['paginas' => $pages->count(), 'servicos' => $updated]);
        }
    }

    public function down(): void
    {
    }
};
