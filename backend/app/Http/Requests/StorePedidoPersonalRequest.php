<?php

namespace App\Http\Requests;

use App\Models\Pedido;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Captura de un pedido por personal. Solo se usa validated(): role, user_id,
 * capturado_por o precios que vengan en el body se descartan.
 */
class StorePedidoPersonalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // El permiso lo exige el middleware de la ruta.
    }

    public function rules(): array
    {
        $rules = [
            'canal_origen' => ['required', Rule::in(Pedido::CANALES)],
            'tipo_entrega' => 'required|in:mesa,recoger,domicilio',
            'mesa_id' => [
                'exclude_unless:tipo_entrega,mesa',
                'required',
                'integer',
                Rule::exists('mesas', 'id')->where('activa', true),
            ],
            'cliente_nombre' => 'required_unless:tipo_entrega,mesa|nullable|string|max:120',
            'cliente_telefono' => 'required_if:tipo_entrega,domicilio|nullable|string|max:30',
            'zona_id' => 'exclude_unless:tipo_entrega,domicilio|required|string|max:60',
            'direccion_calle' => 'exclude_unless:tipo_entrega,domicilio|required|string|max:255',
            'direccion_colonia' => 'exclude_unless:tipo_entrega,domicilio|required|string|max:150',
            'direccion_referencias' => 'exclude_unless:tipo_entrega,domicilio|nullable|string|max:500',
            'notas' => 'nullable|string|max:1000',
            'idempotency_key' => 'required|uuid',
        ] + self::itemRules();

        // Un mesero no elige a quién se asigna: el controlador le pone el suyo.
        if ($this->user()->role !== 'mesero') {
            $rules['mesero_id'] = [
                'nullable',
                'integer',
                Rule::exists('meseros', 'id')->where('activo', true)->whereNull('deleted_at'),
            ];
        }

        return $rules;
    }

    public static function itemRules(): array
    {
        return [
            'items' => 'required|array|min:1|max:50',
            'items.*' => 'array',
            'items.*.producto_id' => 'required|integer',
            'items.*.cantidad' => 'required|integer|min:1|max:99',
            'items.*.opciones' => 'nullable|array|max:50',
            'items.*.opciones.*.grupo_id' => 'required|string|max:60',
            'items.*.opciones.*.opcion_id' => 'required|string|max:60',
            'items.*.notas_item' => 'nullable|string|max:255',
        ];
    }
}
