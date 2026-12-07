"use client";

import React, { useEffect, useState } from "react";
import { createPortal } from "react-dom";
import { QRCodeSVG } from "qrcode.react";

export interface OrderItemOption {
  group_name?: string;
  name?: string;
  nombre_grupo?: string;
  nombre_opcion?: string;
  price_extra?: number;
  precio_extra?: number;
}

export interface OrderItem {
  id: number | string;
  nombre?: string;
  nombre_snapshot?: string;
  name?: string;
  cantidad?: number;
  quantity?: number;
  precio_unitario?: number;
  price?: number;
  subtotal?: number;
  options?: OrderItemOption[];
  opciones_seleccionadas?: OrderItemOption[];
  notas?: string | null;
  notas_item?: string | null;
  notes?: string | null;
}

export interface ThermalOrder {
  id: number | string;
  folio?: string;
  /** Solo comandas de estación. */
  canal?: string;
  adicional?: boolean;
  created_at?: string;
  cliente_nombre?: string;
  cliente_telefono?: string;
  tipo_entrega?: "domicilio" | "recoger" | "sucursal" | "mesa";
  mesa?: { id: number; nombre: string } | null;
  mesero?: { id: number; nombre: string } | null;
  /** Quien capturó el pedido, solo cuando no hay mesero asignado. */
  capturo?: string | null;
  zona_nombre?: string;
  direccion_envio?: string;
  direccion_calle?: string;
  direccion_colonia?: string;
  direccion_referencias?: string;
  referencias_domicilio?: string;
  metodo_pago?: string;
  pago_con?: number | null;
  cambio?: number | null;
  pago_validado_at?: string | null;
  tiempo_estimado_min?: number | null;
  subtotal?: number;
  costo_envio?: number;
  total?: number;
  items?: OrderItem[];
  notas?: string | null;
  /** Presente solo en pedidos de invitado que aún pueden reclamar puntos. */
  reclamo?: { url: string; puntos: number };
}

interface ThermalTicketProps {
  order: ThermalOrder | null;
  mode: "completo" | "cocina" | "barra" | "barra2";
  widthMm?: 58 | 80;
}

