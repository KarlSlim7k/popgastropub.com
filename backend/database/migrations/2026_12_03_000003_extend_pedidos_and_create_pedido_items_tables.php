<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('pedidos')) {
            Schema::create('pedidos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('foodbooking_ref')->nullable();
                $table->json('items')->nullable();
                $table->decimal('total', 10, 2)->default(0);
                $table->integer('puntos_ganados')->default(0);
                $table->timestamp('puntos_acreditados_at')->nullable();
                $table->string('estado')->default('pendiente');
                $table->text('notas')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('pedidos', function (Blueprint $table) {
            if (!Schema::hasColumn('pedidos', 'folio')) {
                $table->string('folio', 24)->unique()->nullable()->after('id');
            }
            if (!Schema::hasColumn('pedidos', 'tracking_token')) {
                $table->string('tracking_token', 64)->unique()->nullable()->after('folio');
            }
            if (!Schema::hasColumn('pedidos', 'tipo_entrega')) {
                $table->string('tipo_entrega', 20)->default('domicilio')->after('tracking_token');
            }
            if (!Schema::hasColumn('pedidos', 'cliente_nombre')) {
                $table->string('cliente_nombre', 120)->nullable()->after('tipo_entrega');
            }
            if (!Schema::hasColumn('pedidos', 'cliente_telefono')) {
                $table->string('cliente_telefono', 30)->nullable()->index()->after('cliente_nombre');
            }
            if (!Schema::hasColumn('pedidos', 'cliente_email')) {
                $table->string('cliente_email', 150)->nullable()->after('cliente_telefono');
            }
            if (!Schema::hasColumn('pedidos', 'zona_id')) {
                $table->string('zona_id', 60)->nullable()->after('cliente_email');
            }
            if (!Schema::hasColumn('pedidos', 'zona_nombre')) {
                $table->string('zona_nombre', 120)->nullable()->after('zona_id');
            }
            if (!Schema::hasColumn('pedidos', 'direccion_calle')) {
                $table->string('direccion_calle', 255)->nullable()->after('zona_nombre');
            }
            if (!Schema::hasColumn('pedidos', 'direccion_colonia')) {
                $table->string('direccion_colonia', 150)->nullable()->after('direccion_calle');
            }
            if (!Schema::hasColumn('pedidos', 'direccion_referencias')) {
                $table->text('direccion_referencias')->nullable()->after('direccion_colonia');
            }
            if (!Schema::hasColumn('pedidos', 'subtotal')) {
                $table->decimal('subtotal', 10, 2)->default(0)->after('direccion_referencias');
            }
            if (!Schema::hasColumn('pedidos', 'costo_envio')) {
                $table->decimal('costo_envio', 10, 2)->default(0)->after('subtotal');
            }
            if (!Schema::hasColumn('pedidos', 'descuento')) {
                $table->decimal('descuento', 10, 2)->default(0)->after('costo_envio');
            }
            if (!Schema::hasColumn('pedidos', 'metodo_pago')) {
                $table->string('metodo_pago', 20)->default('efectivo')->after('total');
            }
            if (!Schema::hasColumn('pedidos', 'estado_pago')) {
                $table->string('estado_pago', 20)->default('pendiente')->after('metodo_pago');
            }
            if (!Schema::hasColumn('pedidos', 'pago_con')) {
                $table->decimal('pago_con', 10, 2)->nullable()->after('estado_pago');
            }
            if (!Schema::hasColumn('pedidos', 'cambio')) {
                $table->decimal('cambio', 10, 2)->nullable()->after('pago_con');
            }
            if (!Schema::hasColumn('pedidos', 'comprobante_path')) {
                $table->string('comprobante_path', 255)->nullable()->after('cambio');
            }
            if (!Schema::hasColumn('pedidos', 'transferencia_referencia')) {
                $table->string('transferencia_referencia', 100)->nullable()->after('comprobante_path');
            }
            if (!Schema::hasColumn('pedidos', 'pago_validado_at')) {
                $table->timestamp('pago_validado_at')->nullable()->after('transferencia_referencia');
            }
            if (!Schema::hasColumn('pedidos', 'pago_validado_por')) {
                $table->foreignId('pago_validado_por')->nullable()->constrained('users')->nullOnDelete()->after('pago_validado_at');
            }
            if (!Schema::hasColumn('pedidos', 'tiempo_estimado_min')) {
                $table->unsignedSmallInteger('tiempo_estimado_min')->nullable()->after('pago_validado_por');
            }
            if (!Schema::hasColumn('pedidos', 'confirmado_at')) {
                $table->timestamp('confirmado_at')->nullable()->after('tiempo_estimado_min');
            }
            if (!Schema::hasColumn('pedidos', 'en_preparacion_at')) {
                $table->timestamp('en_preparacion_at')->nullable()->after('confirmado_at');
            }
            if (!Schema::hasColumn('pedidos', 'listo_at')) {
                $table->timestamp('listo_at')->nullable()->after('en_preparacion_at');
            }
            if (!Schema::hasColumn('pedidos', 'en_camino_at')) {
                $table->timestamp('en_camino_at')->nullable()->after('listo_at');
            }
            if (!Schema::hasColumn('pedidos', 'entregado_at')) {
                $table->timestamp('entregado_at')->nullable()->after('en_camino_at');
            }
            if (!Schema::hasColumn('pedidos', 'cancelado_at')) {
                $table->timestamp('cancelado_at')->nullable()->after('entregado_at');
            }
            if (!Schema::hasColumn('pedidos', 'motivo_cancelacion')) {
                $table->string('motivo_cancelacion', 255)->nullable()->after('cancelado_at');
            }
            if (!Schema::hasColumn('pedidos', 'impreso_at')) {
                $table->timestamp('impreso_at')->nullable()->after('motivo_cancelacion');
            }
            if (!Schema::hasColumn('pedidos', 'impresiones_count')) {
                $table->unsignedSmallInteger('impresiones_count')->default(0)->after('impreso_at');
            }
        });

        if (!Schema::hasTable('pedido_items')) {
            Schema::create('pedido_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
                $table->foreignId('producto_id')->nullable()->constrained('productos')->nullOnDelete();
                $table->string('nombre_snapshot');
                $table->string('categoria_snapshot')->nullable();
                $table->integer('cantidad')->default(1);
                $table->decimal('precio_base', 10, 2)->default(0);
                $table->decimal('precio_opciones', 10, 2)->default(0);
                $table->decimal('precio_unitario', 10, 2)->default(0);
                $table->decimal('subtotal', 10, 2)->default(0);
                $table->json('opciones_seleccionadas')->nullable();
                $table->text('notas_item')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('pedido_status_logs')) {
            Schema::create('pedido_status_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('from_status')->nullable();
                $table->string('to_status');
                $table->text('comentario')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pedido_status_logs');
        Schema::dropIfExists('pedido_items');
        Schema::table('pedidos', function (Blueprint $table) {
            $table->dropColumn([
                'folio', 'tracking_token', 'tipo_entrega', 'cliente_nombre', 'cliente_telefono', 'cliente_email',
                'zona_id', 'zona_nombre', 'direccion_calle', 'direccion_colonia', 'direccion_referencias',
                'subtotal', 'costo_envio', 'descuento', 'metodo_pago', 'estado_pago', 'pago_con', 'cambio',
                'comprobante_path', 'transferencia_referencia', 'pago_validado_at', 'pago_validado_por',
                'tiempo_estimado_min', 'confirmado_at', 'en_preparacion_at', 'listo_at', 'en_camino_at',
                'entregado_at', 'cancelado_at', 'motivo_cancelacion', 'impreso_at', 'impresiones_count'
            ]);
        });
    }
};
