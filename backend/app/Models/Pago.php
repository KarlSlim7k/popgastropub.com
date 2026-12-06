<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pago extends Model
{
    public const METODOS = ['efectivo', 'transferencia', 'terminal'];

    protected $table = 'pagos';

    protected $fillable = [
        'pedido_id',
        'metodo',
        'monto',
        'recibido',
        'cambio',
        'referencia',
        'idempotency_key',
        'registrado_por_user_id',
        'anulado_at',
        'anulado_por',
    ];

    protected $casts = [
        'monto' => 'decimal:2',
        'recibido' => 'decimal:2',
        'cambio' => 'decimal:2',
        'anulado_at' => 'datetime',
    ];

    public function pedido()
    {
        return $this->belongsTo(Pedido::class);
    }

    public function registradoPor()
    {
        return $this->belongsTo(User::class, 'registrado_por_user_id');
    }

    public function scopeVigentes($query)
    {
        return $query->whereNull('anulado_at');
    }

    public function estaVigente(): bool
    {
        return $this->anulado_at === null;
    }
}
