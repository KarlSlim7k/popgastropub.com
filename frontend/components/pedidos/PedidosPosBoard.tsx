"use client";

import React, { useState, useEffect, useCallback, useRef } from "react";
import { toast } from "sonner";
import { fetchAPI, fetchWithAuth, openAuthenticatedFile } from "@/lib/api";
import { useAuth } from "@/lib/auth-provider";
import { normalizeRole } from "@/lib/auth-session";
import { CANAL_LABELS } from "@/lib/canales";
import { puedeCobrar } from "@/lib/cobro";
import { CobroBadge } from "@/components/cobro/CobroBadge";
import Link from "next/link";
import { useOrderSoundAlert } from "./useOrderSoundAlert";
import { ThermalTicket, ThermalOrder } from "./ThermalTicket";
import { KioskPrintHelpModal } from "./KioskPrintHelpModal";
import { BotonesComanda, useComandas, type ComandaDatos, type ComandaEstado } from "./comandas";
import { BotonHojaSoftrestaurant } from "./HojaSoftrestaurant";

interface Pedido extends ThermalOrder {
  estado:
    | "pendiente"
    | "confirmado"
    | "en_preparacion"
    | "listo"
    | "en_camino"
    | "entregado"
    | "cancelado";
  estado_label?: string;
  estado_pago?: string;
  motivo_cancelacion?: string | null;
  impresiones_count?: number;
  archivado_at?: string | null;
  canal_origen?: string;
  cobrado_at?: string | null;
  saldo?: number;
  comandas?: ComandaEstado[];
}

interface Counts {
  pendiente: number;
  en_cocina: number;
  por_entregar: number;
  historial_hoy: number;
  all: number;
  archivados: number;
}

const ESTADO_BADGE: Record<string, string> = {
  pendiente: "bg-yellow-500/10 text-yellow-400 border border-yellow-500/20",
  confirmado: "bg-blue-500/10 text-blue-400 border border-blue-500/20",
  en_preparacion: "bg-orange-500/10 text-orange-400 border border-orange-500/20",
  listo: "bg-purple-500/10 text-purple-400 border border-purple-500/20",
  en_camino: "bg-cyan-500/10 text-cyan-400 border border-cyan-500/20",
  entregado: "bg-green-500/10 text-green-400 border border-green-500/20",
  cancelado: "bg-red-500/10 text-red-400 border border-red-500/20",
};

