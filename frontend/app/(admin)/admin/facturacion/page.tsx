"use client";

import { useCallback, useState, useEffect } from "react";
import { toast } from "sonner";
import { downloadAuthenticatedFile, fetchWithAuth, openAuthenticatedFile } from "@/lib/api";
import { getAuthSession } from "@/lib/auth-session";
import { Pagination } from "@/components/ui/Pagination";

interface Factura {
  id: number;
  rfc: string;
  razon_social: string;
  regimen_fiscal?: string;
  codigo_postal?: string;
  uso_cfdi?: string;
  email?: string;
  created_at: string;
  estado: "recibida" | "en_proceso" | "enviada_contadores" | "completada" | "rechazada";
  ticket_path?: string;
  contadores_email_enviado_at?: string | null;
  contadores_email_intentos?: number;
  contadores_email_ultimo_intento_at?: string | null;
  contadores_email_siguiente_intento_at?: string | null;
  contadores_email_error?: string | null;
  user?: { name: string; email: string };
}

export default function AdminFacturacionPage() {
  const [selectedStatus, setSelectedStatus] = useState("todos");
  const [requests, setRequests] = useState<Factura[]>([]);
  const [loading, setLoading] = useState(true);
  const [detailItem, setDetailItem] = useState<Factura | null>(null);
  const [statusLog, setStatusLog] = useState<{ id: number; from_status: string; to_status: string; nota?: string; created_at: string; user?: { name: string } }[]>([]);
  const [dateFrom, setDateFrom] = useState("");
  const [dateTo, setDateTo] = useState("");
  const [page, setPage] = useState(1);
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, total: 0 });
  const detailItemId = detailItem?.id;

  const fetchFacturas = useCallback(async (p: number, silent = false) => {
    const session = getAuthSession();
    if (!session) return;
    if (!silent) setLoading(true);
    try {
      const params = new URLSearchParams({ page: String(p), per_page: "20" });
      if (dateFrom) params.append("from", dateFrom);
      if (dateTo) params.append("to", dateTo);
      if (selectedStatus !== "todos") params.append("estado", selectedStatus);
      const data = await fetchWithAuth<any>(`/admin/facturas?${params}`, session.token);
      setRequests(Array.isArray(data) ? data : data.data ?? []);
      if (data.meta) setMeta(data.meta);
    } catch {
      // error
    } finally {
      if (!silent) setLoading(false);
    }
  }, [dateFrom, dateTo, selectedStatus]);

  useEffect(() => { setPage(1); }, [dateFrom, dateTo, selectedStatus]);
  useEffect(() => { fetchFacturas(page); }, [fetchFacturas, page]);
  useEffect(() => {
    const timer = window.setInterval(() => {
      if (document.visibilityState === "visible") fetchFacturas(page, true);
    }, 60_000);
    return () => window.clearInterval(timer);
  }, [fetchFacturas, page]);

  useEffect(() => {
    if (!detailItemId) { setStatusLog([]); return; }
    const session = getAuthSession();
    if (!session) return;
    fetchWithAuth<any[]>(`/admin/facturas/${detailItemId}/log`, session.token)
      .then(setStatusLog)
      .catch(() => {});
  }, [detailItemId]);

  const updateStatus = async (id: number, newStatus: string) => {
    const session = getAuthSession();
    if (!session) return;
    try {
      await fetchWithAuth(`/admin/facturas/${id}/status`, session.token, {
        method: "PATCH",
        body: JSON.stringify({ status: newStatus }),
      });
      setRequests((prev) => prev.map((r) => (r.id === id ? { ...r, estado: newStatus as Factura["estado"] } : r)));
    } catch {
      toast.error("Error al actualizar estado");
    }
  };

  const statusBadge = (status: string) => {
    const map: Record<string, string> = {
      recibida: "bg-blue-500/10 text-blue-400 border-blue-500/20",
      en_proceso: "bg-pop-gold/10 text-pop-gold border-pop-gold/20",
      enviada_contadores: "bg-purple-500/10 text-purple-400 border-purple-500/20",
      completada: "bg-green-500/10 text-green-400 border-green-500/20",
      rechazada: "bg-red-500/10 text-red-500 border-red-500/20",
    };
    return map[status] || "bg-gray-500/10 text-gray-400 border-gray-500/20";
  };

  const statusLabel = (status: string) => {
    const map: Record<string, string> = {
      recibida: "Recibida",
      en_proceso: "En Proceso",
      enviada_contadores: "Enviada Contadores",
      completada: "Completada",
      rechazada: "Rechazada",
    };
    return map[status] || status;
  };

  const filteredRequests = requests; // Filtering is now server-side

  const pendientes = requests.filter((r) => r.estado === "recibida" || r.estado === "en_proceso").length;
  const completadas = requests.filter((r) => r.estado === "completada").length;
  const rechazadas = requests.filter((r) => r.estado === "rechazada").length;

  const viewTicket = async (id: number) => {
    const session = getAuthSession();
    if (!session) return;
    try {
      await openAuthenticatedFile(`/admin/facturas/${id}/ticket`, session.token);
    } catch {
      toast.error("No se pudo abrir el ticket");
    }
  };

  const downloadTicket = async (id: number, path?: string) => {
    const session = getAuthSession();
    if (!session || !path) return;
    try {
      await downloadAuthenticatedFile(`/admin/facturas/${id}/ticket?download=1`, session.token, path.split("/").pop() || "ticket");
    } catch {
      toast.error("No se pudo descargar el ticket");
    }
  };

  const retryAccountantEmail = async (id: number) => {
    const session = getAuthSession();
    if (!session) return;
    try {
      const response = await fetchWithAuth<{ factura: Factura; message: string }>(`/admin/facturas/${id}/retry-accountant-email`, session.token, { method: "POST" });
      setRequests((current) => current.map((factura) => factura.id === id ? response.factura : factura));
      setDetailItem((current) => current?.id === id ? response.factura : current);
      toast(response.message);
    } catch {
      toast.error("No se pudo reenviar el correo a contadores");
    }
  };

  const accountantEmailLabel = (factura: Factura) => {
    if (factura.contadores_email_enviado_at) return "Correo entregado";
    if (factura.contadores_email_error) return "Correo en reintento";
    return "Correo pendiente";
  };

  return (
    <main className="pt-24 lg:pt-20 p-4 lg:p-10 min-h-screen bg-pop-black">
      <header className="mb-10 flex flex-col sm:flex-row justify-between items-start sm:items-end gap-6">
        <div>
          <h1 className="text-4xl lg:text-7xl font-black tracking-tighter text-white font-epilogue uppercase leading-none">
            Facturación
          </h1>
          <p className="text-pop-orange mt-2 text-xs font-bold uppercase tracking-[0.3em]">
            Control Fiscal Interno
          </p>
          <p className="text-gray-500 mt-2 text-[10px] font-bold uppercase tracking-widest">Actualización automática cada 60 segundos</p>
        </div>
      </header>

      <section className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-10">
        <article className="bg-pop-cardGreen p-6 rounded-2xl border border-white/5 border-l-4 border-pop-gold">
          <p className="text-[9px] text-gray-500 font-bold uppercase tracking-widest mb-1">Total Solicitudes</p>
          <p className="text-3xl font-black text-white font-epilogue tracking-tighter">{requests.length}</p>
          <p className="text-[9px] text-pop-gold font-bold uppercase mt-2">Este mes</p>
        </article>
        <article className="bg-pop-cardGreen p-6 rounded-2xl border border-white/5 border-l-4 border-pop-orange">
          <p className="text-[9px] text-gray-500 font-bold uppercase tracking-widest mb-1">Pendientes</p>
          <p className="text-3xl font-black text-white font-epilogue tracking-tighter">{pendientes}</p>
          <p className="text-[9px] text-pop-orange font-bold uppercase mt-2">Acción Requerida</p>
        </article>
        <article className="bg-pop-cardGreen p-6 rounded-2xl border border-white/5 border-l-4 border-green-500">
          <p className="text-[9px] text-gray-500 font-bold uppercase tracking-widest mb-1">Completadas</p>
          <p className="text-3xl font-black text-white font-epilogue tracking-tighter">{completadas}</p>
          <p className="text-[9px] text-green-500 font-bold uppercase mt-2">Procesadas</p>
        </article>
        <article className="bg-pop-cardGreen p-6 rounded-2xl border border-white/5 border-l-4 border-red-500">
          <p className="text-[9px] text-gray-500 font-bold uppercase tracking-widest mb-1">Rechazadas</p>
          <p className="text-3xl font-black text-white font-epilogue tracking-tighter">{rechazadas}</p>
          <p className="text-[9px] text-red-500 font-bold uppercase mt-2">Revisión Urgente</p>
        </article>
      </section>

      {/* Filters */}
      <div className="flex flex-col lg:flex-row gap-4 mb-6">
        <div className="flex flex-wrap gap-2 flex-1">
          {["todos", "recibida", "en_proceso", "enviada_contadores", "completada", "rechazada"].map((s) => (
            <button
              key={s}
              onClick={() => setSelectedStatus(s)}
              className={`px-4 py-2 text-xs font-bold uppercase tracking-wider rounded-lg transition-all ${
                selectedStatus === s ? "bg-pop-gold text-pop-black" : "bg-gray-800/50 text-gray-400 hover:text-white hover:bg-gray-700/50"
              }`}
            >
              {s === "todos" ? "Todos" : s.replace(/_/g, " ")}
            </button>
          ))}
        </div>
        <div className="flex gap-2 items-center">
          <input
            type="date"
            value={dateFrom}
            onChange={(e) => setDateFrom(e.target.value)}
            className="bg-pop-black border border-white/10 rounded-lg px-3 py-2 text-xs text-white focus:border-pop-gold outline-none"
          />
          <span className="text-gray-500 text-xs">—</span>
          <input
            type="date"
            value={dateTo}
            onChange={(e) => setDateTo(e.target.value)}
            className="bg-pop-black border border-white/10 rounded-lg px-3 py-2 text-xs text-white focus:border-pop-gold outline-none"
          />
          {(dateFrom || dateTo) && (
            <button
              onClick={() => { setDateFrom(""); setDateTo(""); }}
              className="text-[9px] text-pop-orange font-bold uppercase hover:text-white"
            >
              Limpiar
            </button>
          )}
        </div>
      </div>

      <section className="bg-pop-cardGreen rounded-3xl border border-white/5 overflow-hidden mb-10">
        <header className="p-6 lg:p-8 border-b border-white/5 flex justify-between items-center">
          <h2 className="text-xl font-black text-white uppercase font-epilogue tracking-tighter">Solicitudes Recientes</h2>
        </header>

        <div className="overflow-x-auto">
          <table className="hidden lg:table w-full text-left">
            <thead className="bg-white/[0.01] text-[10px] font-black uppercase text-gray-500 tracking-widest border-b border-white/5">
              <tr>
                <th className="py-5 px-8">Folio</th>
                <th className="py-5 px-4">Cliente / RFC</th>
                <th className="py-5 px-4">Estado</th>
                <th className="py-5 px-4">Fecha</th>
                <th className="py-5 px-4">Ticket</th>
                <th className="py-5 px-8 text-right">Acciones</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-white/5">
              {filteredRequests.map((r) => (
                <tr key={r.id} className="hover:bg-white/[0.01] transition-all group">
                  <td className="py-6 px-8 text-sm font-black text-pop-gold">F-{String(r.id).padStart(4, "0")}</td>
                  <td className="py-6 px-4">
                    <p className="text-sm font-bold text-white">{r.razon_social}</p>
                    <p className="text-[10px] text-gray-500 uppercase font-black tabular-nums">{r.rfc}</p>
                    {r.email && <p className="text-[10px] text-gray-600 mt-0.5">{r.email}</p>}
                    <p className={`text-[9px] font-black uppercase mt-1 ${r.contadores_email_enviado_at ? "text-green-400" : "text-pop-orange"}`}>{accountantEmailLabel(r)}</p>
                  </td>
                  <td className="py-6 px-4">
                    <select
                      value={r.estado}
                      onChange={(e) => updateStatus(r.id, e.target.value)}
                      className={`bg-transparent border rounded-full px-3 py-1 text-[9px] font-black uppercase tracking-widest border-current cursor-pointer outline-none ${statusBadge(r.estado)}`}
                    >
                      <option value="recibida" className="bg-pop-black text-blue-400">Recibida</option>
                      <option value="en_proceso" className="bg-pop-black text-pop-gold">En Proceso</option>
                      <option value="enviada_contadores" className="bg-pop-black text-purple-400">Enviada Contadores</option>
                      <option value="completada" className="bg-pop-black text-green-400">Completada</option>
                      <option value="rechazada" className="bg-pop-black text-red-500">Rechazada</option>
                    </select>
                  </td>
                  <td className="py-6 px-4 text-xs text-gray-400 tabular-nums">
                    {new Date(r.created_at).toLocaleDateString("es-MX")}
                  </td>
                  <td className="py-6 px-4">
                    {r.ticket_path ? (
                      <div className="flex gap-1">
                        <button
                          onClick={() => viewTicket(r.id)}
                          className="p-2 text-pop-gold hover:text-white transition-colors"
                          title="Ver ticket"
                        >
                          <span className="material-symbols-outlined text-sm">image</span>
                        </button>
                        <button
                          onClick={() => downloadTicket(r.id, r.ticket_path)}
                          className="p-2 text-gray-400 hover:text-white transition-colors"
                          title="Descargar ticket"
                        >
                          <span className="material-symbols-outlined text-sm">download</span>
                        </button>
                      </div>
                    ) : (
                      <span className="text-gray-600 material-symbols-outlined text-sm">hide_image</span>
                    )}
                  </td>
                  <td className="py-6 px-8 text-right">
                    <button
                      onClick={() => setDetailItem(r)}
                      className="p-2 bg-white/5 rounded-lg text-gray-400 hover:text-white transition-all"
                      title="Ver detalle"
                    >
                      <span className="material-symbols-outlined text-sm">visibility</span>
                    </button>
                  </td>
                </tr>
              ))}
              {filteredRequests.length === 0 && !loading && (
                <tr>
                  <td colSpan={6} className="py-10 text-center text-gray-500 text-xs uppercase tracking-widest">
                    Sin solicitudes
                  </td>
                </tr>
              )}
            </tbody>
          </table>

          {/* Mobile cards */}
          <div className="lg:hidden divide-y divide-white/5">
            {filteredRequests.map((r) => (
              <article key={r.id} className="p-6 space-y-4 hover:bg-white/[0.01] transition-all">
                <div className="flex justify-between items-start">
                  <span className="text-sm font-black text-pop-gold">F-{String(r.id).padStart(4, "0")}</span>
                  <select
                    value={r.estado}
                    onChange={(e) => updateStatus(r.id, e.target.value)}
                    className={`bg-transparent border rounded-full px-3 py-1 text-[9px] font-black uppercase tracking-widest border-current cursor-pointer outline-none ${statusBadge(r.estado)}`}
                  >
                    <option value="recibida" className="bg-pop-black text-blue-400">Recibida</option>
                    <option value="en_proceso" className="bg-pop-black text-pop-gold">En Proceso</option>
                    <option value="enviada_contadores" className="bg-pop-black text-purple-400">Enviada Contadores</option>
                    <option value="completada" className="bg-pop-black text-green-400">Completada</option>
                    <option value="rechazada" className="bg-pop-black text-red-500">Rechazada</option>
                  </select>
                </div>
                <div>
                  <p className="text-base font-black text-white leading-tight">{r.razon_social}</p>
                  <p className="text-[10px] text-gray-500 uppercase font-black tabular-nums mt-1">{r.rfc}</p>
                  {r.email && <p className="text-[10px] text-gray-600 mt-0.5">{r.email}</p>}
                  <p className={`text-[9px] font-black uppercase mt-1 ${r.contadores_email_enviado_at ? "text-green-400" : "text-pop-orange"}`}>{accountantEmailLabel(r)}</p>
                </div>
                <div className="flex justify-between items-end pt-2">
                  <div>
                    <p className="text-[9px] text-gray-500 font-black uppercase tracking-widest mb-1">Solicitud</p>
                    <p className="text-xl font-black text-white font-mono">{new Date(r.created_at).toLocaleDateString("es-MX")}</p>
                  </div>
                  <div className="flex gap-2">
                    {r.ticket_path && (
                      <button
                        onClick={() => downloadTicket(r.id, r.ticket_path)}
                        className="px-4 py-3 bg-white/5 border border-white/10 rounded-xl text-pop-gold font-black text-[10px] uppercase tracking-widest flex items-center gap-2"
                      >
                        <span className="material-symbols-outlined text-sm">download</span> Ticket
                      </button>
                    )}
                    <button
                      onClick={() => setDetailItem(r)}
                      className="px-4 py-3 bg-white/5 border border-white/10 rounded-xl text-gray-300 font-black text-[10px] uppercase tracking-widest"
                    >
                      Ver Detalle
                    </button>
                  </div>
                </div>
              </article>
            ))}
            {filteredRequests.length === 0 && !loading && (
              <div className="py-10 text-center text-gray-500 text-xs uppercase tracking-widest">Sin solicitudes</div>
            )}
          </div>
        </div>
        <div className="p-6">
          <Pagination currentPage={meta.current_page} lastPage={meta.last_page} total={meta.total} onPageChange={setPage} />
        </div>
      </section>

      {/* Detail Modal */}
      {detailItem && (
        <div className="modal-root modal-sheet fixed inset-0 z-[90] flex items-end md:items-center justify-center">
          <div className="absolute inset-0 bg-pop-black/90 backdrop-blur-xl" onClick={() => setDetailItem(null)} />
          <div className="relative bg-pop-cardGreen border-t md:border border-white/10 w-full max-w-lg pb-[env(safe-area-inset-bottom)] flex flex-col max-h-full rounded-t-3xl md:rounded-3xl overflow-hidden shadow-2xl animate-in slide-in-from-bottom duration-300">
            <header className="p-4 desk:p-6 shrink-0 border-b border-white/5 flex justify-between items-center">
              <div>
                <h2 className="text-xl font-black uppercase font-epilogue tracking-tighter text-white">
                  F-{String(detailItem.id).padStart(4, "0")}
                </h2>
                <p className="text-[10px] text-pop-orange font-bold uppercase tracking-widest mt-1">Detalle de Solicitud</p>
              </div>
              <button
                onClick={() => setDetailItem(null)}
                aria-label="Cerrar"
                className="modal-close w-10 h-10 flex items-center justify-center bg-white/5 rounded-full text-gray-500"
              >
                <span className="material-symbols-outlined">close</span>
              </button>
            </header>

            <div className="p-4 desk:p-6 space-y-5 min-h-0 overflow-y-auto overscroll-contain desk:max-h-[70vh] no-scrollbar [overflow-wrap:anywhere] desk:[overflow-wrap:normal]">
              <div className="grid grid-cols-2 gap-4">
                <div>
                  <p className="text-[9px] text-gray-500 font-bold uppercase tracking-widest mb-1">Razón Social</p>
                  <p className="text-sm font-bold text-white">{detailItem.razon_social}</p>
                </div>
                <div>
                  <p className="text-[9px] text-gray-500 font-bold uppercase tracking-widest mb-1">RFC</p>
                  <p className="text-sm font-bold text-white font-mono">{detailItem.rfc}</p>
                </div>
              </div>

              <div className="grid grid-cols-2 gap-4">
                <div>
                  <p className="text-[9px] text-gray-500 font-bold uppercase tracking-widest mb-1">Régimen Fiscal</p>
                  <p className="text-sm text-white">{detailItem.regimen_fiscal || "—"}</p>
                </div>
                <div>
                  <p className="text-[9px] text-gray-500 font-bold uppercase tracking-widest mb-1">Código Postal</p>
                  <p className="text-sm text-white font-mono">{detailItem.codigo_postal || "—"}</p>
                </div>
              </div>

              <div className="grid grid-cols-2 gap-4">
                <div>
                  <p className="text-[9px] text-gray-500 font-bold uppercase tracking-widest mb-1">Uso CFDI</p>
                  <p className="text-sm text-white">{detailItem.uso_cfdi || "—"}</p>
                </div>
                <div>
                  <p className="text-[9px] text-gray-500 font-bold uppercase tracking-widest mb-1">Email</p>
                  <p className="text-sm text-white">{detailItem.email || "—"}</p>
                </div>
              </div>

              <div className="grid grid-cols-2 gap-4">
                <div>
                  <p className="text-[9px] text-gray-500 font-bold uppercase tracking-widest mb-1">Estado</p>
                  <span className={`inline-block border rounded-full px-3 py-1 text-[9px] font-black uppercase tracking-widest ${statusBadge(detailItem.estado)}`}>
                    {statusLabel(detailItem.estado)}
                  </span>
                </div>
                <div>
                  <p className="text-[9px] text-gray-500 font-bold uppercase tracking-widest mb-1">Fecha Solicitud</p>
                  <p className="text-sm text-white font-mono">{new Date(detailItem.created_at).toLocaleString("es-MX")}</p>
                </div>
              </div>

              {detailItem.user && (
                <div className="bg-white/[0.02] border border-white/5 rounded-xl p-4">
                  <p className="text-[9px] text-gray-500 font-bold uppercase tracking-widest mb-2">Usuario Solicitante</p>
                  <p className="text-sm font-bold text-white">{detailItem.user.name}</p>
                  <p className="text-[10px] text-gray-400">{detailItem.user.email}</p>
                </div>
              )}

              <div className={`rounded-xl border p-4 ${detailItem.contadores_email_enviado_at ? "bg-green-500/5 border-green-500/20" : "bg-pop-orange/5 border-pop-orange/20"}`}>
                <p className="text-[9px] text-gray-500 font-bold uppercase tracking-widest mb-2">Entrega a Contadores</p>
                <p className={`text-sm font-black uppercase ${detailItem.contadores_email_enviado_at ? "text-green-400" : "text-pop-orange"}`}>
                  {accountantEmailLabel(detailItem)}
                </p>
                <p className="text-[10px] text-gray-400 mt-1">Intentos: {detailItem.contadores_email_intentos || 0}</p>
                {detailItem.contadores_email_error && <p className="text-[10px] text-red-400 mt-2 break-words">{detailItem.contadores_email_error}</p>}
                {!detailItem.contadores_email_enviado_at && (
                  <button
                    onClick={() => retryAccountantEmail(detailItem.id)}
                    className="mt-3 px-4 py-2 bg-pop-orange/10 border border-pop-orange/20 rounded-lg text-pop-orange font-black text-[10px] uppercase tracking-widest"
                  >
                    Reenviar Ahora
                  </button>
                )}
              </div>

              {detailItem.ticket_path && (
                <div className="flex gap-3">
                  <button
                    onClick={() => viewTicket(detailItem.id)}
                    className="flex-1 py-3 bg-white/5 border border-white/10 rounded-xl text-pop-gold font-black text-[10px] uppercase tracking-widest flex items-center justify-center gap-2"
                  >
                    <span className="material-symbols-outlined text-sm">image</span> Ver Ticket
                  </button>
                  <button
                    onClick={() => downloadTicket(detailItem.id, detailItem.ticket_path)}
                    className="flex-1 py-3 bg-pop-gold/10 border border-pop-gold/20 rounded-xl text-pop-gold font-black text-[10px] uppercase tracking-widest flex items-center justify-center gap-2"
                  >
                    <span className="material-symbols-outlined text-sm">download</span> Descargar
                  </button>
                </div>
              )}

              {/* Status Log */}
              {statusLog.length > 0 && (
                <div className="border-t border-white/5 pt-4">
                  <p className="text-[9px] text-gray-500 font-bold uppercase tracking-widest mb-3">Historial de Estados</p>
                  <div className="space-y-2">
                    {statusLog.map((log) => (
                      <div key={log.id} className="flex flex-wrap desk:flex-nowrap items-center gap-x-3 text-xs">
                        <span className="text-gray-500 font-mono text-[9px] w-28 flex-shrink-0">{new Date(log.created_at).toLocaleString("es-MX", { day: "2-digit", month: "short", hour: "2-digit", minute: "2-digit" })}</span>
                        <span className="text-gray-400">{log.from_status}</span>
                        <span className="material-symbols-outlined text-gray-600 text-sm">arrow_forward</span>
                        <span className="text-pop-gold font-bold">{log.to_status}</span>
                        {log.user && <span className="text-gray-600 text-[9px]">por {log.user.name}</span>}
                      </div>
                    ))}
                  </div>
                </div>
              )}
            </div>
          </div>
        </div>
      )}
    </main>
  );
}
