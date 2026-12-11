<?php

namespace App\Mcp;

use App\Services\Consulta\BebidasConsulta;
use App\Services\Consulta\FacturasConsulta;
use App\Services\Consulta\OperacionConsulta;
use App\Services\Consulta\ResumenDiaConsulta;
use App\Services\Consulta\SitioConsulta;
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
        private readonly OperacionConsulta $operacion = new OperacionConsulta(),
        private readonly SitioConsulta $sitio = new SitioConsulta(),
        private readonly FacturasConsulta $facturas = new FacturasConsulta(),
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

            'pedidos_activos' => [
                'description' => 'Pedidos abiertos ahora (no entregados ni cancelados) por estado, sin datos personales del cliente.',
                'schema' => ['type' => 'object', 'properties' => ['limite' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 60]]],
                'handler' => fn (array $a) => $this->operacion->pedidosActivos((int) ($a['limite'] ?? 30)),
            ],
            'estaciones_estado' => [
                'description' => 'Carga de cocina, barra y barra2: pedidos, items pendientes y minutos del más antiguo.',
                'schema' => ['type' => 'object', 'properties' => []],
                'handler' => fn (array $a) => $this->operacion->estaciones(),
            ],
            'productos_agotados' => [
                'description' => 'Productos marcados como agotados (86) ahora.',
                'schema' => ['type' => 'object', 'properties' => []],
                'handler' => fn (array $a) => $this->operacion->agotados(),
            ],
            'reservaciones' => [
                'description' => 'Reservaciones de una fecha (hoy por omisión): hora, personas, mesa y estado. Solo nombre de pila.',
                'schema' => ['type' => 'object', 'properties' => ['fecha' => self::FECHA]],
                'handler' => fn (array $a) => $this->operacion->reservaciones($a['fecha'] ?? null),
            ],
            'estado_local' => [
                'description' => 'Si el restaurante está abierto, si recibe pedidos en línea y las banderas operativas.',
                'schema' => ['type' => 'object', 'properties' => []],
                'handler' => fn (array $a) => $this->operacion->estadoLocal(),
            ],
            'menu_consulta' => [
                'description' => 'Menú público disponible con precios, opcionalmente de una categoría.',
                'schema' => ['type' => 'object', 'properties' => ['categoria' => ['type' => 'string', 'maxLength' => 80]]],
                'handler' => fn (array $a) => $this->sitio->menu($a['categoria'] ?? null),
            ],
            'promociones_metricas' => [
                'description' => 'Promociones activas con vistas, clics y número de leads (sin datos de los leads).',
                'schema' => ['type' => 'object', 'properties' => []],
                'handler' => fn (array $a) => $this->sitio->promociones(),
            ],
            'configuracion_publica' => [
                'description' => 'Horarios, zonas de entrega con mínimos y costos, y tiempos estimados. Sin datos bancarios.',
                'schema' => ['type' => 'object', 'properties' => []],
                'handler' => fn (array $a) => $this->sitio->configuracionPublica(),
            ],
            'cliente_buscar' => [
                'description' => 'Busca clientes por nombre o correo (mínimo 3 caracteres): nivel, puntos, pedidos y gasto. Correo enmascarado.',
                'schema' => ['type' => 'object', 'properties' => ['texto' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 80]], 'required' => ['texto']],
                'handler' => fn (array $a) => $this->sitio->clienteBuscar((string) ($a['texto'] ?? '')),
            ],
            'clientes_top' => [
                'description' => 'Clientes que más han gastado.',
                'schema' => ['type' => 'object', 'properties' => ['limite' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 30]]],
                'handler' => fn (array $a) => $this->sitio->clientesTop((int) ($a['limite'] ?? 10)),
            ],
            'clientes_inactivos' => [
                'description' => 'Clientes con pedidos que llevan N días sin volver (60 por omisión), ordenados por gasto.',
                'schema' => ['type' => 'object', 'properties' => ['dias' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365], 'limite' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 30]]],
                'handler' => fn (array $a) => $this->sitio->clientesInactivos((int) ($a['dias'] ?? 60), (int) ($a['limite'] ?? 15)),
            ],
            'newsletter_resumen' => [
                'description' => 'Conteo de suscriptores activos, bajas y nuevos en 30 días. Sin lista de correos.',
                'schema' => ['type' => 'object', 'properties' => []],
                'handler' => fn (array $a) => $this->sitio->newsletterResumen(),
            ],
            'facturas_por_estado' => [
                'description' => 'Conteo de facturas por estado. Sin datos fiscales.',
                'schema' => ['type' => 'object', 'properties' => []],
                'handler' => fn (array $a) => $this->facturas->porEstado(),
            ],
            'facturas_atoradas' => [
                'description' => 'Facturas sin avanzar N días (3 por omisión) o con error de envío a contadores. Solo estado y fechas.',
                'schema' => ['type' => 'object', 'properties' => ['dias' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365]]],
                'handler' => fn (array $a) => $this->facturas->atoradas((int) ($a['dias'] ?? 3)),
            ],
        ];
    }
}
