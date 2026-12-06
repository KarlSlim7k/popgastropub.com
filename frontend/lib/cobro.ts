import { normalizeRole } from "@/lib/auth-session";

/** Roles con el permiso pedidos.cobrar (ver backend/config/permissions.php). */
export function puedeCobrar(role?: string | null): boolean {
  const r = normalizeRole(role ?? undefined);
  return r === "oficina" || r === "admin";
}

export type MetodoPago = "efectivo" | "transferencia" | "terminal";

export const METODO_LABELS: Record<MetodoPago, string> = {
  efectivo: "Efectivo",
  transferencia: "Transferencia",
  terminal: "Terminal",
};

export interface PagoRegistro {
  id: number;
  metodo: MetodoPago;
  monto: number;
  recibido: number | null;
  cambio: number | null;
  referencia: string | null;
  registrado_por?: string | null;
  vigente: boolean;
  anulado_at: string | null;
  created_at: string | null;
}

const MXN = new Intl.NumberFormat("es-MX", { style: "currency", currency: "MXN" });

export function formatMxn(value: number | string | null | undefined): string {
  return MXN.format(Number(value ?? 0));
}

/** Convierte lo escrito en un campo de dinero a número con 2 decimales; NaN si no es válido. */
export function parseMonto(raw: string): number {
  const limpio = raw.replace(/[$,\s]/g, "");
  if (!/^\d+(\.\d{0,2})?$/.test(limpio)) return Number.NaN;
  return Math.round(Number(limpio) * 100) / 100;
}
