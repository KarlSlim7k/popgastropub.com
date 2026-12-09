"use client";

import { useAuth } from "@/lib/auth-provider";
import { fetchWithAuth, openAuthenticatedFile } from "@/lib/api";
import { useLiveSync } from "@/lib/useLiveSync";
import { useEffect, useState } from "react";

interface Factura {
  id: number;
  rfc: string;
  razon_social: string;
  estado: string;
  created_at: string;
  ticket_path?: string;
  email?: string;
}

interface FacturasResponse {
  data: Factura[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

const STATUS_MAP: Record<string, { label: string; color: string }> = {
  recibida: { label: "Recibida", color: "bg-pop-gold/10 text-pop-gold border-pop-gold/20" },
  en_proceso: { label: "En Proceso", color: "bg-blue-500/10 text-blue-400 border-blue-500/20" },
  enviada_contadores: { label: "Enviada a Contadores", color: "bg-purple-500/10 text-purple-400 border-purple-500/20" },
  completada: { label: "Completada", color: "bg-green-500/10 text-green-500 border-green-500/20" },
  rechazada: { label: "Rechazada", color: "bg-red-500/10 text-red-500 border-red-500/20" },
};

export default function MisFacturasPage() {
  const { session } = useAuth();
  const token = session?.token || "";

  const [facturas, setFacturas] = useState<Factura[]>([]);
  const [loading, setLoading] = useState(true);
  const [loadingMore, setLoadingMore] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);

  useLiveSync(() => {
    async function fetchFacturas() {
      try {
        const data = await fetchWithAuth<FacturasResponse>("/facturas?page=1", token);
        const primera = data?.data ?? [];
        // Si ya se cargaron más páginas, solo se refresca la primera sin perder el resto.
        setFacturas((prev) => {
          const ids = new Set(primera.map((f) => f.id));
          return [...primera, ...prev.filter((f) => !ids.has(f.id) && prev.indexOf(f) >= primera.length)];
        });
        setLastPage((lp) => Math.max(lp, data?.meta?.last_page ?? 1));
        setError(null);
      } catch (err: any) {
        setError(err?.message || "Error al cargar facturas");
      } finally {
        setLoading(false);
      }
    }

    return fetchFacturas();
  }, { enabled: !!token, intervalMs: 10000 });

  const loadMore = async () => {
    if (!token || page >= lastPage) return;
    try {
      setLoadingMore(true);
      const nextPage = page + 1;
      const data = await fetchWithAuth<FacturasResponse>(`/facturas?page=${nextPage}`, token);
      setFacturas((prev) => [...prev, ...(data?.data ?? [])]);
      setPage(data?.meta?.current_page ?? nextPage);
      setLastPage(data?.meta?.last_page ?? lastPage);
    } catch (err: any) {
      setError(err?.message || "Error al cargar más facturas");
    } finally {
      setLoadingMore(false);
    }
  };

  const formatDate = (dateStr: string) => {
    const d = new Date(dateStr);
    return d.toLocaleDateString("es-MX", { day: "numeric", month: "short", year: "numeric" });
  };

  const viewTicket = async (id: number) => {
    if (!token) return;
    try {
      await openAuthenticatedFile(`/facturas/${id}/ticket`, token);
    } catch (err: any) {
      setError(err?.message || "No se pudo abrir el ticket");
    }
  };

  return (
    <main className="pt-24 lg:pt-32 p-4 lg:p-12 max-w-7xl mx-auto space-y-12">
      {/* Header */}
      <header className="flex flex-col lg:flex-row justify-between items-start lg:items-end gap-6">
        <div>
          <h1 className="text-4xl lg:text-7xl font-black tracking-tighter text-white font-epilogue uppercase leading-none">
            Mis Facturas
          </h1>
          <p className="text-pop-orange mt-2 text-xs font-bold uppercase tracking-[0.3em]">
            Solicitudes de Facturación · POP Perote
          </p>
        </div>
        <a href="/facturacion" className="w-full lg:w-auto px-8 py-4 bg-pop-gold text-pop-black font-black uppercase text-[10px] tracking-widest rounded-xl hover:bg-pop-lightGold shadow-lg transition-all text-center">
          Solicitar Nueva Factura
        </a>
      </header>

      {/* Main Content */}
      <div className="grid grid-cols-1 gap-10">
        
        {/* List of Invoices */}
        <div className="space-y-6">
           <h2 className="text-xs font-black text-gray-500 uppercase tracking-widest px-1">Historial de Solicitudes</h2>
           
           {loading ? (
             <div className="bg-pop-cardGreen p-8 rounded-2xl border border-white/5 text-center">
                <div className="w-6 h-6 border-2 border-pop-gold border-t-transparent rounded-full animate-spin mx-auto" />
                <p className="text-xs text-gray-500 mt-4 font-bold uppercase tracking-widest">Cargando facturas...</p>
             </div>
           ) : error ? (
             <div className="bg-pop-cardGreen p-8 rounded-2xl border border-white/5 text-center">
                <span className="material-symbols-outlined text-red-500 text-3xl mb-2">error</span>
                <p className="text-xs text-red-400 font-bold uppercase tracking-widest">{error}</p>
             </div>
           ) : facturas.length === 0 ? (
             <div className="bg-pop-cardGreen p-12 rounded-2xl border border-white/5 text-center">
                <span className="material-symbols-outlined text-gray-600 text-5xl mb-4">receipt_long</span>
                <p className="text-xs font-bold text-gray-500 uppercase tracking-widest leading-relaxed">Aún no has solicitado ninguna factura.<br/>Haz clic en "Solicitar Nueva Factura" para comenzar.</p>
             </div>
           ) : (
             <div className="space-y-4">
                {facturas.map((inv) => (
                  <article key={inv.id} className="bg-pop-cardGreen p-6 rounded-2xl border border-white/5 hover:border-pop-gold/10 transition-all flex flex-col md:flex-row md:items-center justify-between gap-6">
                     <div className="flex items-start gap-5">
                        <div className="w-12 h-12 rounded-xl bg-white/5 flex items-center justify-center text-gray-500">
                           <span className="material-symbols-outlined text-2xl">receipt_long</span>
                        </div>
                        <div>
                           <div className="flex items-center gap-3">
                              <span className="text-sm font-black text-white uppercase">F-{String(inv.id).padStart(4, '0')}</span>
                              <span className={`px-2 py-0.5 rounded-full text-[8px] font-black uppercase tracking-widest border ${STATUS_MAP[inv.estado]?.color || STATUS_MAP.recibida.color}`}>
                                 {STATUS_MAP[inv.estado]?.label || inv.estado}
                              </span>
                           </div>
                           <p className="text-xs text-gray-400 mt-1 font-bold">{inv.razon_social}</p>
                           <p className="text-[10px] text-gray-600 mt-1 uppercase font-black">RFC: {inv.rfc} · {formatDate(inv.created_at)}</p>
                        </div>
                     </div>

                     <div className="flex items-center justify-between md:justify-end gap-8 pt-4 md:pt-0 border-t md:border-none border-white/5">
                        {inv.ticket_path && (
                          <button
                            onClick={() => viewTicket(inv.id)}
                            className="text-pop-gold text-xs font-black uppercase tracking-widest hover:text-white transition-colors flex items-center gap-1"
                          >
                            <span className="material-symbols-outlined text-sm">image</span> Ver Ticket
                          </button>
                        )}
                     </div>
                  </article>
                ))}
                {page < lastPage && (
                  <button onClick={loadMore} disabled={loadingMore} className="w-full py-4 bg-white/5 border border-white/5 rounded-2xl text-[10px] font-black text-gray-400 uppercase tracking-widest hover:text-pop-gold hover:border-pop-gold/20 transition-all disabled:opacity-50">
                    {loadingMore ? "Cargando..." : "Ver más"}
                  </button>
                )}
             </div>
           )}
        </div>

      </div>
    </main>
  );
}
