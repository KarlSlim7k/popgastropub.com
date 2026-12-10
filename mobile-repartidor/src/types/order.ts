export interface OrderItem {
  id: number;
  nombre: string;
  cantidad: number;
  subtotal: number;
  opciones_resumen?: string | null;
  notas?: string | null;
}

export interface DeliveryOrder {
  id: number;
  folio: string;
  estado: "pendiente" | "confirmado" | "en_preparacion" | "listo" | "en_camino" | "entregado" | "cancelado";
  estado_label: string;
  cliente_nombre: string;
  cliente_telefono?: string | null;
  direccion_envio?: string | null;
  direccion_referencias?: string | null;
  ubicacion_lat?: number | null;
  ubicacion_lng?: number | null;
  ubicacion_maps_url?: string | null;
  total: number;
  metodo_pago: "efectivo" | "transferencia" | "terminal";
  estado_pago: string;
  pago_con?: number | null;
  cambio?: number | null;
  pago_validado_at?: string | null;
  notas?: string | null;
  items: OrderItem[];
}
