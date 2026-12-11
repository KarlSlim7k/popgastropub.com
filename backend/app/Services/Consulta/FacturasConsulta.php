<?php

namespace App\Services\Consulta;

use App\Models\Factura;

/** Facturas: solo estados y fechas. Nunca RFC, razón social, correo ni ticket. */
class FacturasConsulta
{
    public function porEstado(): array
    {
        return [
            'por_estado' => Factura::selectRaw('estado, count(*) as total')->groupBy('estado')->pluck('total', 'estado'),
            'total' => Factura::count(),
            'recibidas_hoy' => Factura::whereDate('created_at', today())->count(),
        ];
    }

    /** Facturas sin avanzar más de N días o con error de envío a contadores. */
    public function atoradas(int $dias = 3): array
    {
        $dias = max(1, min($dias, 60));
        $lista = Factura::whereIn('estado', ['recibida', 'en_proceso', 'enviada_contadores'])
            ->where(fn ($q) => $q->where('updated_at', '<', now()->subDays($dias))->orWhereNotNull('contadores_email_error'))
            ->oldest('updated_at')->limit(50)->get();

        return [
            'dias_sin_avance' => $dias,
            'total' => $lista->count(),
            'facturas' => $lista->map(fn (Factura $f) => [
                'id' => $f->id,
                'estado' => $f->estado,
                'recibida' => $f->created_at?->timezone(VentasConsulta::TZ)->toDateString(),
                'dias_sin_avance' => (int) $f->updated_at->diffInDays(now()),
                'error_envio_contadores' => $f->contadores_email_error !== null,
                'envio_contadores_intentos' => (int) $f->contadores_email_intentos,
            ]),
        ];
    }
}
