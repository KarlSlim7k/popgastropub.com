<?php

use Illuminate\Database\Migrations\Migration;
use App\Models\Setting;

return new class extends Migration
{
    public function up(): void
    {
        $defaults = [
            'recepcion_activa' => 'true',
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

        foreach ($defaults as $key => $value) {
            Setting::firstOrCreate(
                ['group' => 'pedidos', 'key' => $key],
                ['value' => $value]
            );
        }
    }

    public function down(): void
    {
        // No need to remove settings on rollback
    }
};
