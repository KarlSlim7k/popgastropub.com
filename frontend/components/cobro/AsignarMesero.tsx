"use client";

import React, { useEffect, useState } from "react";
import { toast } from "sonner";
import { fetchWithAuth } from "@/lib/api";

export interface ItemAsignable {
  id: number;
  nombre: string;
  cantidad: number;
  categoria_snapshot?: string | null;
  mesero_id?: number | null;
}

interface MeseroOpcion {
  id: number;
  nombre: string;
}

interface AsignarResponse {
  message: string;
  logs_actualizados: number;
  logs_aprobados_sin_cambio: number;
}

const SELECT =
  "min-h-11 w-full rounded-lg border border-[#732817] bg-[#0D0D0D] px-3 text-base text-[#F2C894] outline-none focus:border-[#F2C777] disabled:opacity-40";

/** Asigna o reasigna el mesero de un pedido completo o de cada bebida (F6, ranking). */
export function AsignarMesero({
  pedidoId,
  token,
  meseroId,
  items,
  bloqueado,
  onCambio,
}: {
  pedidoId: number;
  token: string;
  meseroId: number | null;
  items: ItemAsignable[];
  /** Pedido cobrado y el usuario no puede reasignar. */
  bloqueado: boolean;
  onCambio: () => void;
}) {
  const [meseros, setMeseros] = useState<MeseroOpcion[]>([]);
  const [guardando, setGuardando] = useState(false);

  useEffect(() => {
    if (!token) return;
    fetchWithAuth<{ data: MeseroOpcion[] }>("/oficina/meseros", token)
      .then((res) => setMeseros(res.data))
      .catch(() => setMeseros([]));
  }, [token]);

  const asignar = async (ruta: string, valor: string) => {
    if (!valor) return;
    setGuardando(true);
    try {
      const res = await fetchWithAuth<AsignarResponse>(`/oficina/pedidos/${pedidoId}${ruta}`, token, {
        method: "PATCH",
        body: JSON.stringify({ mesero_id: Number(valor) }),
      });
      toast.success(res.message);
      onCambio();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "No se pudo asignar el mesero.");
    } finally {
      setGuardando(false);
    }
  };

  const opciones = meseros.map((m) => (
    <option key={m.id} value={m.id}>
      {m.nombre}
    </option>
  ));

  return (
    <section aria-label="Mesero responsable" className="space-y-3 rounded-xl border border-[#732817] p-4">
      <h2 className="text-sm font-black uppercase tracking-widest text-[#F2C894]">Mesero responsable</h2>
      <label className="block">
        <span className="mb-1 block text-xs font-bold uppercase tracking-widest text-[#F2C894]">Todo el pedido</span>
        <select
          aria-label="Mesero del pedido"
          className={SELECT}
          value={meseroId ?? ""}
          disabled={guardando || bloqueado}
          onChange={(e) => asignar("/mesero", e.target.value)}
        >
          <option value="">Sin asignar</option>
          {opciones}
        </select>
      </label>
      {items.length > 0 && (
        <div className="space-y-2">
          <p className="text-xs font-bold uppercase tracking-widest text-[#F2C894]">Por producto</p>
          {items.map((item) => (
            <label key={item.id} className="flex items-center gap-3">
              <span className="min-w-0 flex-1 truncate text-sm text-[#F2C777]">
                {item.cantidad}× {item.nombre}
              </span>
              <select
                aria-label={`Mesero de ${item.nombre}`}
                className={`${SELECT} max-w-[50%]`}
                value={item.mesero_id ?? ""}
                disabled={guardando || bloqueado}
                onChange={(e) => asignar(`/items/${item.id}/mesero`, e.target.value)}
              >
                <option value="">Sin asignar</option>
                {opciones}
              </select>
            </label>
          ))}
        </div>
      )}
      {bloqueado && (
        <p className="text-sm text-[#D96725]">El pedido ya está cobrado: solo un administrador puede reasignar el mesero.</p>
      )}
    </section>
  );
}
