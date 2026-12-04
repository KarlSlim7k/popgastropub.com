<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PedidoStatusLog extends Model
{
    use HasFactory;

    protected $table = 'pedido_status_logs';

    protected $fillable = [
        'pedido_id',
        'changed_by',
        'from_status',
        'to_status',
        'comentario',
    ];

    public function pedido()
    {
        return $this->belongsTo(Pedido::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
