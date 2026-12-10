<?php

/*
|--------------------------------------------------------------------------
| Roles y permisos
|--------------------------------------------------------------------------
|
| Las llaves de "roles" son los únicos roles válidos de users.role.
| Un permiso solo indica acceso; las restricciones finas (solo lectura,
| "solo pedidos propios", "solo productos de su estación") las aplica cada
| endpoint al implementarse.
|
*/

return [
    'roles' => [
        'cliente' => [],

        'mesero' => [
            'pedidos.ver_tablero',
            'pedidos.cambiar_estado',
            'pedidos.capturar',
            'pedidos.agregar_items', // solo pedidos que capturó o tiene asignados
            'pedidos.validar_spei',
            'kds.cocina',
            'menu.toggle_86',
            'ranking.ver',
            'ranking.dar_puntos',
            'recepcion.pausar',
        ],

        'oficina' => [
            'pedidos.ver_tablero',
            'pedidos.cambiar_estado',
            'pedidos.capturar',
            'pedidos.agregar_items',
            'pedidos.cobrar',
            'pedidos.validar_spei',
            'pedidos.asignar_mesero',
            'pedidos.asignar_repartidor',
            'pedidos.hoja_sr',
            'comandas.auto_imprimir',
            'ranking.ver',
            'estrategico.ver',
            'facturas.ver',
            'facturas.marcar_enviada', // solo la transición a enviada_contadores
            'recepcion.pausar',
            'modo_respaldo',
            'importar.sr',
        ],

        'cocina' => [
            'kds.cocina',
            'menu.toggle_86', // solo productos de su estación
        ],

        'barra' => [
            'kds.barra',
            'kds.barra2',
            'menu.toggle_86', // solo productos de su estación
        ],

        'repartidor' => [
            'repartidor.entregas',
            'pedidos.cambiar_estado', // solo pedidos asignados a él (listo -> en_camino -> entregado)
        ],

        'admin' => [
            'pedidos.ver_tablero',
            'pedidos.cambiar_estado',
            'pedidos.capturar',
            'pedidos.agregar_items',
            'pedidos.cobrar',
            'pedidos.validar_spei',
            'pedidos.asignar_mesero',
            'pedidos.asignar_repartidor',
            'pedidos.reasignar_mesero_post_cobro',
            'pedidos.cancelar_cobrado',
            'pedidos.hoja_sr',
            'comandas.auto_imprimir',
            'pedidos.archivar',
            'pedidos.eliminar',
            'kds.cocina', // solo lectura
            'kds.barra', // solo lectura
            'kds.barra2', // solo lectura
            'menu.toggle_86',
            'ranking.ver',
            'estrategico.ver',
            'facturas.ver',
            'facturas.marcar_enviada',
            'recepcion.pausar',
            'modo_respaldo',
            'importar.sr',
            'config.editar',
            'usuarios.gestionar',
            'menu.crud',
            'menu.precios',
        ],
    ],
];
