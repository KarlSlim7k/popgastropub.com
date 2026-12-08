<?php

namespace App\Services;

use App\Models\Producto;
use Illuminate\Validation\ValidationException;

class PedidoPricingService
{
    /** Forma de un producto en los catálogos de pedidos (web e interno). */
    public static function catalogoItem(Producto $p): array
    {
        $precioEfectivo = ($p->tiene_promo && $p->precio_promo !== null && (float) $p->precio_promo > 0)
            ? (float) $p->precio_promo
            : (float) $p->precio;

        return [
            'id' => $p->id,
            'nombre' => $p->nombre,
            'descripcion' => $p->descripcion,
            'categoria' => $p->categoria,
            'precio' => (float) $p->precio,
            'tiene_promo' => (bool) $p->tiene_promo,
            'precio_promo' => $p->precio_promo !== null ? (float) $p->precio_promo : null,
            'precio_efectivo' => $precioEfectivo,
            'imagen' => $p->imagen,
            'destacado' => (bool) $p->destacado,
            'alergenos' => $p->alergenos ?? [],
            'tiempo_preparacion_min' => $p->tiempo_preparacion_min,
            'grupos_opciones' => self::normalizeOptionGroups($p->grupos_opciones ?? []),
        ];
    }

    public static function normalizeOptionGroups(mixed $groups): array
    {
        if (! is_array($groups)) {
            return [];
        }

        $normalized = [];
        foreach ($groups as $gIdx => $group) {
            if (! is_array($group)) {
                continue;
            }
            $groupId = (string) ($group['id'] ?? ('grp_' . ($gIdx + 1)));
            $groupName = trim((string) ($group['nombre'] ?? $group['group_name'] ?? 'Opciones'));
            $required = (bool) ($group['requerido'] ?? $group['required'] ?? false);
            $multiple = (bool) ($group['multiple'] ?? true);
            $min = (int) ($group['min_selecciones'] ?? $group['min'] ?? ($required ? 1 : 0));
            $max = (int) ($group['max_selecciones'] ?? $group['max'] ?? ($multiple ? 10 : 1));
            if ($required && $min < 1) {
                $min = 1;
            }

            $rawOptions = $group['opciones'] ?? $group['options'] ?? [];
            $options = [];
            if (is_array($rawOptions)) {
                foreach ($rawOptions as $oIdx => $opt) {
                    if (! is_array($opt)) {
                        continue;
                    }
                    $barType = trim((string) ($opt['bar_type'] ?? ''));
                    $options[] = [
                        'id' => (string) ($opt['id'] ?? ('opt_' . ($gIdx + 1) . '_' . ($oIdx + 1))),
                        'nombre' => trim((string) ($opt['nombre'] ?? $opt['name'] ?? 'Opción')),
                        'precio_extra' => round((float) ($opt['precio_extra'] ?? $opt['price_extra'] ?? $opt['precio'] ?? 0), 2),
                        'disponible' => array_key_exists('disponible', $opt) ? (bool) $opt['disponible'] : true,
                        // Tipo Bar Stars de esta presentación (p. ej. jarra = pitcher); null = el del producto.
                        'bar_type' => $barType !== '' ? mb_substr($barType, 0, 50) : null,
                    ];
                }
            }

            $normalized[] = [
                'id' => $groupId,
                'nombre' => $groupName,
                'requerido' => $required,
                'multiple' => $multiple,
                'min_selecciones' => $min,
                'max_selecciones' => max($min, $max),
                'opciones' => $options,
            ];
        }

        return $normalized;
    }

