<?php

namespace App\Services;

use App\Models\Setting;

class PedidoConfigService
{
    public static function getGroup(): array
    {
        try {
            $settings = Setting::getGroup('pedidos');
        } catch (\Throwable $e) {
            $settings = [];
        }

        $defaults = [
            'recepcion_activa' => 'true',
            'captura_personal' => 'false',
            'cobro_oficina' => 'false',
            'atribucion_bebidas' => 'false',
            'comandas_auto' => 'false',
            'alerta_por_cobrar_min' => '30',
            'mensaje_pausa' => 'Por alta demanda en cocina hemos pausado temporalmente los pedidos en línea.',
            'tiempo_estimado_domicilio_min' => '40',
            'tiempo_estimado_recoger_min' => '20',
            'ancho_ticket_mm' => '58',
            'impresora_modelo' => 'POS-5890U',
            'auto_imprimir_confirmar' => 'true',
            'banco_nombre' => 'Transferencia SPEI',
            'banco_beneficiario' => 'POP Perote',
            'banco_clabe' => '000000000000000000',
            'banco_cuenta' => '',
            'banco_instrucciones' => 'Realiza tu transferencia por el total exacto y adjunta la captura o PDF del comprobante antes de enviar tu pedido.',
            'whatsapp_pedidos' => '522828253243',
            'mostrar_enlace_foodbooking' => 'true',
            'foodbooking_url' => 'https://www.foodbooking.com/ordering/restaurant/menu?company_uid=04f4d10b-2c07-4411-895d-4437eb890919&restaurant_uid=499ca112-e4ea-46f4-8990-47d5b58748ae&facebook=true',
            'zonas_envio' => json_encode([
                [
                    'id' => 'zona-perote-centro',
                    'nombre' => 'Perote Centro y Fortaleza de San Carlos',
                    'descripcion' => 'Centro de Perote, Col. Amado Nervo y zona Fortaleza',
                    'badge_tone' => 'orange',
                    'minimo_pedido' => 0,
                    'costo_envio' => 0,
                    'activa' => true
                ],
                [
                    'id' => 'zona-el-sabinal',
                    'nombre' => 'Col. El Sabinal / Sur de Perote',
                    'descripcion' => 'Col. El Sabinal y acceso a Cañón de La Murcielaguera',
                    'badge_tone' => 'gold',
                    'minimo_pedido' => 150,
                    'costo_envio' => 0,
                    'activa' => true
                ],
                [
                    'id' => 'zona-los-molinos-sierra',
                    'nombre' => 'Los Molinos / Sierra de Agua',
                    'descripcion' => 'Corredor carretera 140: Los Molinos y Sierra de Agua',
                    'badge_tone' => 'lightGold',
                    'minimo_pedido' => 250,
                    'costo_envio' => 0,
                    'activa' => true
                ]
            ]),
            'horarios' => json_encode([
                ['day_of_week' => 0, 'nombre' => 'Domingo', 'abierto' => true, 'apertura' => '14:00', 'cierre' => '21:00'],
                ['day_of_week' => 1, 'nombre' => 'Lunes', 'abierto' => true, 'apertura' => '14:00', 'cierre' => '21:30'],
                ['day_of_week' => 2, 'nombre' => 'Martes', 'abierto' => false, 'apertura' => '14:00', 'cierre' => '21:30'],
                ['day_of_week' => 3, 'nombre' => 'Miércoles', 'abierto' => true, 'apertura' => '14:00', 'cierre' => '21:30'],
                ['day_of_week' => 4, 'nombre' => 'Jueves', 'abierto' => true, 'apertura' => '14:00', 'cierre' => '21:30'],
                ['day_of_week' => 5, 'nombre' => 'Viernes', 'abierto' => true, 'apertura' => '14:00', 'cierre' => '22:00'],
                ['day_of_week' => 6, 'nombre' => 'Sábado', 'abierto' => true, 'apertura' => '14:00', 'cierre' => '22:00'],
            ])
        ];

        $merged = array_merge($defaults, $settings);

        // Parse JSON fields safely if they are stored as strings
        if (is_string($merged['zonas_envio'] ?? null)) {
            $decoded = json_decode($merged['zonas_envio'], true);
            $merged['zonas_envio'] = is_array($decoded) ? $decoded : json_decode($defaults['zonas_envio'], true);
        }

        if (is_string($merged['horarios'] ?? null)) {
            $decoded = json_decode($merged['horarios'], true);
            $merged['horarios'] = is_array($decoded) ? $decoded : json_decode($defaults['horarios'], true);
        }

        return $merged;
    }

    /** Bandera cobro_oficina: los pagos se registran en caja y "pagado" ya no depende de entregar. */
    public static function cobroOficinaActivo(): bool
    {
        return filter_var(self::getGroup()['cobro_oficina'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /** Bandera atribucion_bebidas: al cobrar, las bebidas con mesero crean ventas pendientes en el ranking. */
    public static function atribucionBebidasActiva(): bool
    {
        return filter_var(self::getGroup()['atribucion_bebidas'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /** Bandera comandas_auto: el tablero de oficina imprime solo las comandas nuevas. */
    public static function comandasAutoActivas(): bool
    {
        return filter_var(self::getGroup()['comandas_auto'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /** Minutos que un pedido puede esperar su cobro antes de avisar a oficina. */
    public static function alertaPorCobrarMin(): int
    {
        $min = (int) (self::getGroup()['alerta_por_cobrar_min'] ?? 30);

        return $min > 0 ? $min : 30;
    }

    public static function get(string $key, $default = null)
    {
        $group = self::getGroup();
        return $group[$key] ?? $default;
    }
}
