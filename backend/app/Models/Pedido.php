<?php

namespace App\Models;

use App\Services\PedidoVersion;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Pedido extends Model
{
    use HasFactory;

    /** Días para vincular a una cuenta un pedido hecho como invitado. */
    public const DIAS_PARA_RECLAMAR = 7;

    protected $table = 'pedidos';

    protected $attributes = [
        'items' => '[]',
    ];

    protected $fillable = [
        'user_id',
        'foodbooking_ref',
        'folio',
        'tracking_token',
        'tipo_entrega',
        'cliente_nombre',
        'cliente_telefono',
        'cliente_email',
        'zona_id',
        'zona_nombre',
        'direccion_calle',
        'direccion_colonia',
        'direccion_referencias',
        'subtotal',
        'costo_envio',
        'descuento',
        'total',
        'puntos_ganados',
        'puntos_acreditados_at',
        'metodo_pago',
        'estado_pago',
        'pago_con',
        'cambio',
        'comprobante_path',
        'transferencia_referencia',
        'pago_validado_at',
        'pago_validado_por',
        'tiempo_estimado_min',
        'estado',
        'confirmado_at',
        'en_preparacion_at',
        'listo_at',
        'en_camino_at',
        'entregado_at',
        'cancelado_at',
        'motivo_cancelacion',
        'impreso_at',
        'impresiones_count',
        'archivado_at',
        'notas',
        'items',
    ];

    protected $casts = [
        'items' => 'array',
        'subtotal' => 'decimal:2',
        'costo_envio' => 'decimal:2',
        'descuento' => 'decimal:2',
        'total' => 'decimal:2',
        'pago_con' => 'decimal:2',
        'cambio' => 'decimal:2',
        'puntos_ganados' => 'integer',
        'tiempo_estimado_min' => 'integer',
        'impresiones_count' => 'integer',
        'puntos_acreditados_at' => 'datetime',
        'pago_validado_at' => 'datetime',
        'confirmado_at' => 'datetime',
        'en_preparacion_at' => 'datetime',
        'listo_at' => 'datetime',
        'en_camino_at' => 'datetime',
        'entregado_at' => 'datetime',
        'cancelado_at' => 'datetime',
        'impreso_at' => 'datetime',
        'archivado_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Se avisa al confirmar la transacción para que el POS no lea datos a medias.
        $bump = fn () => DB::afterCommit(fn () => PedidoVersion::bump());

        static::created($bump);
        static::updated($bump);
        static::deleted($bump);
    }

    public function esReclamable(): bool
    {
        return $this->user_id === null
            && $this->estado !== 'cancelado'
            && $this->created_at !== null
            && $this->created_at->greaterThan(now()->subDays(self::DIAS_PARA_RECLAMAR));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function validatorUser()
    {
        return $this->belongsTo(User::class, 'pago_validado_por');
    }

    public function itemsRelation()
    {
        return $this->hasMany(PedidoItem::class, 'pedido_id');
    }

    public function statusLogs()
    {
        return $this->hasMany(PedidoStatusLog::class, 'pedido_id');
    }
}
