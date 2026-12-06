"use client";

import React, { Suspense, useCallback, useEffect, useState } from "react";
import { useParams, useSearchParams } from "next/navigation";
import Link from "next/link";
import { QRCodeSVG } from "qrcode.react";
import { fetchAPI } from "@/lib/api";
import { useAuth } from "@/lib/auth-provider";
import { getActiveOrders } from "@/components/order/cart-storage";
import { ClaimPointsCard } from "@/components/order/ClaimPoints";
import OrderInvoiceForm from "@/components/order/OrderInvoiceForm";

interface ReceiptItem {
  id: number;
  nombre: string;
  cantidad: number;
  subtotal: number;
  opciones_resumen?: string | null;
}

interface ReceiptData {
  pedido: {
    folio: string;
    created_at: string;
    estado: string;
    estado_label: string;
    tipo_entrega: string;
    metodo_pago: string;
    cliente_nombre: string;
    cliente_email?: string | null;
    subtotal: number;
    costo_envio: number;
    descuento: number;
    total: number;
    puntos_ganados: number;
    items: ReceiptItem[];
  };
  recibo: {
    es_propio: boolean;
    reclamable: boolean;
    puntos_reclamables: number;
    reclamo_vence_at: string | null;
    factura_estado: string | null;
    puede_facturar: boolean;
  };
}

// globals.css reserva la impresión para el ticket térmico de 58 mm; esta página
// lo revierte para que "Guardar como PDF" saque el recibo completo.
const PRINT_CSS = `
@media print {
  @page { size: auto; margin: 10mm; }
  body > *:not(#pop-thermal-print-root) { display: revert !important; }
  /* El :has da la especificidad necesaria para ganarle a la regla de arriba. */
  body:has(#pop-receipt-page) nav,
  body:has(#pop-receipt-page) footer,
  body:has(#pop-receipt-page) .custom-cursor { display: none !important; }
  #pop-receipt-page { min-height: 0 !important; padding: 0 !important; background: #fff !important; }
}
`;

const money = (value: number) => `$${Number(value).toFixed(2)}`;

