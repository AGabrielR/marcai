<?php

namespace App\Console\Commands;

use App\Models\ErrorReport;
use App\Services\AccessLogService;
use App\Services\AuditService;
use App\Services\ErrorReportService;
use Illuminate\Console\Command;

class SystemHealth extends Command
{
    public const MAX_LISTED = 10;

    protected $signature = 'marcai:saude
        {--novos : Imprime só os erros novos ou reabertos desde a última checagem e marca como avisados}
        {--limpar : Apaga os grupos de erro, os registros de acesso e o histórico de alterações que passaram da retenção}';

    protected $description = 'Resumo dos erros registrados no monitoramento interno';

    public function handle(ErrorReportService $reports, AccessLogService $access, AuditService $audit): int
    {
        if ($this->option('limpar')) {
            $this->line('Grupos de erro apagados: '.$reports->prune());
            $this->line('Registros de acesso apagados: '.$access->prune());
            $this->line('Alterações apagadas: '.$audit->prune());

            return self::SUCCESS;
        }

        if ($this->option('novos')) {
            $pending = $reports->pendingNotifications();

            if ($pending->isEmpty()) {
                return self::SUCCESS;
            }

            $this->printSummary($pending, $pending->count() === 1 ? '1 erro novo no Marcaí' : $pending->count().' erros novos no Marcaí');
            $reports->markNotified($pending);

            return self::SUCCESS;
        }

        $open = ErrorReport::query()->open()->orderByDesc('last_seen_at')->get();

        if ($open->isEmpty()) {
            $this->line('Nenhum erro em aberto.');

            return self::SUCCESS;
        }

        $this->printSummary($open, $open->count().' grupo(s) de erro em aberto');

        return self::SUCCESS;
    }

    protected function printSummary($reports, string $title): void
    {
        $this->line('🔴 '.$title);
        $this->newLine();

        foreach ($reports->take(self::MAX_LISTED) as $report) {
            $this->line($this->describe($report));
        }

        if ($reports->count() > self::MAX_LISTED) {
            $this->line('… e mais '.($reports->count() - self::MAX_LISTED));
        }

        $this->newLine();
        $this->line('Detalhes: '.$this->healthUrl());
    }

    protected function describe(ErrorReport $report): string
    {
        $status = $report->reopened_at !== null ? ' (reaberto)' : '';
        $where = $report->tenant_slug ? ' em '.$report->tenant_slug : '';
        $times = $report->occurrences === 1 ? '1 vez' : $report->occurrences.' vezes';

        return '• ['.$report->source->label().'] '.class_basename($report->exception_class).$status
            .' — '.$times.$where
            .($report->file ? "\n  ".$report->file.($report->line ? ':'.$report->line : '') : '');
    }

    protected function healthUrl(): string
    {
        return config('app.tenant_scheme', 'http').'://'.config('app.central_domain').'/admin/saude';
    }
}
