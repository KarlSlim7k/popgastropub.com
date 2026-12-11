"use client";

import React, { Suspense, useState, useEffect } from "react";
import dynamic from "next/dynamic";
import { useParams, useSearchParams } from "next/navigation";
import Link from "next/link";
import { fetchAPI } from "@/lib/api";
import { toast } from "sonner";
import { useAuth } from "@/lib/auth-provider";
import { reproducirTono } from "@/lib/useSoundAlert";
import { getActiveOrders } from "@/components/order/cart-storage";
import { ClaimPointsCard } from "@/components/order/ClaimPoints";

const LiveDeliveryMap = dynamic(() => import("@/components/order/LiveDeliveryMap"), {
  ssr: false,
  loading: () => (
    <div className="w-full h-64 rounded-2xl bg-white/5 animate-pulse flex items-center justify-center text-xs text-white/50">
      Cargando mapa en vivo...
    </div>
  ),
});

const PICKUP_STEPS = [
  { key: "pendiente", label: "Recibido", icon: "receipt_long" },
  { key: "confirmado", label: "Confirmado", icon: "task_alt" },
  { key: "en_preparacion", label: "En Cocina", icon: "skillet" },
  { key: "listo", label: "Listo para Recoger", icon: "store" },
  { key: "entregado", label: "Entregado", icon: "done_all" },
];

const DELIVERY_STEPS = [
  { key: "pendiente", label: "Recibido", icon: "receipt_long" },
  { key: "confirmado", label: "Confirmado", icon: "task_alt" },
  { key: "en_preparacion", label: "En Cocina", icon: "skillet" },
  { key: "listo", label: "Empacado", icon: "inventory_2" },
  { key: "en_camino", label: "En Camino", icon: "local_shipping" },
  { key: "entregado", label: "Entregado", icon: "done_all" },
];

