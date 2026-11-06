<?php

namespace App\Console\Commands;

use App\Services\AnnouncementService;
use App\Services\CustomerDeviceService;
use App\Services\CustomerService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

class PurgeDeletedRecords extends Command
{
    protected $signature = 'marcai:purgar {--dias=90 : Dias de carencia antes da eliminacao definitiva} {--simular : Só mostra o que seria apagado}';

    protected $description = 'Elimina definitivamente os registros excluídos há mais tempo que a carência';

    protected array $models = [
        \App\Models\Customer::class,
        \App\Models\AnnouncementRecipient::class,
        \App\Models\AnnouncementAttachment::class,
        \App\Models\Announcement::class,
        \App\Models\Appointment::class,
        \App\Models\AppointmentItem::class,
        \App\Models\AppointmentSeries::class,
        \App\Models\Review::class,
        \App\Models\ScheduleBlock::class,
        \App\Models\Service::class,
        \App\Models\Professional::class,
        \App\Models\Location::class,
        \App\Models\BusinessHour::class,
        \App\Models\User::class,
        \App\Models\Tenant::class,
    ];

    public function handle(): int
    {
        $days = max(1, (int) $this->option('dias'));
        $cutoff = now()->subDays($days);
        $simulating = (bool) $this->option('simular');

        $this->line(($simulating ? 'Simulando' : 'Eliminando')." o que foi excluído antes de {$cutoff->format('d/m/Y H:i')}");

        $total = 0;

        if (! $simulating) {
            $devices = app(CustomerDeviceService::class)->purgeExpired();

            if ($devices > 0) {
                $this->line("  Aparelhos lembrados vencidos ou de clientes removidos: {$devices}");
            }
        }

        $customers = $this->trashedBefore(\App\Models\Customer::class, $cutoff)->pluck('id')->all();

        if ($customers !== [] && ! $simulating) {
            $anonymized = app(CustomerService::class)->anonymizeHistory($customers);
            $this->line("  Agendamentos anonimizados de clientes removidos: {$anonymized}");
        }

        foreach ($this->models as $model) {
            $query = $this->trashedBefore($model, $cutoff);
            $count = $query->count();

            if ($count === 0) {
                continue;
            }

            $total += $count;
            $this->line('  '.class_basename($model).': '.$count);

            if (! $simulating) {
                $query->forceDelete();
            }
        }

        if (! $simulating) {
            $folders = app(AnnouncementService::class)->purgeOrphanFiles();

            if ($folders > 0) {
                $this->line("  Pastas de anexos de comunicados apagados: {$folders}");
            }

            $chats = app(\App\Services\Assistant\AssistantService::class)->purgeOld();

            if ($chats > 0) {
                $this->line("  Mensagens do assistente com mais de ".\App\Services\Assistant\AssistantService::RETENTION_DAYS." dias: {$chats}");
            }

            $photos = app(\App\Services\ProfilePhotoService::class)->purgeOrphanFiles();

            if ($photos > 0) {
                $this->line("  Fotos de perfil sem dono: {$photos}");
            }
        }

        $this->newLine();
        $this->info($total === 0
            ? 'Nada a eliminar.'
            : ($simulating ? "{$total} registros seriam eliminados." : "{$total} registros eliminados definitivamente."));

        return self::SUCCESS;
    }

    protected function trashedBefore(string $model, \Carbon\CarbonInterface $cutoff)
    {
        /** @var Model $instance */
        $instance = new $model;

        return $instance->newQuery()
            ->withoutGlobalScopes()
            ->onlyTrashed()
            ->where('deleted_at', '<', $cutoff);
    }
}