/** autoComandas: solo el tablero de oficina imprime solo las comandas nuevas. */
export function PedidosPosBoard({ autoComandas = false }: { autoComandas?: boolean }) {
  const { session } = useAuth();
  const token = session?.token;
  const isAdmin = normalizeRole(session?.user?.role) === "admin";
  const mostrarCobro = puedeCobrar(session?.user?.role);
  const esOficina = isAdmin || normalizeRole(session?.user?.role) === "oficina";

  const [activeTab, setActiveTab] = useState<
    "pendiente" | "en_cocina" | "por_entregar" | "historial_hoy" | "all" | "archivados"
  >("pendiente");
  const [pedidos, setPedidos] = useState<Pedido[]>([]);
  const [counts, setCounts] = useState<Counts>({
    pendiente: 0,
    en_cocina: 0,
    por_entregar: 0,
    historial_hoy: 0,
    all: 0,
    archivados: 0,
  });
  const [recepcionActiva, setRecepcionActiva] = useState(true);
  const [cobroOficina, setCobroOficina] = useState(false);
  const [autoImprimir, setAutoImprimir] = useState(true);
  const [ticketWidthMm, setTicketWidthMm] = useState<58 | 80>(58);
  const [serverTime, setServerTime] = useState("");
  const [loading, setLoading] = useState(true);
  const [soundEnabled, setSoundEnabled] = useState(false);
  const [showPrintHelp, setShowPrintHelp] = useState(false);

  const [estEstimado, setEstEstimado] = useState<Record<string, number>>({});
  const [activeThermalOrder, setActiveThermalOrder] = useState<ThermalOrder | null>(null);
  const { imprimir: imprimirComanda, imprimirDatos, hojas } = useComandas(ticketWidthMm);

  const { unlockAudio, playChime } = useOrderSoundAlert(soundEnabled, counts.pendiente);

  useEffect(() => {
    fetchAPI<any>("/pedidos/config")
      .then((cfg) => {
        if (cfg?.impresion?.ancho_ticket_mm === 80) {
          setTicketWidthMm(80);
        } else {
          setTicketWidthMm(58);
        }
        if (typeof cfg?.impresion?.auto_imprimir_confirmar === "boolean") {
          setAutoImprimir(cfg.impresion.auto_imprimir_confirmar);
        }
      })
      .catch(() => {});
  }, []);

  // Última marca recibida: si no cambió, el servidor responde sin consultar los pedidos.
  const lastSync = useRef({ tab: "", version: "", fullAt: 0 });

  const fetchPedidos = useCallback(async () => {
    if (!token) return;
    try {
      const last = lastSync.current;
      // Cada minuto se pide la lista completa como respaldo.
      const useVersion = last.tab === activeTab && Date.now() - last.fullAt < 60_000;
      const query = useVersion ? `&version=${encodeURIComponent(last.version)}` : "";
      const res = await fetchWithAuth<{
        unchanged?: boolean;
        version?: string;
        data: Pedido[];
        counts: Counts;
        recepcion_activa: boolean;
        cobro_oficina?: boolean;
        server_time: string;
      }>(`/staff/pedidos?bucket=${activeTab}${query}`, token);

      if (res.unchanged) {
        if (res.server_time) setServerTime(res.server_time);
        return;
      }
      lastSync.current = { tab: activeTab, version: res.version ?? "", fullAt: Date.now() };

      setPedidos(Array.isArray(res.data) ? res.data : []);
      if (res.counts) setCounts(res.counts);
      if (typeof res.recepcion_activa === "boolean") setRecepcionActiva(res.recepcion_activa);
      if (typeof res.cobro_oficina === "boolean") setCobroOficina(res.cobro_oficina);
      if (res.server_time) setServerTime(res.server_time);
    } catch {
      // silent polling error
    } finally {
      setLoading(false);
    }
  }, [token, activeTab]);

  useEffect(() => {
    fetchPedidos();

    const interval = setInterval(() => {
      if (document.visibilityState === "visible") {
        fetchPedidos();
      }
    }, 5000);

    return () => clearInterval(interval);
  }, [fetchPedidos]);

  // El servidor entrega cada comanda una sola vez (bandera comandas_auto).
  // No se pausa con la pestaña oculta: la de impresión suele quedar en segundo plano.
  useEffect(() => {
    if (!autoComandas || !token || !esOficina) return;
    let ocupado = false;
    const interval = setInterval(async () => {
      if (ocupado) return;
      ocupado = true;
      try {
        const res = await fetchWithAuth<{ comandas: ComandaDatos[] }>("/staff/comandas/auto", token, { method: "POST" });
        imprimirDatos(res.comandas);
      } catch {
        // se reintenta en el siguiente ciclo
      } finally {
        ocupado = false;
      }
    }, 5000);
    return () => clearInterval(interval);
  }, [autoComandas, token, esOficina, imprimirDatos]);

  const toggleRecepcion = async () => {
    if (!token) return;
    try {
      const nextVal = !recepcionActiva;
      const res = await fetchWithAuth<{ recepcion_activa: boolean }>("/staff/pedidos/recepcion", token, {
        method: "PATCH",
        body: JSON.stringify({ recepcion_activa: nextVal }),
      });
      setRecepcionActiva(res.recepcion_activa);
      toast.success(res.recepcion_activa ? "Recepción de pedidos activada" : "Recepción de pedidos pausada");
    } catch {
      toast.error("Error al actualizar recepción");
    }
  };

  const handleStatusChange = async (
    id: number | string,
    newEstado: string,
    extra: { tiempo_estimado_min?: number; motivo_cancelacion?: string } = {}
  ) => {
    if (!token) return false;
    try {
      await fetchWithAuth(`/staff/pedidos/${id}/status`, token, {
        method: "PATCH",
        body: JSON.stringify({ estado: newEstado, ...extra }),
      });
      toast.success("Estado actualizado exitosamente");
      fetchPedidos();
      return true;
    } catch (err: any) {
      toast.error(err?.message || "Error al actualizar estado");
      return false;
    }
  };

  const handleCancelOrder = async (p: Pedido) => {
    const motivo = window.prompt(`Motivo de cancelación para pedido #${p.folio || p.id}:`);
    if (!motivo || !motivo.trim()) return;
    await handleStatusChange(p.id, "cancelado", { motivo_cancelacion: motivo.trim() });
  };

  const handleArchivar = async (p: Pedido, archivar: boolean) => {
    if (!token) return;
    try {
      await fetchWithAuth(`/admin/pedidos/${p.id}/archivar`, token, {
        method: "PATCH",
        body: JSON.stringify({ archivar }),
      });
      toast.success(archivar ? "Pedido archivado" : "Pedido restaurado");
      fetchPedidos();
    } catch (err: any) {
      toast.error(err?.message || "Error al archivar el pedido");
    }
  };

  const handleEliminar = async (p: Pedido) => {
    if (!token) return;
    const ok = window.confirm(
      `¿Eliminar definitivamente el pedido #${p.folio || p.id}? Esta acción no se puede deshacer.`
    );
    if (!ok) return;
    try {
      await fetchWithAuth(`/admin/pedidos/${p.id}`, token, { method: "DELETE" });
      toast.success("Pedido eliminado");
      fetchPedidos();
    } catch (err: any) {
      toast.error(err?.message || "Error al eliminar el pedido");
    }
  };

  const validarPago = async (id: number | string) => {
    if (!token) return;
    try {
      await fetchWithAuth(`/staff/pedidos/${id}/validar-pago`, token, { method: "PATCH" });
      toast.success("Pago SPEI validado correctamente");
      fetchPedidos();
    } catch {
      toast.error("Error al validar pago");
    }
  };

  const verComprobante = (id: number | string) => {
    if (!token) return;
    openAuthenticatedFile(`/staff/pedidos/${id}/comprobante`, token).catch((err) => {
      toast.error(err?.message || "No se pudo abrir el comprobante");
    });
  };

  const triggerThermalPrint = async (pedido: Pedido) => {
    if (!token) return;
    setActiveThermalOrder(pedido);

    setTimeout(async () => {
      window.print();
      // Se limpia para que no se vuelva a imprimir junto con una comanda.
      setActiveThermalOrder(null);
      try {
        await fetchWithAuth(`/staff/pedidos/${pedido.id}/impreso`, token, { method: "POST" });
      } catch {}
    }, 150);
  };

  const handleAceptarPedido = async (p: Pedido) => {
    const mins = estEstimado[String(p.id)] || p.tiempo_estimado_min || (p.tipo_entrega === "domicilio" ? 40 : 20);
    const ok = await handleStatusChange(p.id, "confirmado", { tiempo_estimado_min: mins });
    if (ok && autoImprimir) {
      triggerThermalPrint({ ...p, tiempo_estimado_min: mins });
    }
  };

  return (
    <div className="space-y-6">
      <div className="bg-pop-cardGreen p-6 rounded-2xl border border-white/5 flex flex-col lg:flex-row justify-between items-start lg:items-center gap-6">
        <div className="flex flex-col">
          <span className="text-2xl font-black text-white font-epilogue uppercase flex items-center gap-2">
            <span className="material-symbols-outlined text-pop-gold text-3xl">point_of_sale</span>
            Consola POS Pedidos
          </span>
          <span className="text-[10px] text-pop-orange font-bold uppercase tracking-widest mt-0.5">
            {serverTime ? `Sync: ${new Date(serverTime).toLocaleTimeString("es-MX")}` : "En línea"} · POS-5890U ({ticketWidthMm}mm)
          </span>
        </div>

        <div className="flex flex-wrap items-center gap-3 w-full lg:w-auto">
          <button
            onClick={toggleRecepcion}
            className={`px-4 py-2.5 rounded-xl font-black uppercase text-[10px] tracking-widest flex items-center gap-2 transition-all ${
              recepcionActiva
                ? "bg-green-500/10 text-green-400 border border-green-500/30"
                : "bg-red-500/10 text-red-400 border border-red-500/30"
            }`}
          >
            <span
              className="w-2.5 h-2.5 rounded-full animate-pulse"
              style={{ background: recepcionActiva ? "#4ade80" : "#f87171" }}
            />
            {recepcionActiva ? "Recibiendo Pedidos" : "Recepción Pausada"}
          </button>

          <button
            onClick={() => {
              const next = !soundEnabled;
              setSoundEnabled(next);
              unlockAudio();
              if (next) playChime();
            }}
            className={`px-4 py-2.5 rounded-xl font-black uppercase text-[10px] tracking-widest flex items-center gap-2 transition-all border ${
              soundEnabled
                ? "bg-pop-gold text-pop-black border-pop-gold shadow-lg"
                : "bg-white/5 text-gray-400 border-white/10 hover:text-white"
            }`}
          >
            <span className="material-symbols-outlined text-base">
              {soundEnabled ? "volume_up" : "volume_off"}
            </span>
            {soundEnabled ? "Alerta Sonora Activa" : "Activar Alerta Sonora"}
          </button>

          <button
            onClick={() => setAutoImprimir(!autoImprimir)}
            className={`px-4 py-2.5 rounded-xl font-black uppercase text-[10px] tracking-widest flex items-center gap-2 transition-all border ${
              autoImprimir
                ? "bg-pop-gold/10 text-pop-gold border-pop-gold/30"
                : "bg-white/5 text-gray-400 border-white/10 hover:text-white"
            }`}
          >
            <span className="material-symbols-outlined text-base">print</span>
            Auto-imprimir: {autoImprimir ? "ON" : "OFF"}
          </button>

          <button
            onClick={() => setShowPrintHelp(true)}
            className="px-4 py-2.5 bg-white/5 text-gray-300 hover:text-white border border-white/10 rounded-xl font-black uppercase text-[10px] tracking-widest flex items-center gap-2 transition-all"
          >
            <span className="material-symbols-outlined text-base">help</span>
            Guía POS-5890U
          </button>
        </div>
      </div>

      <div className="flex overflow-x-auto gap-2 pb-2 no-scrollbar">
        {[
          { id: "pendiente", label: "Nuevos", count: counts.pendiente },
          { id: "en_cocina", label: "En Cocina", count: counts.en_cocina },
          { id: "por_entregar", label: "Por Entregar", count: counts.por_entregar },
          { id: "historial_hoy", label: "Historial Hoy", count: counts.historial_hoy },
          { id: "all", label: "Todos", count: counts.all },
          ...(isAdmin ? [{ id: "archivados", label: "Archivados", count: counts.archivados }] : []),
        ].map((tab) => (
          <button
            key={tab.id}
            onClick={() => setActiveTab(tab.id as any)}
            className={`px-6 py-3 rounded-xl font-black uppercase text-[10px] tracking-widest transition-all flex items-center gap-2.5 whitespace-nowrap border ${
              activeTab === tab.id
                ? "bg-pop-gold text-pop-black border-pop-gold shadow-lg"
                : "bg-pop-cardGreen text-gray-400 border-white/5 hover:text-white"
            }`}
          >
            <span>{tab.label}</span>
            <span
              className={`px-2 py-0.5 rounded-md text-[9px] font-mono ${
                activeTab === tab.id ? "bg-pop-black text-pop-gold" : "bg-white/5 text-gray-400"
              }`}
            >
              {tab.count}
            </span>
          </button>
        ))}
      </div>

      {loading ? (
        <div className="flex items-center justify-center py-20">
          <div className="w-8 h-8 border-2 border-pop-gold border-t-transparent rounded-full animate-spin" />
        </div>
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
          {pedidos.map((p) => {
            const isTransfer = p.metodo_pago === "transferencia";
            const pagoValidado = !!p.pago_validado_at;
            const isDelivery = p.tipo_entrega === "domicilio";

            return (
              <article
                key={p.id}
                className="bg-pop-cardGreen rounded-2xl border border-white/5 p-6 flex flex-col justify-between space-y-4 shadow-xl relative overflow-hidden"
              >
                <div className="flex justify-between items-start gap-4 pb-4 border-b border-white/5">
                  <div>
                    <div className="flex items-center gap-2 flex-wrap">
                      <span className="text-lg font-black text-white font-epilogue">
                        #{p.folio || p.id}
                      </span>
                      <span
                        className={`px-2.5 py-1 rounded-md text-[9px] font-black uppercase tracking-widest ${
                          ESTADO_BADGE[p.estado] || "bg-gray-500/10 text-gray-400"
                        }`}
                      >
                        {p.estado_label || p.estado.replace("_", " ")}
                      </span>
                      {cobroOficina && p.estado !== "cancelado" && (
                        <CobroBadge cobradoAt={p.cobrado_at} estadoPago={p.estado_pago} />
                      )}
                      {p.canal_origen && (
                        <span className="rounded-md border border-[#F2C777] bg-[#732817] px-2.5 py-1 text-[9px] font-black uppercase tracking-widest text-[#F2C777]">
                          Canal: {CANAL_LABELS[p.canal_origen] ?? p.canal_origen}
                        </span>
                      )}
                    </div>
                    <p className="text-[10px] text-gray-500 uppercase tracking-widest mt-1">
                      {p.created_at ? new Date(p.created_at).toLocaleString("es-MX") : "Reciente"}
                      {p.impresiones_count ? ` · Impreso ${p.impresiones_count}x` : ""}
                    </p>
                  </div>
                  <div className="text-right font-mono">
                    <p className="text-xl font-black text-pop-gold">${Number(p.total || 0).toFixed(2)}</p>
                    <p className="text-[9px] text-gray-400 uppercase tracking-wider">
                      {(p.metodo_pago || "efectivo").toUpperCase()}
                      {p.metodo_pago === "efectivo" && p.pago_con ? ` ($${Number(p.pago_con).toFixed(0)} · Cambio $${Number(p.cambio || 0).toFixed(0)})` : ""}
                    </p>
                  </div>
                </div>

                <div className="space-y-1 text-xs text-gray-300 bg-black/20 p-4 rounded-xl border border-white/5">
                  <p>
                    <strong className="text-white">Cliente:</strong> {p.cliente_nombre || "Invitado"} ({p.cliente_telefono || "N/A"})
                  </p>
                  {p.mesero && (
                    <p>
                      <strong className="text-white">Mesero:</strong> {p.mesero.nombre}
                    </p>
                  )}
                  <p>
                    <strong className="text-white">Entrega:</strong>{" "}
                    {isDelivery ? "A Domicilio" : p.mesa ? p.mesa.nombre : "Para Recoger en Sucursal"}
                  </p>
                  {isDelivery && (
                    <>
                      <p>
                        <strong className="text-white">Dirección:</strong>{" "}
                        {p.direccion_envio || `${p.direccion_calle || ""}, ${p.direccion_colonia || ""}`}
                      </p>
                      {(p.referencias_domicilio || p.direccion_referencias) && (
                        <p>
                          <strong className="text-white">Referencias:</strong>{" "}
                          {p.referencias_domicilio || p.direccion_referencias}
                        </p>
                      )}
                    </>
                  )}
                  {p.notas && <p className="text-pop-gold mt-1 font-bold">Notas: {p.notas}</p>}
                  {p.motivo_cancelacion && (
                    <p className="text-red-400 mt-1 font-bold">Motivo cancelación: {p.motivo_cancelacion}</p>
                  )}
                </div>

                {isTransfer && (
                  <div className="flex flex-wrap items-center justify-between gap-2 p-3 rounded-xl bg-white/5 border border-white/10 text-xs">
                    <div className="flex items-center gap-2">
                      <span
                        className={`w-2.5 h-2.5 rounded-full ${
                          pagoValidado ? "bg-green-400" : "bg-yellow-400 animate-pulse"
                        }`}
                      />
                      <span className="text-gray-300 font-bold">
                        {pagoValidado ? "SPEI Validado" : "SPEI Pendiente de Validación"}
                      </span>
                    </div>
                    <div className="flex gap-2">
                      <button
                        onClick={() => verComprobante(p.id)}
                        className="px-3 py-1.5 bg-white/10 text-white rounded-lg text-[9px] font-black uppercase tracking-widest hover:bg-white/20"
                      >
                        Ver Comprobante
                      </button>
                      {!pagoValidado && (
                        <button
                          onClick={() => validarPago(p.id)}
                          className="px-3 py-1.5 bg-pop-gold text-pop-black rounded-lg text-[9px] font-black uppercase tracking-widest hover:bg-pop-lightGold"
                        >
                          Validar SPEI
                        </button>
                      )}
                    </div>
                  </div>
                )}

                <div className="space-y-1">
                  <p className="text-[10px] font-black uppercase tracking-widest text-gray-500">Ítems:</p>
                  <div className="max-h-40 overflow-y-auto space-y-1.5 pr-2 no-scrollbar">
                    {(p.items || []).map((item: any, idx: number) => (
                      <div
                        key={idx}
                        className="flex justify-between items-start text-xs bg-pop-black/40 p-2.5 rounded-lg border border-white/5"
                      >
                        <div>
                          <span className="text-white font-bold">
                            <span className="text-pop-gold font-black mr-1">
                              [{item.cantidad || item.quantity || 1}]
                            </span>
                            {item.nombre_snapshot || item.nombre || item.name}
                          </span>
                          {item.opciones_resumen && (
                            <p className="text-[10px] text-gray-400">{item.opciones_resumen}</p>
                          )}
                          {(item.notas_item || item.notas) && (
                            <p className="text-[10px] text-pop-gold italic">
                              Nota: {item.notas_item || item.notas}
                            </p>
                          )}
                        </div>
                        <span className="font-mono text-gray-400">
                          ${Number(item.subtotal || (item.precio_unitario || 0) * (item.cantidad || 1)).toFixed(2)}
                        </span>
                      </div>
                    ))}
                  </div>
                </div>

                <div className="pt-4 border-t border-white/5 flex flex-wrap items-center justify-between gap-3">
                  <div className="flex flex-wrap gap-2">
                    <button
                      onClick={() => triggerThermalPrint(p)}
                      className="px-3.5 py-2 bg-white/5 text-pop-gold border border-pop-gold/20 rounded-xl text-[9px] font-black uppercase tracking-widest hover:bg-pop-gold/10 flex items-center gap-1.5"
                    >
                      <span className="material-symbols-outlined text-sm">print</span>
                      Ticket {ticketWidthMm}mm
                    </button>
                    <BotonesComanda pedidoId={p.id} comandas={p.comandas ?? []} imprimir={imprimirComanda} />
                    {esOficina && <BotonHojaSoftrestaurant pedidoId={p.id} />}
                  </div>

                  <div className="flex flex-wrap items-center gap-2">
                    {cobroOficina && mostrarCobro && !p.cobrado_at && p.estado !== "cancelado" && (
                      <Link
                        href={`/oficina/cobro/${p.id}`}
                        className="flex min-h-11 items-center gap-1.5 rounded-xl bg-[#F2C777] px-5 py-2 text-[11px] font-black uppercase tracking-widest text-[#0D0D0D] hover:bg-[#F2C894]"
                      >
                        <span className="material-symbols-outlined text-base" aria-hidden="true">payments</span>
                        Cobrar
                      </Link>
                    )}
                    {p.estado === "pendiente" && (
                      <>
                        <select
                          value={estEstimado[String(p.id)] || p.tiempo_estimado_min || (isDelivery ? 40 : 20)}
                          onChange={(e) =>
                            setEstEstimado({ ...estEstimado, [String(p.id)]: Number(e.target.value) })
                          }
                          className="bg-pop-black border border-white/10 rounded-xl px-2.5 py-2 text-xs text-white outline-none focus:border-pop-gold"
                        >
                          <option value={20}>20 min</option>
                          <option value={30}>30 min</option>
                          <option value={40}>40 min</option>
                          <option value={50}>50 min</option>
                          <option value={60}>60 min</option>
                        </select>
                        <button
                          onClick={() => handleAceptarPedido(p)}
                          className="px-4 py-2 bg-pop-gold text-pop-black rounded-xl text-[10px] font-black uppercase tracking-widest hover:bg-pop-lightGold shadow-lg"
                        >
                          Aceptar Pedido
                        </button>
                        <button
                          onClick={() => handleCancelOrder(p)}
                          className="px-3 py-2 bg-red-500/10 text-red-400 border border-red-500/20 rounded-xl text-[10px] font-black uppercase tracking-widest hover:bg-red-500/20"
                        >
                          Rechazar
                        </button>
                      </>
                    )}

                    {p.estado === "confirmado" && (
                      <>
                        <button
                          onClick={() => handleStatusChange(p.id, "en_preparacion")}
                          className="px-4 py-2 bg-pop-orange text-white rounded-xl text-[10px] font-black uppercase tracking-widest hover:opacity-90"
                        >
                          En Cocina
                        </button>
                        <button
                          onClick={() => handleCancelOrder(p)}
                          className="px-3 py-2 bg-red-500/10 text-red-400 border border-red-500/20 rounded-xl text-[10px] font-black uppercase tracking-widest"
                        >
                          Cancelar
                        </button>
                      </>
                    )}

                    {p.estado === "en_preparacion" && (
                      <button
                        onClick={() => handleStatusChange(p.id, "listo")}
                        className="px-4 py-2 bg-purple-600 text-white rounded-xl text-[10px] font-black uppercase tracking-widest hover:bg-purple-500"
                      >
                        Marcar Listo
                      </button>
                    )}

                    {p.estado === "listo" && isDelivery && (
                      <button
                        onClick={() => handleStatusChange(p.id, "en_camino")}
                        disabled={isTransfer && !pagoValidado}
                        title={isTransfer && !pagoValidado ? "Requiere validar pago SPEI primero" : ""}
                        className={`px-4 py-2 rounded-xl text-[10px] font-black uppercase tracking-widest shadow-lg ${
                          isTransfer && !pagoValidado
                            ? "bg-gray-700 text-gray-400 cursor-not-allowed"
                            : "bg-blue-500 text-white hover:bg-blue-600"
                        }`}
                      >
                        Enviar a Domicilio
                      </button>
                    )}

                    {((p.estado === "listo" && !isDelivery) || p.estado === "en_camino") && (
                      <button
                        onClick={() => handleStatusChange(p.id, "entregado")}
                        disabled={isTransfer && !pagoValidado}
                        title={isTransfer && !pagoValidado ? "Requiere validar pago SPEI primero" : ""}
                        className={`px-4 py-2 rounded-xl text-[10px] font-black uppercase tracking-widest shadow-lg ${
                          isTransfer && !pagoValidado
                            ? "bg-gray-700 text-gray-400 cursor-not-allowed"
                            : "bg-green-600 text-white hover:bg-green-500"
                        }`}
                      >
                        Marcar Entregado
                      </button>
                    )}

                    {isAdmin && (p.estado === "entregado" || p.estado === "cancelado") && (
                      <>
                        <button
                          onClick={() => handleArchivar(p, !p.archivado_at)}
                          className="px-3 py-2 bg-white/5 text-gray-300 border border-white/10 rounded-xl text-[10px] font-black uppercase tracking-widest hover:text-white flex items-center gap-1.5"
                        >
                          <span className="material-symbols-outlined text-sm">
                            {p.archivado_at ? "unarchive" : "archive"}
                          </span>
                          {p.archivado_at ? "Restaurar" : "Archivar"}
                        </button>
                        <button
                          onClick={() => handleEliminar(p)}
                          className="px-3 py-2 bg-red-500/10 text-red-400 border border-red-500/20 rounded-xl text-[10px] font-black uppercase tracking-widest hover:bg-red-500/20 flex items-center gap-1.5"
                        >
                          <span className="material-symbols-outlined text-sm">delete</span>
                          Eliminar
                        </button>
                      </>
                    )}
                  </div>
                </div>
              </article>
            );
          })}
          {pedidos.length === 0 && (
            <div className="col-span-full py-20 text-center text-gray-500 text-xs uppercase tracking-widest">
              No hay pedidos en esta sección
            </div>
          )}
        </div>
      )}

      <ThermalTicket order={activeThermalOrder} mode="completo" widthMm={ticketWidthMm} />
      {hojas}
      <KioskPrintHelpModal isOpen={showPrintHelp} onClose={() => setShowPrintHelp(false)} />
    </div>
  );
}
