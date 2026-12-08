"use client";

import { useEffect, useRef, useState } from "react";
import { toast } from "sonner";
import { APIError, fetchAPI } from "@/lib/api";

interface EstadoPedido {
  id: number;
  folio: string;
  estado: string;
  entregado_at: string | null;
}

const ETIQUETA: Record<string, string> = {
  pendiente: "Recibido",
  confirmado: "En cola",
  en_preparacion: "Preparando",
  listo: "Listo para entregar",
  en_camino: "En camino",
  entregado: "Entregado",
  cancelado: "Cancelado",
};

const FINALES = ["entregado", "cancelado"];
const INTERVALO_MS = 5000;

/** Estado en vivo del pedido recién capturado, con botón para marcarlo entregado. */
export default function EstadoEnVivo({ pedidoId }: { pedidoId: number }) {
  const [pedido, setPedido] = useState<EstadoPedido | null>(null);
  const [marcando, setMarcando] = useState(false);
  const anterior = useRef<string | null>(null);

  const estado = pedido?.estado ?? null;
  const terminado = estado !== null && FINALES.includes(estado);

  useEffect(() => {
    if (terminado) return;
    let vivo = true;
    const consultar = () => {
      if (document.hidden) return;
      fetchAPI<{ pedido: EstadoPedido }>(`/staff/captura/pedidos/${pedidoId}/estado`)
        .then((r) => vivo && setPedido(r.pedido))
        .catch(() => {});
    };
    consultar();
    const t = window.setInterval(consultar, INTERVALO_MS);
    return () => {
      vivo = false;
      window.clearInterval(t);
    };
  }, [pedidoId, terminado]);

  // Aviso al cambiar a Listo: vibración en el teléfono del mesero.
  useEffect(() => {
    if (estado && anterior.current && estado !== anterior.current && estado === "listo") {
      navigator.vibrate?.([200, 100, 200]);
      toast.success("Pedido listo para entregar");
    }
    anterior.current = estado;
  }, [estado]);

  const marcarEntregado = async () => {
    setMarcando(true);
    try {
      const r = await fetchAPI<{ pedido: EstadoPedido }>(`/staff/captura/pedidos/${pedidoId}/entregado`, {
        method: "PATCH",
      });
      setPedido(r.pedido);
      toast.success("Marcado como entregado");
    } catch (err) {
      toast.error(err instanceof APIError ? err.getAllMessages() : "No se pudo marcar. Intenta de nuevo.");
    } finally {
      setMarcando(false);
    }
  };

  const listo = estado === "listo" || estado === "en_camino";

  return (
    <div
      role="status"
      aria-live="polite"
      className={`space-y-3 rounded-xl border-2 p-4 ${listo ? "border-[#F2C777] bg-[#732817]" : "border-[#732817]"}`}
    >
      <p className="text-xs font-bold uppercase tracking-widest text-[#F2C894]/70">Estado en vivo</p>
      <p className={`font-epilogue text-2xl font-black uppercase ${listo ? "text-[#F2C777]" : "text-[#F2C894]"}`}>
        {estado ? ETIQUETA[estado] ?? estado : "Consultando…"}
      </p>
      {listo && (
        <button
          type="button"
          onClick={marcarEntregado}
          disabled={marcando}
          className="min-h-14 w-full rounded-lg bg-[#F2C777] px-6 text-base font-black uppercase tracking-widest text-[#0D0D0D] disabled:opacity-40"
        >
          {marcando ? "Marcando…" : "Entregado"}
        </button>
      )}
    </div>
  );
}
