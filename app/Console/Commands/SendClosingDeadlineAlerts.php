<?php

namespace App\Console\Commands;

use App\Services\ClosingAlertService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SendClosingDeadlineAlerts extends Command
{
    protected $signature = 'cierre:enviar-alertas
        {--fecha= : Fecha a evaluar (AAAA-MM-DD). Por defecto, hoy.}
        {--dry-run : Muestra cuántas alertas se enviarían sin enviar correos.}';

    protected $description = 'Envía las alertas por correo del cronograma de cierre contable (faltan 5 días, falta 1 día y vence hoy).';

    public function handle(ClosingAlertService $service): int
    {
        $date = $this->option('fecha') ? Carbon::parse($this->option('fecha')) : today();
        $stats = $service->run($date, (bool) $this->option('dry-run'));

        $prefix = $this->option('dry-run') ? '[Simulación] ' : '';
        $this->info("{$prefix}Alertas evaluadas: {$stats['processed']}");
        $this->info("{$prefix}Enviadas: {$stats['sent']} | Errores: {$stats['errors']} | Sin destinatarios: {$stats['without_recipients']} | Omitidas: {$stats['skipped']}");

        return self::SUCCESS;
    }
}