function PedidoTrackingContent() {
  const params = useParams();
  const searchParams = useSearchParams();
  const folio = params.folio as string;
  const tokenFromUrl = searchParams.get("t");

  const [pedido, setPedido] = useState<any>(null);
  const [loading, setLoading] = useState(true);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);
  const { session } = useAuth();
  const estadoPrevio = React.useRef<string | null>(null);

  // Invitado: avisa con sonido y mensaje cuando cambia el estado. Con cuenta ya lo hace el centro de avisos.
  useEffect(() => {
    const estado = pedido?.estado as string | undefined;
    if (!estado) return;
    const previo = estadoPrevio.current;
    estadoPrevio.current = estado;
    if (previo === null || previo === estado || session?.user) return;
    reproducirTono(["listo", "en_camino", "entregado"].includes(estado) ? "pedido_listo" : "info");
    toast(`Tu pedido #${pedido.folio}`, { description: pedido.estado_label || estado, duration: 6000 });
    if ("vibrate" in navigator) navigator.vibrate([200, 100, 200]);
  }, [pedido?.estado, pedido?.estado_label, pedido?.folio, session?.user]);

  useEffect(() => {
    if (!folio) return;
    const saved = getActiveOrders().find((o) => o.folio === folio);
    const trackingToken = tokenFromUrl || saved?.tracking_token || "";

    let stopped = false;
    const fetchPedido = () => {
      if (stopped) return;
      const url = trackingToken
        ? `/pedidos/seguimiento/${encodeURIComponent(folio)}?token=${encodeURIComponent(trackingToken)}`
        : `/pedidos/seguimiento/${encodeURIComponent(folio)}`;

      fetchAPI<any>(url)
        .then((res) => {
          const data = { ...(res?.pedido || res), recibo: res?.recibo, tracking_token: trackingToken };
          setPedido(data);
          setErrorMsg(null);
          if (data?.estado === "entregado" || data?.estado === "cancelado") {
            stopped = true;
          }
        })
        .catch((err) => {
          setErrorMsg(err.message || "No se pudo cargar el seguimiento del pedido.");
        })
        .finally(() => setLoading(false));
    };

    fetchPedido();
    const intervalMs = pedido?.estado === "en_camino" ? 5000 : 10000;
    const interval = setInterval(fetchPedido, intervalMs);
    return () => {
      stopped = true;
      clearInterval(interval);
    };
  }, [folio, tokenFromUrl, pedido?.estado]);

  if (loading) {
    return (
      <div className="min-h-screen bg-[#0D0D0D] text-white flex items-center justify-center pt-24 pb-32">
        <div className="text-center space-y-4">
          <div className="w-12 h-12 border-4 border-[#D96725] border-t-transparent rounded-full animate-spin mx-auto" />
          <p className="text-xs font-black uppercase tracking-widest text-white/60">Cargando seguimiento...</p>
        </div>
      </div>
    );
  }

  if (errorMsg || !pedido) {
    return (
      <div className="min-h-screen bg-[#0D0D0D] text-white flex items-center justify-center p-4 pt-24 pb-32">
        <div className="bg-[#1C1C1C] border border-red-500/20 rounded-3xl p-8 max-w-md w-full text-center space-y-4">
          <span className="material-symbols-outlined text-red-500 text-5xl">error</span>
          <h2 className="text-xl font-black uppercase tracking-tight">Pedido no encontrado</h2>
          <p className="text-xs text-white/60">{errorMsg || "Verifica tu folio y enlace de seguimiento."}</p>
          <Link
            href="/menu"
            className="inline-block bg-[#D96725] hover:bg-[#F2C777] hover:text-[#0D0D0D] text-white font-black uppercase tracking-widest text-xs px-6 py-3.5 rounded-xl transition-all"
          >
            Volver al Menú
          </Link>
        </div>
      </div>
    );
  }

  const steps = pedido.tipo_entrega === "domicilio" ? DELIVERY_STEPS : PICKUP_STEPS;
  const currentStatusIndex = steps.findIndex((s) => s.key === pedido.estado);
  const isCancelled = pedido.estado === "cancelado";

  return (
    <div className="min-h-screen bg-[#0D0D0D] text-white pt-28 pb-32 px-4 md:px-8">
      <div className="max-w-3xl mx-auto space-y-8">
        <div className="bg-[#1C1C1C] border border-white/10 p-6 md:p-8 rounded-3xl flex flex-col md:flex-row items-start md:items-center justify-between gap-4">
          <div>
            <span className="text-[10px] font-black uppercase tracking-widest text-[#F2C777]">
              Seguimiento en Vivo
            </span>
            <h1 className="text-3xl font-black uppercase tracking-tight text-white mt-1">
              Pedido #{pedido.folio}
            </h1>
            <p className="text-xs text-white/50 mt-1">
              Realizado el {new Date(pedido.created_at).toLocaleString("es-MX")}
              {pedido.tiempo_estimado_min ? ` · Tiempo estimado: ${pedido.tiempo_estimado_min} min` : ""}
            </p>
          </div>
          <div className="bg-white/5 border border-white/10 px-4 py-3 rounded-2xl text-right">
            <p className="text-[10px] font-bold uppercase text-white/50">Estado Actual</p>
            <p className={`text-sm font-black uppercase mt-0.5 ${isCancelled ? "text-red-400" : "text-[#F2C777]"}`}>
              {pedido.estado_label || pedido.estado}
            </p>
          </div>
        </div>

        {pedido.recibo?.reclamable && (
          <ClaimPointsCard
            folio={pedido.folio}
            token={pedido.tracking_token}
            createdAt={pedido.created_at}
            puntos={pedido.recibo.puntos_reclamables}
            venceAt={pedido.recibo.reclamo_vence_at}
          />
        )}

        {isCancelled && (
          <div className="bg-red-500/10 border border-red-500/30 p-5 rounded-2xl space-y-1">
            <p className="text-xs font-black uppercase text-red-400">Pedido Cancelado</p>
            <p className="text-xs text-white/80">
              Motivo: {pedido.motivo_cancelacion || "Cancelado por el restaurante."}
            </p>
          </div>
        )}

        {pedido.metodo_pago === "transferencia" && (
          <div
            className={`p-4 rounded-2xl flex items-center gap-3 border ${
              pedido.pago_validado_at
                ? "bg-green-500/10 border-green-500/30"
                : "bg-[#F2C777]/10 border-[#F2C777]/30"
            }`}
          >
            <span
              className={`material-symbols-outlined text-2xl ${
                pedido.pago_validado_at ? "text-green-400" : "text-[#F2C777]"
              }`}
            >
              {pedido.pago_validado_at ? "verified" : "hourglass_top"}
            </span>
            <div>
              <p className="text-xs font-black uppercase text-white">
                {pedido.pago_validado_at
                  ? "Transferencia Validada"
                  : pedido.tiene_comprobante
                    ? "Transferencia SPEI en Revisión"
                    : "Transferencia Pendiente"}
              </p>
              <p className="text-xs text-white/70">
                {pedido.pago_validado_at
                  ? "Nuestro equipo confirmó tu pago por transferencia."
                  : pedido.tiene_comprobante
                    ? "Nuestro equipo de caja está verificando tu comprobante."
                    : "Nuestro personal se comunicará contigo para recolectar la información y realizar el pago por transferencia."}
              </p>
            </div>

            {pedido.tipo_entrega === "domicilio" && pedido.estado === "en_camino" && (
              <div className="bg-[#141414] border border-[#D96725]/30 p-4 rounded-2xl space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <div className="flex items-center gap-2">
                    <span className="material-symbols-outlined text-xl text-[#F2C777]">two_wheeler</span>
                    <div>
                      <p className="text-xs font-black uppercase text-white">
                        {pedido.repartidor?.nombre
                          ? `Tu repartidor: ${pedido.repartidor.nombre}`
                          : "Repartidor en camino"}
                      </p>
                      <p className="text-[11px] text-white/60">Seguimiento en tiempo real</p>
                    </div>
                  </div>
                  {pedido.repartidor?.telefono && (
                    <a
                      href={`tel:${pedido.repartidor.telefono}`}
                      className="inline-flex items-center gap-1 rounded-lg bg-[#F2C777]/15 px-3 py-1.5 text-[10px] font-black uppercase text-[#F2C777]"
                    >
                      <span className="material-symbols-outlined text-sm">call</span>
                      Llamar
                    </a>
                  )}
                </div>
                <LiveDeliveryMap
                  driverLat={pedido.repartidor_ubicacion?.lat}
                  driverLng={pedido.repartidor_ubicacion?.lng}
                  customerLat={pedido.ubicacion_lat}
                  customerLng={pedido.ubicacion_lng}
                  driverName={pedido.repartidor?.nombre}
                  updatedAt={pedido.repartidor_ubicacion?.updated_at}
                />
              </div>
            )}
          </div>
        )}

        {!isCancelled && (
          <div className="bg-[#1C1C1C] border border-white/10 p-6 md:p-8 rounded-3xl space-y-6">
            <h2 className="text-sm font-black uppercase tracking-wider text-white/70">
              Progreso de tu Orden
            </h2>
            <div className={`grid grid-cols-2 ${steps.length === 6 ? "md:grid-cols-6" : "md:grid-cols-5"} gap-3`}>
              {steps.map((step, idx) => {
                const isPassed = currentStatusIndex >= idx;
                const isCurrent = currentStatusIndex === idx;
                return (
                  <div
                    key={step.key}
                    className={`p-4 rounded-2xl border flex flex-col items-center text-center space-y-2 transition-all ${
                      isCurrent
                        ? "bg-[#D96725]/20 border-[#D96725] text-white shadow-[0_0_20px_rgba(217,103,37,0.3)]"
                        : isPassed
                        ? "bg-white/10 border-white/10 text-white"
                        : "bg-white/5 border-white/5 text-white/30"
                    }`}
                  >
                    <span
                      className={`material-symbols-outlined text-2xl ${
                        isCurrent || isPassed ? "text-[#F2C777]" : "text-white/30"
                      }`}
                    >
                      {step.icon}
                    </span>
                    <span className="text-[11px] font-black uppercase">{step.label}</span>
                  </div>
                );
              })}
            </div>

            {pedido.tipo_entrega === "domicilio" && pedido.estado === "en_camino" && (
              <div className="bg-[#141414] border border-[#D96725]/30 p-4 rounded-2xl space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <div className="flex items-center gap-2">
                    <span className="material-symbols-outlined text-xl text-[#F2C777]">two_wheeler</span>
                    <div>
                      <p className="text-xs font-black uppercase text-white">
                        {pedido.repartidor?.nombre
                          ? `Tu repartidor: ${pedido.repartidor.nombre}`
                          : "Repartidor en camino"}
                      </p>
                      <p className="text-[11px] text-white/60">Seguimiento en tiempo real</p>
                    </div>
                  </div>
                  {pedido.repartidor?.telefono && (
                    <a
                      href={`tel:${pedido.repartidor.telefono}`}
                      className="inline-flex items-center gap-1 rounded-lg bg-[#F2C777]/15 px-3 py-1.5 text-[10px] font-black uppercase text-[#F2C777]"
                    >
                      <span className="material-symbols-outlined text-sm">call</span>
                      Llamar
                    </a>
                  )}
                </div>
                <LiveDeliveryMap
                  driverLat={pedido.repartidor_ubicacion?.lat}
                  driverLng={pedido.repartidor_ubicacion?.lng}
                  customerLat={pedido.ubicacion_lat}
                  customerLng={pedido.ubicacion_lng}
                  driverName={pedido.repartidor?.nombre}
                  updatedAt={pedido.repartidor_ubicacion?.updated_at}
                />
              </div>
            )}
          </div>
        )}

        <div className="bg-[#1C1C1C] border border-white/10 p-6 md:p-8 rounded-3xl space-y-6">
          <h2 className="text-sm font-black uppercase tracking-wider text-white/70">
            Desglose del Pedido
          </h2>

          <div className="space-y-3">
            {pedido.items?.map((item: any, i: number) => (
              <div key={i} className="flex items-center justify-between py-3 border-b border-white/5 text-xs">
                <div>
                  <p className="font-black text-white">
                    {item.cantidad}x {item.nombre_snapshot || item.nombre}
                  </p>
                  {item.opciones_resumen && (
                    <p className="text-[10px] text-white/50">{item.opciones_resumen}</p>
                  )}
                  {(item.notas_item || item.notas) && (
                    <p className="text-[10px] text-[#F2C777] italic">Nota: {item.notas_item || item.notas}</p>
                  )}
                </div>
                <span className="font-black text-[#F2C777]">
                  ${Number(item.subtotal || item.precio_unitario * item.cantidad).toFixed(2)} MXN
                </span>
              </div>
            ))}
          </div>

          <div className="space-y-2 pt-4 border-t border-white/5 text-xs">
            <div className="flex justify-between text-white/60">
              <span>Tipo de Entrega:</span>
              <span className="font-bold uppercase text-white">
                {pedido.tipo_entrega === "domicilio" ? "A domicilio" : pedido.tipo_entrega === "mesa" ? "En mesa" : "Para recoger en sucursal"}
              </span>
            </div>
            {pedido.tipo_entrega === "domicilio" && (
              <>
                <div className="flex justify-between text-white/60 gap-4">
                  <span>Dirección:</span>
                  <span className="font-bold text-white text-right">
                    {pedido.direccion_envio || (pedido.ubicacion_maps_url ? "Ubicación exacta (GPS)" : "Sin dirección")}
                  </span>
                </div>
                {pedido.ubicacion_maps_url && (
                  <div className="flex justify-between text-white/60 gap-4">
                    <span>Ubicación exacta:</span>
                    <a
                      href={pedido.ubicacion_maps_url}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="font-bold text-[#F2C777] underline text-right"
                    >
                      Ver en Google Maps
                    </a>
                  </div>
                )}
                {pedido.direccion_referencias && (
                  <div className="flex justify-between text-white/60 gap-4">
                    <span>Referencias:</span>
                    <span className="text-white/80 text-right">{pedido.direccion_referencias}</span>
                  </div>
                )}
              </>
            )}
            <div className="flex justify-between text-white/60">
              <span>Método de Pago:</span>
              <span className="font-bold uppercase text-white">{pedido.metodo_pago}</span>
            </div>
            {pedido.pago_con !== null && pedido.pago_con !== undefined && (
              <div className="flex justify-between text-white/60">
                <span>Pagas con / Cambio:</span>
                <span className="font-bold text-[#F2C777]">
                  ${Number(pedido.pago_con).toFixed(2)} (Cambio: ${Number(pedido.cambio || 0).toFixed(2)})
                </span>
              </div>
            )}
            <div className="flex justify-between text-sm font-black text-white pt-2 border-t border-white/5">
              <span>Total:</span>
              <span className="text-[#F2C777]">${Number(pedido.total).toFixed(2)} MXN</span>
            </div>
            {pedido.puntos_acreditados_at && pedido.puntos_ganados > 0 && (
              <div className="flex justify-between text-xs font-black text-green-400 pt-1">
                <span>POP Points acreditados:</span>
                <span>+{pedido.puntos_ganados} pts</span>
              </div>
            )}
          </div>
        </div>

        <div className="flex flex-wrap justify-center gap-4 pt-2">
          {!isCancelled && (
            <Link
              href={`/pedido/${pedido.folio}/recibo${pedido.tracking_token ? `?t=${pedido.tracking_token}` : ""}`}
              className="inline-flex items-center gap-2 bg-[#F2C777] hover:bg-white text-[#0D0D0D] font-black uppercase tracking-widest text-xs px-6 py-4 rounded-2xl transition-all"
            >
              <span className="material-symbols-outlined text-lg">receipt_long</span>
              Ticket digital
            </Link>
          )}
          <a
            href={`https://wa.me/522828253243?text=${encodeURIComponent(
              `Hola POP Perote, consulto el estado de mi pedido #${pedido.folio}`
            )}`}
            target="_blank"
            rel="noopener noreferrer"
            className="inline-flex items-center gap-3 bg-[#D96725] hover:bg-[#F2C777] hover:text-[#0D0D0D] text-white font-black uppercase tracking-widest text-xs px-8 py-4 rounded-2xl transition-all"
          >
            <span className="material-symbols-outlined text-lg">chat</span>
            Ayuda por WhatsApp
          </a>
          <Link
            href="/menu"
            className="inline-flex items-center gap-2 bg-white/5 hover:bg-white/10 text-white font-black uppercase tracking-widest text-xs px-6 py-4 rounded-2xl border border-white/10 transition-all"
          >
            Volver al Menú
          </Link>
        </div>
      </div>
    </div>
  );
}

export default function PedidoTrackingPage() {
  return (
    <Suspense
      fallback={
        <div className="min-h-screen bg-[#0D0D0D] text-white flex items-center justify-center pt-24 pb-32">
          <div className="w-10 h-10 border-4 border-[#D96725] border-t-transparent rounded-full animate-spin" />
        </div>
      }
    >
      <PedidoTrackingContent />
    </Suspense>
  );
}
