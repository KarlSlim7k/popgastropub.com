<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ítem para cocina/barra. Sin precios ni datos personales del cliente:
 * solo "Mesa N" o el folio, cantidad, nombre, opciones, notas y tiempo.
 *
 * @property \App\Models\PedidoItem $resource
 */
class KdsItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $opciones = array_values(array_filter(array_map(function ($o) {
            $nombre = $o['nombre_opcion'] ?? $o['name'] ?? '';
            $grupo = $o['nombre_grupo'] ?? $o['group_name'] ?? '';

            return $nombre === '' ? null : ($grupo !== '' ? "{$grupo}: {$nombre}" : $nombre);
        }, is_array($this->opciones_seleccionadas) ? $this->opciones_seleccionadas : [])));

        return [
            'id' => $this->id,
            'cantidad' => (int) $this->cantidad,
            'nombre' => $this->nombre_snapshot,
            'opciones' => $opciones,
            'notas' => $this->notas_item,
            'estado' => $this->estado,
            'estacion' => $this->estacion,
            'listo_at' => $this->listo_at?->toIso8601String(),
        ];
    }
}
