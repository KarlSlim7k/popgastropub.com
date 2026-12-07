<?php

namespace App\Services;

use App\Models\Pedido;

/** Texto de respaldo para recapturar un pedido en Softrestaurant, en su orden de captura. */
class HojaSoftrestaurant
{
    private const METODOS = [
        'efectivo' => 'Efectivo',
        'transferencia' => 'Transferencia SPEI',
        'terminal' => 'Tarjeta (terminal)',
    ];

    public static function texto(Pedido $pedido): string
    {
        $pedido->loadMissing(['itemsRelation', 'mesa']);

        $direccion = match ($pedido->tipo_entrega) {
            'domicilio' => implode(', ', array_filter([$pedido->direccion_calle, $pedido->direccion_colonia, $pedido->zona_nombre])),
            'mesa' => $pedido->mesa ? "Mesa {$pedido->mesa->numero}" : 'Mesa',
            default => 'Para recoger',
        };

        $lineas = [
            "Folio POP: {$pedido->folio}",
            'Cliente: ' . ($pedido->cliente_nombre ?: '-'),
            'Teléfono: ' . ($pedido->cliente_telefono ?: '-'),
            "Dirección: {$direccion}",
        ];
        if ($pedido->tipo_entrega === 'domicilio' && $pedido->direccion_referencias) {
            $lineas[] = "Referencias: {$pedido->direccion_referencias}";
        }

        $lineas[] = '';
        foreach ($pedido->itemsRelation->sortBy('id') as $item) {
            $lineas[] = "{$item->cantidad} x {$item->nombre_snapshot}";
            foreach (ComandaService::opciones($item) as $opcion) {
                $lineas[] = "    + {$opcion}";
            }
            if ($item->notas_item) {
                $lineas[] = "    Nota: {$item->notas_item}";
            }
        }
        $lineas[] = '';

        if ($pedido->notas) {
            $lineas[] = "Notas del pedido: {$pedido->notas}";
        }
        if ((float) $pedido->costo_envio > 0) {
            $lineas[] = 'Envío: $' . number_format((float) $pedido->costo_envio, 2);
        }
        if ((float) $pedido->descuento > 0) {
            $lineas[] = 'Descuento: $' . number_format((float) $pedido->descuento, 2);
        }
        $lineas[] = 'Total: $' . number_format((float) $pedido->total, 2);
        $lineas[] = 'Forma de pago: ' . (self::METODOS[$pedido->metodo_pago] ?? $pedido->metodo_pago);
        if ($pedido->metodo_pago === 'efectivo' && $pedido->pago_con !== null) {
            $lineas[] = 'Paga con: $' . number_format((float) $pedido->pago_con, 2);
        }

        return implode("\n", $lineas);
    }
}
