"use client";

import React, { useState, useEffect } from "react";
import Link from "next/link";
import { useAuth } from "@/lib/auth-provider";
import { fetchWithAuth } from "@/lib/api";
import { useLiveSync } from "@/lib/useLiveSync";

export default function MisPedidosPage() {
  const { session } = useAuth();
  const [pedidos, setPedidos] = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  const token = session?.token || "";

  useEffect(() => {
    if (!token) setLoading(false);
  }, [token]);

  // Se actualiza solo: el cliente ve los cambios de estado sin recargar.
  useLiveSync(
    () =>
      fetchWithAuth<any>("/mis-pedidos", token)
        .then((res) => {
          setPedidos(Array.isArray(res) ? res : res?.data || []);
          setErrorMsg(null);
        })
        .catch((err) => {
          setErrorMsg(err.message || "No se pudieron cargar tus pedidos.");
          throw err;
        })
        .finally(() => setLoading(false)),
    { enabled: !!token, intervalMs: 8000 },
  );

  return (
    <div className="min-h-screen bg-[#0D0D0D] text-white pt-28 pb-32 px-4 md:px-8">
      <div className="max-w-4xl mx-auto space-y-8">
        <div>
          <h1 className="text-3xl md:text-5xl font-black uppercase tracking-tighter text-white">
            Mis <span className="text-[#F2C777]">Pedidos</span>
          </h1>
          <p className="text-white/60 text-xs md:text-sm mt-1">
            Consulta el historial y seguimiento de tus órdenes en POP Perote.
          </p>
        </div>

        {!session ? (
          <div className="bg-[#1C1C1C] border border-white/10 rounded-3xl p-10 text-center space-y-4">
            <span className="material-symbols-outlined text-[#F2C777] text-5xl">lock</span>
            <p className="text-white font-bold">Inicia sesión para ver tu historial de pedidos</p>
            <Link
              href="/login"
              className="inline-block bg-[#D96725] hover:bg-[#F2C777] hover:text-[#0D0D0D] text-white font-black uppercase tracking-widest text-xs px-8 py-3.5 rounded-xl transition-all"
            >
              Iniciar Sesión
            </Link>
          </div>
        ) : loading ? (
          <div className="text-center py-20 space-y-4">
            <div className="w-12 h-12 border-4 border-[#D96725] border-t-transparent rounded-full animate-spin mx-auto" />
            <p className="text-xs font-black uppercase tracking-widest text-white/60">Cargando tus pedidos...</p>
          </div>
        ) : errorMsg ? (
          <div className="bg-red-500/10 border border-red-500/30 p-6 rounded-3xl text-red-400 text-xs font-bold text-center">
            {errorMsg}
          </div>
        ) : pedidos.length === 0 ? (
          <div className="bg-[#1C1C1C] border border-white/10 rounded-3xl p-12 text-center space-y-4">
            <span className="material-symbols-outlined text-white/30 text-6xl">receipt_long</span>
            <p className="text-white/60 font-bold">Aún no tienes pedidos registrados</p>
            <Link
              href="/menu"
              className="inline-block bg-[#D96725] hover:bg-[#F2C777] hover:text-[#0D0D0D] text-white font-black uppercase tracking-widest text-xs px-8 py-3.5 rounded-xl transition-all"
            >
              Ir al Menú
            </Link>
          </div>
        ) : (
          <div className="space-y-4">
            {pedidos.map((pedido) => (
              <div
                key={pedido.id || pedido.folio}
                className="bg-[#1C1C1C] border border-white/10 rounded-3xl p-6 flex flex-col md:flex-row items-start md:items-center justify-between gap-4 hover:border-[#F2C777]/30 transition-colors"
              >
                <div className="space-y-1">
                  <div className="flex items-center gap-3">
                    <span className="text-lg font-black text-[#F2C777]">#{pedido.folio}</span>
                    <span className="bg-[#D96725]/20 text-[#D96725] text-[10px] font-black uppercase px-3 py-1 rounded-full">
                      {pedido.estado_label || pedido.estado}
                    </span>
                  </div>
                  <p className="text-xs text-white/50">
                    {new Date(pedido.created_at).toLocaleString("es-MX")} • <span className="uppercase">{pedido.tipo_entrega}</span>
                  </p>
                  <p className="text-xs font-black text-white">
                    Total: ${Number(pedido.total).toFixed(2)} MXN
                  </p>
                </div>

                {pedido.estado !== "cancelado" && (
                  <Link
                    href={`/pedido/${pedido.folio}/recibo`}
                    className="text-[#F2C777] hover:underline font-black uppercase tracking-widest text-xs flex items-center gap-2 whitespace-nowrap"
                  >
                    <span className="material-symbols-outlined text-sm">receipt_long</span>
                    {pedido.estado === "entregado" ? "Ticket y factura" : "Ticket"}
                  </Link>
                )}

                <Link
                  href={`/pedido/${pedido.folio}`}
                  className="bg-white/10 hover:bg-[#D96725] text-white font-black uppercase tracking-widest text-xs px-6 py-3 rounded-xl transition-all flex items-center gap-2 whitespace-nowrap"
                >
                  <span>Ver Seguimiento</span>
                  <span className="material-symbols-outlined text-sm">arrow_forward</span>
                </Link>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}