function ReceiptContent() {
  const folio = useParams().folio as string;
  const tokenFromUrl = useSearchParams().get("t");
  const { session } = useAuth();
  const [data, setData] = useState<ReceiptData | null>(null);
  const [token, setToken] = useState("");
  const [origin, setOrigin] = useState("");
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(() => {
    const trackingToken = tokenFromUrl || getActiveOrders().find((o) => o.folio === folio)?.tracking_token || "";
    setToken(trackingToken);
    setOrigin(window.location.origin);
    const query = trackingToken ? `?token=${encodeURIComponent(trackingToken)}` : "";
    fetchAPI<ReceiptData>(`/pedidos/seguimiento/${encodeURIComponent(folio)}${query}`)
      .then((res) => {
        setData(res);
        setError(null);
      })
      .catch((err) => setError(err.message || "No se pudo cargar el ticket."));
  }, [folio, tokenFromUrl]);

  useEffect(load, [load]);

  if (!data) {
    return (
      <div className="min-h-screen bg-[#0D0D0D] text-white flex items-center justify-center p-6">
        {error ? (
          <p role="alert" className="text-sm font-bold text-red-400 text-center">{error}</p>
        ) : (
          <div className="w-10 h-10 border-4 border-[#D96725] border-t-transparent rounded-full animate-spin" />
        )}
      </div>
    );
  }

  const { pedido, recibo } = data;
  const cancelled = pedido.estado === "cancelado";
  const showQr = recibo.reclamable && token && origin;

  return (
    <div id="pop-receipt-page" className="min-h-screen bg-[#0D0D0D] pt-24 pb-32 px-4">
      <style>{PRINT_CSS}</style>
      <div className="max-w-md mx-auto space-y-4">
        <article className="bg-white text-[#0D0D0D] rounded-3xl print:rounded-none p-6 space-y-4 text-sm">
          <header className="text-center space-y-1">
            <h1 className="text-2xl font-black uppercase tracking-tight">POP Perote</h1>
            <p className="text-xs text-neutral-600">Justo Sierra No. 11, Col. Amado Nervo, Perote, Ver.</p>
            <p className="text-xs text-neutral-600">Tel. 282-825-32-43</p>
          </header>

          <dl className="border-y border-dashed border-neutral-400 py-3 text-xs space-y-1">
            {[
              ["Folio", pedido.folio],
              ["Fecha", new Date(pedido.created_at).toLocaleString("es-MX", { timeZone: "America/Mexico_City" })],
              ["Cliente", pedido.cliente_nombre],
              ["Entrega", pedido.tipo_entrega === "domicilio" ? "A domicilio" : pedido.tipo_entrega === "mesa" ? "En mesa" : "Para recoger"],
              ["Pago", pedido.metodo_pago],
              ["Estado", pedido.estado_label],
            ].map(([label, value]) => (
              <div key={label} className="flex justify-between gap-4">
                <dt className="text-neutral-600">{label}</dt>
                <dd className="font-bold text-right">{value}</dd>
              </div>
            ))}
          </dl>

          <ul className="space-y-2">
            {pedido.items.map((item) => (
              <li key={item.id} className="flex justify-between gap-3">
                <div className="min-w-0">
                  <p className="font-bold">{item.cantidad} x {item.nombre}</p>
                  {item.opciones_resumen && <p className="text-xs text-neutral-600">{item.opciones_resumen}</p>}
                </div>
                <span className="font-bold whitespace-nowrap">{money(item.subtotal)}</span>
              </li>
            ))}
          </ul>

          <div className="border-t border-dashed border-neutral-400 pt-3 space-y-1">
            <p className="flex justify-between text-xs"><span>Subtotal</span><span>{money(pedido.subtotal)}</span></p>
            <p className="flex justify-between text-xs"><span>Envío</span><span>{money(pedido.costo_envio)}</span></p>
            {pedido.descuento > 0 && (
              <p className="flex justify-between text-xs"><span>Descuento</span><span>-{money(pedido.descuento)}</span></p>
            )}
            <p className="flex justify-between text-base font-black"><span>Total MXN</span><span>{money(pedido.total)}</span></p>
            {pedido.puntos_ganados > 0 && (
              <p className="flex justify-between text-xs font-bold"><span>POP Points ganados</span><span>+{pedido.puntos_ganados}</span></p>
            )}
          </div>

          {showQr && (
            <div className="flex flex-col items-center gap-2 border-t border-dashed border-neutral-400 pt-4 text-center break-inside-avoid">
              <QRCodeSVG value={`${origin}/pedido/${pedido.folio}/recibo?t=${token}`} size={140} />
              <p className="text-xs font-bold">Escanea para reclamar {recibo.puntos_reclamables} POP Points</p>
              <p className="text-[10px] text-neutral-600">No compartas este código: se puede usar una sola vez.</p>
            </div>
          )}

          <p className="text-center text-[10px] text-neutral-600">Este ticket no es un comprobante fiscal.</p>
        </article>

        <div className="space-y-4 print:hidden">
          {!cancelled && (
            <button
              type="button"
              onClick={() => window.print()}
              className="w-full bg-[#F2C777] hover:bg-white text-[#0D0D0D] font-black uppercase tracking-widest text-xs py-4 rounded-2xl flex items-center justify-center gap-2"
            >
              <span className="material-symbols-outlined text-lg">picture_as_pdf</span>
              Descargar PDF / Imprimir
            </button>
          )}

          {recibo.reclamable && (
            <ClaimPointsCard
              folio={pedido.folio}
              token={token}
              createdAt={pedido.created_at}
              puntos={recibo.puntos_reclamables}
              venceAt={recibo.reclamo_vence_at}
              onClaimed={load}
            />
          )}

          {recibo.puede_facturar && (
            <OrderInvoiceForm folio={pedido.folio} defaultEmail={pedido.cliente_email || session?.user.email || ""} />
          )}
          {recibo.factura_estado && !recibo.puede_facturar && (
            <p className="text-center text-xs font-bold text-white/70">
              Factura solicitada. <Link href="/mis-facturas" className="text-[#F2C777] underline">Ver estado</Link>
            </p>
          )}
          {!recibo.es_propio && !recibo.reclamable && !cancelled && (
            <p className="text-center text-xs text-white/60">
              Para facturar, sube el PDF en <Link href="/facturacion" className="text-[#F2C777] underline">Facturación</Link>.
            </p>
          )}

          <Link href={`/pedido/${pedido.folio}${token ? `?t=${token}` : ""}`} className="block text-center text-xs text-white/60 hover:text-white underline">
            Volver al seguimiento
          </Link>
        </div>
      </div>
    </div>
  );
}

export default function ReceiptPage() {
  return (
    <Suspense fallback={<div className="min-h-screen bg-[#0D0D0D]" />}>
      <ReceiptContent />
    </Suspense>
  );
}
