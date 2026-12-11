<?php

namespace App\Console\Commands;

use App\Mail\ResumenDiarioMail;
use App\Services\Consulta\ResumenDiaConsulta;
use App\Services\Consulta\VentasConsulta;
use App\Services\PedidoConfigService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class ResumenDiario extends Command
{
    protected $signature = 'resumen:diario {--fecha= : AAAA-MM-DD (por omisión, hoy)} {--forzar : Enviar aunque el local esté cerrado ese día}';

    protected $description = 'Envía por correo el cierre del día al administrador';

    public function handle(ResumenDiaConsulta $consulta): int
    {
        $destino = (string) config('resumen.email');
        if ($destino === '') {
            $this->warn('RESUMEN_DIARIO_EMAIL no está configurado; no se envía nada.');

            return self::SUCCESS;
        }

        $fecha = $this->option('fecha')
            ? Carbon::parse($this->option('fecha'), VentasConsulta::TZ)
            : Carbon::now(VentasConsulta::TZ);

        if (! $this->option('forzar') && $this->localCerrado($fecha)) {
            $this->info('El local está cerrado ese día; no se envía el resumen.');

            return self::SUCCESS;
        }

        Mail::to($destino)->send(new ResumenDiarioMail($consulta->dia($fecha)));
        $this->info("Resumen del {$fecha->toDateString()} enviado a {$destino}.");

        return self::SUCCESS;
    }

    private function localCerrado(Carbon $fecha): bool
    {
        foreach (PedidoConfigService::getGroup()['horarios'] ?? [] as $h) {
            if ((int) ($h['day_of_week'] ?? -1) === $fecha->dayOfWeek) {
                return ! filter_var($h['abierto'] ?? false, FILTER_VALIDATE_BOOLEAN);
            }
        }

        return false;
    }
}