export function ThermalTicket({ order, mode, widthMm = 58 }: ThermalTicketProps) {
  const [printRoot, setPrintRoot] = useState<HTMLElement | null>(null);

  useEffect(() => {
    let el = document.getElementById("pop-thermal-print-root");
    if (!el) {
      el = document.createElement("div");
      el.id = "pop-thermal-print-root";
      document.body.appendChild(el);
    }
    setPrintRoot(el);
  }, []);

  if (!printRoot || !order) return null;

  const isDelivery = order.tipo_entrega === "domicilio";
  const address =
    order.direccion_envio ||
    [order.direccion_calle, order.direccion_colonia, order.zona_nombre].filter(Boolean).join(", ");
  const refs = order.referencias_domicilio || order.direccion_referencias;

  const content = (
    <div className={`pop-thermal-ticket ${widthMm === 80 ? "width-80mm" : "width-58mm"}`}>
      <div className="thermal-header text-center">
        <h3 className="font-black text-sm uppercase">POP PEROTE</h3>
        <p className="text-[10px]">Justo Sierra No. 11, Col. Amado Nervo</p>
        <p className="text-[10px]">Perote, Ver. · Tel: 282-825-32-43</p>
        <div className="my-1.5 border-b border-dashed border-black" />
        <div
          style={{
            backgroundColor: "#000000",
            color: "#ffffff",
            padding: "3px 4px",
            fontWeight: 900,
            fontSize: "12px",
            textAlign: "center",
          }}
        >
          {isDelivery ? "*** A DOMICILIO ***" : order.mesa ? `*** ${order.mesa.nombre.toUpperCase()} ***` : "*** PARA RECOGER ***"}
        </div>
        <h4 className="font-bold text-xs uppercase tracking-wider mt-1">
          {mode === "cocina" ? "*** COMANDA COCINA ***" : mode === "barra" ? "*** COMANDA BARRA 1 ***" : mode === "barra2" ? "*** COMANDA BARRA 2 ***" : "TICKET DE PEDIDO"}
        </h4>
        <p className="text-sm font-black mt-0.5">
          FOLIO: #{order.folio || order.id}
        </p>
        {order.adicional && <p className="text-sm font-black">*** ADICIONAL ***</p>}
        {mode !== "completo" && (order.canal || order.mesero || order.capturo) && (
          <p className="text-[10px] font-bold">
            {[order.canal && `Canal: ${order.canal}`, order.mesero && `Mesero: ${order.mesero.nombre}`, !order.mesero && order.capturo && `Capturó: ${order.capturo}`].filter(Boolean).join(" · ")}
          </p>
        )}
        <p className="text-[9px]">
          {order.created_at ? new Date(order.created_at).toLocaleString("es-MX") : new Date().toLocaleString("es-MX")}
          {order.tiempo_estimado_min ? ` · Est: ${order.tiempo_estimado_min}m` : ""}
        </p>
      </div>

      <div className="my-1.5 border-b border-dashed border-black" />

      {mode === "completo" && (
        <div className="client-info text-[10px] space-y-0.5 mb-2">
          <p><strong>CLIENTE:</strong> {order.cliente_nombre || "Mostrador"}</p>
          <p><strong>TEL:</strong> {order.cliente_telefono || "N/A"}</p>
          {isDelivery && (
            <>
              <p><strong>DIR:</strong> {address}</p>
              {refs && <p><strong>REF:</strong> {refs}</p>}
            </>
          )}
        </div>
      )}

      {mode !== "completo" && isDelivery && order.cliente_nombre && (
        <div className="text-[10px] space-y-0.5 mb-2">
          <p><strong>CLIENTE:</strong> {order.cliente_nombre}</p>
          <p><strong>TEL:</strong> {order.cliente_telefono || "N/A"}</p>
          <p><strong>DIR:</strong> {[order.direccion_calle, order.direccion_colonia].filter(Boolean).join(", ")}</p>
          {order.zona_nombre && <p><strong>ZONA:</strong> {order.zona_nombre}</p>}
          {refs && <p><strong>REF:</strong> {refs}</p>}
          <p><strong>PAGO:</strong> {(order.metodo_pago || "efectivo").toUpperCase()}</p>
          {order.metodo_pago === "efectivo" && (
            <p><strong>PAGA CON:</strong> {order.pago_con ? `$${Number(order.pago_con).toFixed(2)}` : "EXACTO"}</p>
          )}
        </div>
      )}

      <div className="my-1 border-b border-dashed border-black" />

      <div className="items-list space-y-1.5 my-1.5">
        <div className="flex justify-between font-bold text-[10px] border-b border-black pb-0.5">
          <span>CANT / PLATILLO</span>
          {mode === "completo" && <span>IMP.</span>}
        </div>
        {(order.items || []).map((item, idx) => {
          const qty = item.cantidad || item.quantity || 1;
          const name = item.nombre_snapshot || item.nombre || item.name || "Platillo";
          const unitPrice = Number(item.precio_unitario || item.price || 0);
          const itemSubtotal = Number(item.subtotal || qty * unitPrice);
          const itemOptions = item.options || item.opciones_seleccionadas || [];
          const itemNote = item.notas_item || item.notas || item.notes;

          return (
            <div key={idx} className="text-[10px] space-y-0.5 py-1 border-b border-dotted border-black">
              <div className="flex justify-between items-start font-bold">
                <span className="flex-1 pr-1">
                  <span className="text-xs font-black mr-1">{qty}x</span>
                  {name}
                </span>
                {mode === "completo" && (
                  <span className="font-mono">${itemSubtotal.toFixed(2)}</span>
                )}
              </div>
              {itemOptions.length > 0 && (
                <div className="pl-3 text-[9px]">
                  {itemOptions.map((opt, oIdx) => {
                    const gName = opt.group_name || opt.nombre_grupo;
                    const oName = opt.name || opt.nombre_opcion;
                    const extra = Number(opt.price_extra ?? opt.precio_extra ?? 0);
                    return (
                      <div key={oIdx}>
                        + {gName ? `${gName}: ` : ""}{oName}{mode === "completo" && extra > 0 ? ` (+$${extra.toFixed(2)})` : ""}
                      </div>
                    );
                  })}
                </div>
              )}
              {itemNote && (
                <div className="pl-3 text-[9px] font-bold uppercase">
                  * NOTA: {itemNote}
                </div>
              )}
            </div>
          );
        })}
      </div>

      {order.notas && (
        <div className="my-1.5 p-1 border border-black text-[10px]">
          <strong>NOTA PEDIDO:</strong> {order.notas}
        </div>
      )}

      {mode === "completo" && (
        <>
          <div className="my-1.5 border-b border-dashed border-black" />
          <div className="totals text-[10px] space-y-0.5 font-mono">
            <div className="flex justify-between">
              <span>Subtotal:</span>
              <span>${Number(order.subtotal || 0).toFixed(2)}</span>
            </div>
            {Number(order.costo_envio || 0) > 0 && (
              <div className="flex justify-between">
                <span>Envío:</span>
                <span>${Number(order.costo_envio || 0).toFixed(2)}</span>
              </div>
            )}
            <div className="flex justify-between font-black text-xs pt-1 border-t border-black">
              <span>TOTAL:</span>
              <span>${Number(order.total || 0).toFixed(2)}</span>
            </div>
          </div>

          <div className="my-1.5 border-b border-dashed border-black" />
          <div className="payment-info text-[10px] space-y-0.5">
            <p><strong>PAGO:</strong> {(order.metodo_pago || "efectivo").toUpperCase()}</p>
            {order.metodo_pago === "efectivo" && (
              order.pago_con !== null && order.pago_con !== undefined && Number(order.pago_con) > 0 ? (
                <>
                  <p><strong>PAGA CON:</strong> ${Number(order.pago_con).toFixed(2)}</p>
                  <p className="font-black text-xs">
                    <strong>CAMBIO:</strong> ${Number(order.cambio || 0).toFixed(2)}
                  </p>
                </>
              ) : (
                <p><strong>PAGO EXACTO</strong></p>
              )
            )}
            {order.metodo_pago === "transferencia" && (
              <p className="font-black text-center mt-1">
                {order.pago_validado_at ? "*** SPEI VALIDADO ***" : "*** SPEI POR VALIDAR ***"}
              </p>
            )}
            {order.metodo_pago === "terminal" && (
              <p className="font-black text-center mt-1">
                *** LLEVAR TERMINAL FÍSICA ***
              </p>
            )}
          </div>
        </>
      )}

      {mode === "completo" && order.reclamo && (
        <>
          <div className="my-2 border-b border-dashed border-black" />
          <div className="text-center" style={{ breakInside: "avoid" }}>
            <p className="font-black text-[11px] uppercase">
              {order.reclamo.puntos > 0
                ? `Escanea y gana ${order.reclamo.puntos} POP Points`
                : "Escanea tu ticket digital"}
            </p>
            {/* Corrección "L": menos módulos, más legibles en 203 dpi. */}
            <QRCodeSVG
              value={order.reclamo.url}
              level="L"
              marginSize={2}
              style={{ width: "36mm", height: "36mm", display: "block", margin: "1mm auto" }}
            />
            <p className="text-[9px]">Válido 7 días · un solo uso</p>
          </div>
        </>
      )}

      <div className="my-2 border-b border-dashed border-black" />
      {mode !== "completo" ? (
        <div className="thermal-footer text-center text-[8px]">
          <p className="pt-2">--- CORTE MANUAL ---</p>
        </div>
      ) : (
      <div className="thermal-footer text-center text-[9px] space-y-0.5">
        <p className="font-bold">¡GRACIAS POR SU PREFERENCIA!</p>
        <p>popgastropub.com</p>
        <p className="pt-2 text-[8px]">--- CORTE MANUAL ---</p>
      </div>
      )}
    </div>
  );

  return createPortal(content, printRoot);
}