    /**
     * @param  bool  $interno  Captura por personal: admite productos disponibles que no se venden en línea.
     */
    public static function calculate(array $itemsInput, string $tipoEntrega, ?string $zonaId, string $metodoPago, ?float $pagoCon, bool $interno = false): array
    {
        $config = PedidoConfigService::getGroup();
        $zonas = $config['zonas_envio'] ?? [];

        $zonaSeleccionada = null;
        if ($tipoEntrega === 'domicilio') {
            if (! $zonaId) {
                throw ValidationException::withMessages(['zona_id' => ['La zona de envío es obligatoria para pedidos a domicilio.']]);
            }
            foreach ($zonas as $z) {
                if ((string) ($z['id'] ?? '') === (string) $zonaId) {
                    $zonaSeleccionada = $z;
                    break;
                }
            }
            if (! $zonaSeleccionada || empty($zonaSeleccionada['activa'])) {
                throw ValidationException::withMessages(['zona_id' => ['La zona de envío seleccionada no es válida o no está activa.']]);
            }
        }

        $subtotal = 0.0;
        $processedItems = [];

        foreach ($itemsInput as $rawItem) {
            $productoId = $rawItem['producto_id'] ?? null;
            $cantidad = max(1, (int) ($rawItem['cantidad'] ?? 1));

            $producto = Producto::find($productoId);
            if (! $producto || ! $producto->disponible || (! $interno && ! $producto->orden_en_linea) || $producto->categoria === 'JUEGOS') {
                $nombreProd = $producto ? $producto->nombre : "ID {$productoId}";
                $motivo = $interno ? 'no está disponible' : 'no está disponible para ordenar en línea';
                throw ValidationException::withMessages(['items' => ["El producto '{$nombreProd}' {$motivo}."]]);
            }

            $precioBase = ($producto->tiene_promo && $producto->precio_promo !== null && (float) $producto->precio_promo > 0)
                ? (float) $producto->precio_promo
                : (float) $producto->precio;

            $precioOpciones = 0.0;
            $rawSelectedOptions = $rawItem['opciones'] ?? $rawItem['opciones_seleccionadas'] ?? [];
            if (! is_array($rawSelectedOptions)) {
                $rawSelectedOptions = [];
            }

            $gruposDefinidos = self::normalizeOptionGroups($producto->grupos_opciones ?? []);
            $resolvedOptions = [];

            if (! empty($gruposDefinidos)) {
                foreach ($gruposDefinidos as $grupo) {
                    $grupoId = (string) $grupo['id'];
                    $requerido = (bool) $grupo['requerido'];
                    $min = (int) $grupo['min_selecciones'];
                    $max = (int) $grupo['max_selecciones'];

                    $selectedInGroup = array_values(array_filter(
                        $rawSelectedOptions,
                        fn ($sel) => is_array($sel) && (string) ($sel['grupo_id'] ?? '') === $grupoId
                    ));

                    $countSelected = count($selectedInGroup);
                    if ($requerido && $countSelected < max(1, $min)) {
                        throw ValidationException::withMessages([
                            'items' => ["El producto '{$producto->nombre}' requiere seleccionar al menos " . max(1, $min) . " opción(es) en '{$grupo['nombre']}'."],
                        ]);
                    }
                    if (! $requerido && $min > 0 && $countSelected > 0 && $countSelected < $min) {
                        throw ValidationException::withMessages([
                            'items' => ["El grupo '{$grupo['nombre']}' de '{$producto->nombre}' requiere al menos {$min} opción(es)."],
                        ]);
                    }
                    if ($max > 0 && $countSelected > $max) {
                        throw ValidationException::withMessages([
                            'items' => ["El producto '{$producto->nombre}' permite máximo {$max} opción(es) en '{$grupo['nombre']}'."],
                        ]);
                    }

                    foreach ($selectedInGroup as $selOpt) {
                        $optId = (string) ($selOpt['opcion_id'] ?? '');
                        $validOpt = null;
                        foreach ($grupo['opciones'] as $optDef) {
                            if ((string) $optDef['id'] === $optId && ! empty($optDef['disponible'])) {
                                $validOpt = $optDef;
                                break;
                            }
                        }
                        if (! $validOpt) {
                            throw ValidationException::withMessages([
                                'items' => ["Opción seleccionada inválida o no disponible para '{$producto->nombre}'."],
                            ]);
                        }
                        $extra = (float) ($validOpt['precio_extra'] ?? 0);
                        $precioOpciones += $extra;
                        $resolvedOptions[] = array_filter([
                            'grupo_id' => $grupoId,
                            'nombre_grupo' => $grupo['nombre'],
                            'opcion_id' => (string) $validOpt['id'],
                            'nombre_opcion' => $validOpt['nombre'],
                            'precio_extra' => round($extra, 2),
                            'bar_type' => $validOpt['bar_type'] ?? null,
                        ], fn ($v) => $v !== null);
                    }
                }
            }

            $precioUnitario = round($precioBase + $precioOpciones, 2);
            $itemSubtotal = round($precioUnitario * $cantidad, 2);
            $subtotal += $itemSubtotal;

            $processedItems[] = [
                'producto_id' => $producto->id,
                'nombre_snapshot' => $producto->nombre,
                'categoria_snapshot' => $producto->categoria,
                'cantidad' => $cantidad,
                'precio_base' => round($precioBase, 2),
                'precio_opciones' => round($precioOpciones, 2),
                'precio_unitario' => $precioUnitario,
                'subtotal' => $itemSubtotal,
                'opciones_seleccionadas' => $resolvedOptions,
                'notas_item' => isset($rawItem['notas_item']) ? trim((string) $rawItem['notas_item']) ?: null : null,
            ];
        }

        $costoEnvio = 0.0;
        if ($tipoEntrega === 'domicilio' && $zonaSeleccionada) {
            $minimoPedido = (float) ($zonaSeleccionada['minimo_pedido'] ?? 0);
            if ($subtotal < $minimoPedido) {
                throw ValidationException::withMessages([
                    'subtotal' => [
                        sprintf(
                            "El pedido mínimo para la zona '%s' es de $%s MXN.",
                            $zonaSeleccionada['nombre'],
                            number_format($minimoPedido, 2, '.', '')
                        ),
                    ],
                ]);
            }
            $costoEnvio = (float) ($zonaSeleccionada['costo_envio'] ?? 0);
        }

        $descuento = 0.0;
        $total = round($subtotal + $costoEnvio - $descuento, 2);

        $cambio = null;
        if ($metodoPago === 'efectivo' && $pagoCon !== null) {
            if ($pagoCon < $total) {
                throw ValidationException::withMessages(['pago_con' => ['El monto con el que pagas no puede ser menor al total del pedido.']]);
            }
            $cambio = round($pagoCon - $total, 2);
        }

        $puntosEstimados = LoyaltyConfig::pointsForAmount($total);

        return [
            'subtotal' => round($subtotal, 2),
            'costo_envio' => round($costoEnvio, 2),
            'descuento' => round($descuento, 2),
            'total' => $total,
            'cambio' => $cambio,
            'puntos_estimados' => $puntosEstimados,
            'processed_items' => $processedItems,
            'zona_nombre' => $zonaSeleccionada['nombre'] ?? null,
        ];
    }
}
