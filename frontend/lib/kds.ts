export type Estacion = "cocina" | "barra" | "barra2";

export const ESTACION_LABEL: Record<Estacion, string> = {
  cocina: "Cocina",
  barra: "Barra 1",
  barra2: "Barra 2 · Calientes",
};
export type EstadoItem = "pendiente" | "preparando" | "listo";

export const ESTADOS: EstadoItem[] = ["pendiente", "preparando", "listo"];

export interface KdsItem {
  id: number;
  cantidad: number;
  nombre: string;
  opciones: string[];
  notas: string | null;
  estado: EstadoItem;
}

export interface KdsPedido {
  id: number;
  etiqueta: string;
  tipo_entrega: string;
  estado: string;
  notas: string | null;
  confirmado_at: string;
  minutos: number;
  items: KdsItem[];
}

export const ESTADO_LABEL: Record<EstadoItem, string> = {
  pendiente: "Pendiente",
  preparando: "Preparando",
  listo: "Listo",
};

export type Urgencia = { label: string; clase: string };

/** Color de urgencia siempre acompañado de texto. */
export function urgencia(min: number): Urgencia {
  if (min >= 20) return { label: "URGENTE", clase: "bg-[#D96725] text-[#0D0D0D]" };
  if (min >= 10) return { label: "DEMORA", clase: "bg-[#F2C777] text-[#0D0D0D]" };
  return { label: "A TIEMPO", clase: "bg-[#732817] text-[#F2C894]" };
}
