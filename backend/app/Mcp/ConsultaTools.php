<?php

namespace App\Mcp;

use App\Services\Consulta\BebidasConsulta;
use App\Services\Consulta\ResumenDiaConsulta;
use App\Services\Consulta\VentasConsulta;
use Carbon\Carbon;

/**
 * Catálogo de herramientas del MCP. TODAS son de solo lectura: cada una delega en un
 * servicio de app/Services/Consulta y ninguna escribe en la base de datos.
 */
class ConsultaTools
{
    private const FECHA = ['type' => 'string', 'description' => 'Fecha AAAA-MM-DD (zona de México).'];

    public function __construct(
        private readonly VentasConsulta $ventas = new VentasConsulta(),
        private readonly BebidasConsulta $bebidas = new BebidasConsulta(),
        private readonly ResumenDiaConsulta $resumenDia = new ResumenDiaConsulta(),
    ) {
    }

    /** @return array<string, array{description: string, schema: array, handler: callable}> */
    public function definiciones(): array
    {
        $rango = [
            'type' => 'object',
            'properties' => ['desde' => self::FECHA, 'hasta' => self::FECHA],
            'description' => 'Sin fechas = hoy. Rango máximo 31 días.',
        ];

        return [
            'resumen_hoy' => [
                'description' => '¿Cómo vamos hoy? Ventas cobradas, pedidos, por cobrar, bebidas que puntúan y tickets subidos del día.',
                'schema' => ['type' => 'object', 'properties' => ['fecha' => self::FECHA]],
                'handler' => fn (array $a) => $this->resumenDia->dia(
                    isset($a['fecha']) ? Carbon::parse($a['fecha'], VentasConsulta::TZ) : null
                ),
            ],
            'ventas_resumen' => [
                'description' => 'Ventas cobradas (ingresos, no utilidad) por canal, método de pago y top productos en un rango de fechas.',
                'schema' => $rango,
                'handler' => fn (array $a) => $this->ventas->resumen(...VentasConsulta::rango($a['desde'] ?? null, $a['hasta'] ?? null)),
            ],
            'ventas_comparativo' => [
                'description' => 'Ventas de un rango contra el periodo inmediato anterior de la misma duración, con diferencia y variación %.',
                'schema' => $rango,
                'handler' => fn (array $a) => $this->ventas->comparativo(...VentasConsulta::rango($a['desde'] ?? null, $a['hasta'] ?? null)),
            ],
            'bebidas_puntuables' => [
                'description' => 'Bebidas aprobadas que puntúan para POP Bar Stars por tipo y mesero, con puntos y lo pendiente de aprobar.',
                'schema' => $rango,
                'handler' => fn (array $a) => $this->bebidas->puntuables(...VentasConsulta::rango($a['desde'] ?? null, $a['hasta'] ?? null)),
            ],
            'ranking_bar_stars' => [
                'description' => 'Ranking vigente de meseros por puntos y el periodo activo.',
                'schema' => ['type' => 'object', 'properties' => ['limite' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50]]],
                'handler' => fn (array $a) => $this->bebidas->ranking((int) ($a['limite'] ?? 20)),
            ],
            'tickets_por_mesero' => [
                'description' => 'Qué meseros ya subieron ventas/tickets al ranking en el rango y cuáles no.',
                'schema' => $rango,
                'handler' => fn (array $a) => $this->bebidas->ticketsPorMesero(...VentasConsulta::rango($a['desde'] ?? null, $a['hasta'] ?? null)),
            ],
            'ventas_staff_pendientes' => [
                'description' => 'Ventas de meseros que esperan aprobación del administrador (no las aprueba).',
                'schema' => ['type' => 'object', 'properties' => ['limite' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]]],
                'handler' => fn (array $a) => $this->bebidas->pendientes((int) ($a['limite'] ?? 50)),
            ],
        ];
    }
}
