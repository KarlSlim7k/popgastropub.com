<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PagoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'pedido_id' => $this->pedido_id,
            'metodo' => $this->metodo,
            'monto' => (float) $this->monto,
            'recibido' => $this->recibido !== null ? (float) $this->recibido : null,
            'cambio' => $this->cambio !== null ? (float) $this->cambio : null,
            'referencia' => $this->referencia,
            'registrado_por' => $this->whenLoaded('registradoPor', fn () => $this->registradoPor?->name),
            'vigente' => $this->anulado_at === null,
            'anulado_at' => $this->anulado_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
