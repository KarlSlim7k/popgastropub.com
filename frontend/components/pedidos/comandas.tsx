"use client";

import { useCallback, useEffect, useState } from "react";
import { toast } from "sonner";
import { fetchAPI } from "@/lib/api";
import { CANAL_LABELS } from "@/lib/canales";
import { ThermalTicket, type ThermalOrder } from "./ThermalTicket";

export type EstacionComanda = "cocina" | "barra" | "barra2";

const ETIQUETA: Record<EstacionComanda, string> = { cocina: "cocina", barra: "barra 1", barra2: "barra 2" };

export interface ComandaEstado {
  estacion: EstacionComanda;
  ronda: number;
  impresa_at: string | null;
}

/** Respuesta de /staff/pedidos/{id}/comanda/{estacion}. No trae precios. */
export interface ComandaDatos {
  id: number;
  folio: string;
  estacion: EstacionComanda;
  ronda: number | null;
  adicional: boolean;
  canal_origen: string;
  tipo_entrega: ThermalOrder["tipo_entrega"];
  mesa: { id: number; nombre: string } | null;
  mesero: string | null;
  capturo?: string | null;
  created_at: string;
  notas: string | null;
  entrega: {
    cliente: string | null;
    telefono: string | null;
    direccion: string;
    referencias: string | null;
    zona: string | null;
    metodo_pago: string;
    paga_con: number | null;
  } | null;
  items: { id: number; cantidad: number; nombre: string; opciones: string[]; notas: string | null }[];
}

function aTicket(c: ComandaDatos): ThermalOrder {
  return {
    id: c.id,
    folio: c.folio,
    created_at: c.created_at,
    canal: CANAL_LABELS[c.canal_origen] ?? c.canal_origen,
    adicional: c.adicional,
    tipo_entrega: c.tipo_entrega,
    mesa: c.mesa,
    mesero: c.mesero ? { id: 0, nombre: c.mesero } : null,
    capturo: c.capturo ?? null,
    notas: c.notas,
    cliente_nombre: c.entrega?.cliente ?? undefined,
    cliente_telefono: c.entrega?.telefono ?? undefined,
    direccion_calle: c.entrega?.direccion,
    zona_nombre: c.entrega?.zona ?? undefined,
    direccion_referencias: c.entrega?.referencias ?? undefined,
    metodo_pago: c.entrega?.metodo_pago,
    pago_con: c.entrega?.paga_con,
    items: c.items.map((i) => ({
      id: i.id,
      nombre: i.nombre,
      cantidad: i.cantidad,
      options: i.opciones.map((name) => ({ name })),
      notas: i.notas,
    })),
  };
}

/** Cola de impresión: todo lo pendiente sale en un solo trabajo, una comanda por hoja. */
export function useComandas(widthMm: 58 | 80 = 58) {
  const [lote, setLote] = useState<ComandaDatos[]>([]);

  useEffect(() => {
    if (lote.length === 0) return;
    const t = setTimeout(() => {
      window.print();
      setLote([]);
    }, 250);
    return () => clearTimeout(t);
  }, [lote]);

  const imprimirDatos = useCallback((comandas: ComandaDatos[]) => {
    if (comandas.length) setLote((actual) => [...actual, ...comandas]);
  }, []);

  /** Pide las comandas al servidor, las imprime y las marca. Sin ronda va todo lo de la estación. */
  const imprimir = useCallback(
    async (pedidoId: number | string, refs: { estacion: EstacionComanda; ronda?: number }[]) => {
      try {
        const rutas = refs.map(({ estacion, ronda }) => ({
          base: `/staff/pedidos/${pedidoId}/comanda/${estacion}`,
          query: ronda ? `?ronda=${ronda}` : "",
        }));
        const datos = await Promise.all(
          rutas.map((r) => fetchAPI<{ comanda: ComandaDatos }>(r.base + r.query).then((res) => res.comanda))
        );
        imprimirDatos(datos);
        await Promise.all(rutas.map((r) => fetchAPI(`${r.base}/impresa${r.query}`, { method: "POST" })));
      } catch (err) {
        toast.error(err instanceof Error ? err.message : "No se pudo imprimir la comanda");
      }
    },
    [imprimirDatos]
  );

  const hojas = lote.map((c, i) => (
    <ThermalTicket key={`${c.id}-${c.estacion}-${c.ronda}-${i}`} order={aTicket(c)} mode={c.estacion} widthMm={widthMm} />
  ));

  return { imprimir, imprimirDatos, hojas };
}

const BOTON =
  "flex min-h-12 lg:min-h-11 items-center gap-1.5 rounded-xl border border-[#D96725] px-4 lg:px-3.5 py-2 text-xs lg:text-[10px] font-black uppercase tracking-widest text-[#F2C894] hover:bg-[#732817]";

export function BotonesComanda({
  pedidoId,
  comandas,
  imprimir,
}: {
  pedidoId: number | string;
  comandas: ComandaEstado[];
  imprimir: ReturnType<typeof useComandas>["imprimir"];
}) {
  const estaciones = (["cocina", "barra", "barra2"] as const).filter((e) => comandas.some((c) => c.estacion === e));

  return (
    <>
      {estaciones.map((estacion) => {
        // Primero lo que falta (incluido lo ADICIONAL); si no falta nada, la comanda completa.
        const pendientes = comandas.filter((c) => c.estacion === estacion && !c.impresa_at);
        return (
          <button
            key={estacion}
            type="button"
            className={BOTON}
            onClick={() =>
              imprimir(pedidoId, pendientes.length ? pendientes.map((c) => ({ estacion, ronda: c.ronda })) : [{ estacion }])
            }
          >
            Imprimir comanda {ETIQUETA[estacion]}
          </button>
        );
      })}
      {comandas.some((c) => c.impresa_at) && (
        <button type="button" className={BOTON} onClick={() => imprimir(pedidoId, estaciones.map((estacion) => ({ estacion })))}>
          Reimprimir
        </button>
      )}
    </>
  );
}
