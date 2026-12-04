export interface ShippingZone {
  id: string | number;
  nombre: string;
  descripcion?: string;
  badge_tone?: string;
  minimo_pedido: number;
  costo_envio: number;
  activa: boolean;
}

export interface DaySchedule {
  day_of_week: number;
  nombre: string;
  abierto: boolean;
  apertura: string;
  cierre: string;
}

export interface OptionItem {
  id: string | number;
  nombre: string;
  precio_extra: number;
  disponible: boolean;
}

export interface OptionGroup {
  id: string | number;
  nombre: string;
  requerido: boolean;
  multiple: boolean;
  min_selecciones: number;
  max_selecciones: number;
  opciones: OptionItem[];
}

export interface Product {
  id: number;
  nombre: string;
  descripcion?: string;
  categoria: string;
  precio: number;
  tiene_promo: boolean;
  precio_promo?: number | null;
  precio_efectivo: number;
  imagen?: string | null;
  destacado: boolean;
  alergenos?: string[];
  tiempo_preparacion_min?: number | null;
  grupos_opciones?: OptionGroup[];
}

export interface Category {
  id: number;
  nombre: string;
  slug: string;
  emoji?: string;
  orden: number;
  es_bebida_bar_stars: boolean;
}

export interface OrderConfig {
  abierto_ahora: boolean;
  recepcion_activa: boolean;
  disponible_para_pedir?: boolean;
  mensaje_estado: string;
  horario_hoy: DaySchedule | string | null;
  horarios?: DaySchedule[];
  zonas_envio: ShippingZone[];
  tiempos_estimados: {
    domicilio: number;
    recoger: number;
    domicilio_min?: number;
    recoger_min?: number;
  };
  transferencia: {
    banco_nombre: string;
    banco_beneficiario: string;
    banco_clabe: string;
    banco_cuenta: string;
    instrucciones: string;
  };
  whatsapp_pedidos: string;
  foodbooking: {
    mostrar: boolean;
    url: string;
  };
  impresion: {
    ancho_ticket_mm: number;
    impresora_modelo: string;
    auto_imprimir_confirmar: boolean;
  };
  points_per_peso: number;
}

export interface SelectedOption {
  grupo_id: string | number;
  opcion_id: string | number;
  nombre_grupo?: string;
  nombre_opcion?: string;
  precio_extra?: number;
}

export interface CartItem {
  cart_item_id: string;
  producto_id: number;
  nombre: string;
  precio_unitario: number;
  cantidad: number;
  imagen?: string | null;
  opciones: SelectedOption[];
  notas_item?: string;
}

export interface ActiveOrderRecord {
  folio: string;
  tracking_token: string;
  created_at: string;
  /** false cuando el pedido ya pertenece a una cuenta. */
  invitado?: boolean;
}
