"use client";

import React, { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import { fetchWithAuth } from "@/lib/api";
import { useAuth } from "@/lib/auth-provider";
import { formatMxn, puedeCobrar } from "@/lib/cobro";
import { CobroBadge } from "./CobroBadge";

interface PedidoLista {
  id: number;
  folio: string;
  estado: string;
  estado_pago?: string;
  cliente_nombre?: string;
  mesa?: { id: number; nombre: string } | null;
  total: number;
  saldo?: number;
  cobrado_at?: string | null;
}

/** Pedidos con saldo por cobrar, con acceso directo a la pantalla de cobro. */
export function PorCobrarLista() {
  const { session } = useAuth();
  const token = session?.token ?? "";
  const [pedidos, setPedidos] = useState<PedidoLista[]>([]);
  const [activo, setActivo] = useState(false);

  const cargar = useCallback(async () => {
    if (!token) return;
    try {
      const res = await fetchWithAuth<{ data: PedidoLista[]; cobro_oficina?: boolean }>("/staff/pedidos?bucket=todos&per_page=50", token);
      setActivo(!!res.cobro_oficina);
      setPedidos((res.data ?? []).filter((p) => p.estado !== "cancelado" && !p.cobrado_at));
    } catch {
      // El siguiente ciclo reintenta.
    }
  }, [token]);

  useEffect(() => {
    cargar();
    const id = setInterval(() => document.visibilityState === "visible" && cargar(), 8000);
    return () => clearInterval(id);
  }, [cargar]);

  if (!activo || !puedeCobrar(session?.user?.role)) return null;

  return (
    <section aria-label="Pedidos por cobrar" className="w-full max-w-md space-y-3 text-left">
      <h2 className="text-sm font-black uppercase tracking-widest text-[#F2C894]">Por cobrar ({pedidos.length})</h2>
      {pedidos.length === 0 && <p className="text-[#F2C894]">No hay pedidos pendientes de cobro.</p>}
      {pedidos.map((p) => (
        <div key={p.id} className="flex items-center justify-between gap-3 rounded-xl border border-[#732817] p-3">
          <div className="space-y-1">
            <p className="font-bold text-[#F2C777]">
              #{p.folio} · {p.mesa?.nombre ?? p.cliente_nombre ?? "Cliente"}
            </p>
            <CobroBadge cobradoAt={p.cobrado_at} estadoPago={p.estado_pago} />
            <p className="font-mono text-sm text-[#F2C894]">Saldo {formatMxn(p.saldo ?? p.total)}</p>
          </div>
          <Link
            href={`/oficina/cobro/${p.id}`}
            className="flex min-h-12 items-center rounded-xl bg-[#F2C777] px-6 text-sm font-black uppercase tracking-widest text-[#0D0D0D]"
          >
            Cobrar
          </Link>
        </div>
      ))}
    </section>
  );
}
