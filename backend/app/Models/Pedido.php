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

    /** Por dónde entró el pedido. */
    public const CANALES = ['web', 'foodbooking', 'whatsapp', 'llamada', 'mostrador', 'mesa'];

    protected $table = 'pedidos';

    protected $attributes = [
        'items' => '[]',
        'canal_origen' => 'web',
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
        'ubicacion_lat',
        'ubicacion_lng',
        'repartidor_id',
        'repartidor_lat',
        'repartidor_lng',
        'repartidor_ubicacion_at',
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
        'canal_origen',
        'mesa_id',
        'capturado_por_user_id',
        'mesero_id',
        'idempotency_key',
        'cobrado_at',
        'cobrado_por_user_id',
    ];

    protected $casts = [
        'items' => 'array',
        'subtotal' => 'decimal:2',
        'ubicacion_lat' => 'float',
        'ubicacion_lng' => 'float',
        'repartidor_lat' => 'float',
        'repartidor_lng' => 'float',
        'repartidor_ubicacion_at' => 'datetime',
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
        'cobrado_at' => 'datetime',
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
        // En mesa los puntos se dan con el QR del ticket de consumo: reclamar además duplicaría.
        return $this->user_id === null
            && $this->tipo_entrega !== 'mesa'
            && $this->estado !== 'cancelado'
            && $this->created_at !== null
            && $this->created_at->greaterThan(now()->subDays(self::DIAS_PARA_RECLAMAR));
    }

    public function trackingUrl(): string
    {
        return rtrim((string) config('app.frontend_url', 'https://popgastropub.com'), '/')
            . "/pedido/{$this->folio}?t={$this->tracking_token}";
    }

    public function mesa()
    {
        return $this->belongsTo(Mesa::class);
    }

    public function mesero()
    {
        return $this->belongsTo(Mesero::class)->withTrashed();
    }

    public function repartidor()
    {
        return $this->belongsTo(User::class, 'repartidor_id');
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

    public function comandas()
    {
        return $this->hasMany(PedidoComanda::class, 'pedido_id');
    }

    public function capturadoPor()
    {
        return $this->belongsTo(User::class, 'capturado_por_user_id');
    }

    public function pagos()
    {
        return $this->hasMany(Pago::class, 'pedido_id');
    }

    /** Total menos los pagos vigentes (no anulados). Nunca negativo. */
    public function saldo(): float
    {
        $pagado = $this->relationLoaded('pagos')
            ? $this->pagos->whereNull('anulado_at')->sum(fn ($p) => (float) $p->monto)
            : (float) $this->pagos()->whereNull('anulado_at')->sum('monto');

        return max(0.0, round((float) $this->total - (float) $pagado, 2));
    }

    public function statusLogs()
    {
        return $this->hasMany(PedidoStatusLog::class, 'pedido_id');
    }
}
