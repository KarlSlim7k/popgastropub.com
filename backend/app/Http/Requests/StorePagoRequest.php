<?php

namespace App\Http\Requests;

use App\Models\Pago;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Solo se usa validated(): el usuario que cobra sale de la sesión, nunca del body.
 */
class StorePagoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // El permiso lo exige el middleware de la ruta.
    }

    public function rules(): array
    {
        return [
            'metodo' => ['required', Rule::in(Pago::METODOS)],
            'monto' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,2'],
            'recibido' => ['required_if:metodo,efectivo', 'nullable', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,2'],
            'referencia' => ['required_if:metodo,transferencia', 'nullable', 'string', 'max:100'],
            'idempotency_key' => ['required', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'recibido.required_if' => 'Captura cuánto recibiste en efectivo.',
            'referencia.required_if' => 'La referencia o clave de rastreo es obligatoria en transferencias.',
        ];
    }
}
