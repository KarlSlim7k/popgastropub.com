"use client";

import React, { useCallback, useEffect, useRef, useState } from "react";
import Link from "next/link";
import { toast } from "sonner";
import { fetchWithAuth, openAuthenticatedFile } from "@/lib/api";
import { useAuth } from "@/lib/auth-provider";
import {
  formatMxn,
  METODO_LABELS,
  parseMonto,
  puedeCobrar,
  type MetodoPago,
  type PagoRegistro,
} from "@/lib/cobro";
import { normalizeRole } from "@/lib/auth-session";
import { AsignarMesero, type ItemAsignable } from "./AsignarMesero";
import { CobroBadge } from "./CobroBadge";

interface PedidoCobro {
  id: number;
  folio: string;
  estado: string;
  estado_pago?: string;
  metodo_pago?: string;
  cliente_nombre?: string;
  mesa?: { id: number; nombre: string } | null;
  mesero?: { id: number; nombre: string } | null;
  items?: { id: number; nombre: string; cantidad: number; categoria_snapshot?: string | null; mesero_id?: number | null }[];
  total: number;
  saldo: number;
  cobrado_at: string | null;
  tiene_comprobante?: boolean;
  pago_validado_at?: string | null;
}

interface CobroResponse {
  message?: string;
  cobro_activo: boolean;
  pagos: PagoRegistro[];
  pedido: PedidoCobro;
}

const METODOS: { id: MetodoPago; icon: string }[] = [
  { id: "efectivo", icon: "payments" },
  { id: "terminal", icon: "credit_card" },
  { id: "transferencia", icon: "account_balance" },
];

const CAMPO =
  "min-h-12 w-full rounded-xl border border-[#732817] bg-[#0D0D0D] px-4 text-lg text-[#F2C894] outline-none focus:border-[#F2C777]";

export default function CobroPedido({ pedidoId }: { pedidoId: string }) {
  const { session } = useAuth();
  const token = session?.token ?? "";
  const autorizado = puedeCobrar(session?.user?.role);

  const [data, setData] = useState<CobroResponse | null>(null);
  const [error, setError] = useState("");
  const [metodo, setMetodo] = useState<MetodoPago>("efectivo");
  const [monto, setMonto] = useState("");
  const [recibido, setRecibido] = useState("");
  const [referencia, setReferencia] = useState("");
  const [enviando, setEnviando] = useState(false);

  // La clave se conserva en los reintentos del mismo pago y cambia si cambia lo que se envía.
  const intento = useRef<{ firma: string; key: string } | null>(null);

  const cargar = useCallback(async () => {
    if (!token) return;
    try {
      const res = await fetchWithAuth<CobroResponse>(`/oficina/pedidos/${pedidoId}/pagos`, token);
      setData(res);
      setError("");
      setMonto((actual) => (actual === "" ? String(res.pedido.saldo) : actual));
    } catch (e) {
      setError(e instanceof Error ? e.message : "No se pudo cargar el pedido.");
    }
  }, [token, pedidoId]);

  useEffect(() => {
    cargar();
  }, [cargar]);

  const saldo = data?.pedido.saldo ?? 0;
  const montoNum = parseMonto(monto);
  const recibidoNum = parseMonto(recibido);
  const montoValido = Number.isFinite(montoNum) && montoNum > 0 && montoNum <= saldo;
  const cambio = metodo === "efectivo" && Number.isFinite(recibidoNum) && montoValido ? recibidoNum - montoNum : null;
  const efectivoValido = metodo !== "efectivo" || (cambio !== null && cambio >= 0);
  const referenciaValida = metodo !== "transferencia" || referencia.trim().length > 0;
  const puedeEnviar = montoValido && efectivoValido && referenciaValida && !enviando;

  const registrar = async () => {
    if (!puedeEnviar) return;
    const firma = JSON.stringify([metodo, montoNum, metodo === "efectivo" ? recibidoNum : null, referencia.trim()]);
    if (!intento.current || intento.current.firma !== firma) {
      intento.current = { firma, key: crypto.randomUUID() };
    }

    setEnviando(true);
    try {
      const res = await fetchWithAuth<CobroResponse>(`/oficina/pedidos/${pedidoId}/pagos`, token, {
        method: "POST",
        body: JSON.stringify({
          metodo,
          monto: montoNum,
          ...(metodo === "efectivo" ? { recibido: recibidoNum } : {}),
          ...(referencia.trim() ? { referencia: referencia.trim() } : {}),
          idempotency_key: intento.current.key,
        }),
      });
      intento.current = null;
      setData(res);
      setMonto(res.pedido.saldo > 0 ? String(res.pedido.saldo) : "");
      setRecibido("");
      setReferencia("");
      toast.success(res.pedido.saldo > 0 ? "Pago registrado. Falta cobrar el saldo." : "Pedido cobrado.");
    } catch (e) {
      // Se conserva la clave: reintentar el mismo pago no lo duplica.
      toast.error(e instanceof Error ? e.message : "No se pudo registrar el pago.");
    } finally {
      setEnviando(false);
    }
  };

  const verComprobante = async () => {
    try {
      await openAuthenticatedFile(`/staff/pedidos/${pedidoId}/comprobante`, token);
    } catch {
      toast.error("No se pudo abrir el comprobante.");
    }
  };

  if (!autorizado) {
    return <p className="p-6 text-lg text-[#F2C894]">No tienes permiso para cobrar pedidos.</p>;
  }
  if (error) {
    return (
      <div className="space-y-4 p-6">
        <p className="text-lg text-[#F2C894]">{error}</p>
        <Link href="/oficina/pedidos" className="inline-flex min-h-11 items-center rounded-lg border border-[#732817] px-6 text-sm font-bold uppercase tracking-widest text-[#F2C894]">
          Volver
        </Link>
      </div>
    );
  }
  if (!data) {
    return <p className="p-6 text-lg text-[#F2C894]">Cargando…</p>;
  }

  const { pedido, pagos } = data;
  const pagado = Math.round((pedido.total - pedido.saldo) * 100) / 100;
  const cobrado = !!pedido.cobrado_at || pedido.saldo <= 0;
  const cancelado = pedido.estado === "cancelado";
  const esSpeiPendiente = pedido.metodo_pago === "transferencia" && !pedido.pago_validado_at;

  return (
    <div className="mx-auto w-full max-w-2xl space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <Link href="/oficina/pedidos" className="flex min-h-11 items-center rounded-lg border border-[#732817] px-6 text-sm font-bold uppercase tracking-widest text-[#F2C894]">
          Volver
        </Link>
        <CobroBadge cobradoAt={pedido.cobrado_at} estadoPago={pedido.estado_pago} />
      </div>

      <header>
        <h1 className="font-epilogue text-3xl font-black uppercase tracking-tighter text-[#F2C777]">
          Cobrar #{pedido.folio}
        </h1>
        <p className="text-sm uppercase tracking-widest text-[#F2C894]">
          {pedido.mesa?.nombre ?? pedido.cliente_nombre ?? "Cliente"}
        </p>
      </header>

      <AsignarMesero
        pedidoId={pedido.id}
        token={token}
        meseroId={pedido.mesero?.id ?? null}
        items={(pedido.items ?? []) as ItemAsignable[]}
        bloqueado={cobrado && normalizeRole(session?.user?.role) !== "admin"}
        onCambio={cargar}
      />

      <section className="grid grid-cols-3 gap-3 text-center" aria-label="Resumen de cobro">
        <div className="rounded-xl border border-[#732817] p-4">
          <p className="text-[11px] font-bold uppercase tracking-widest text-[#F2C894]">Total</p>
          <p className="font-mono text-xl font-black text-[#F2C777]">{formatMxn(pedido.total)}</p>
        </div>
        <div className="rounded-xl border border-[#732817] p-4">
          <p className="text-[11px] font-bold uppercase tracking-widest text-[#F2C894]">Pagado</p>
          <p className="font-mono text-xl font-black text-[#F2C777]">{formatMxn(pagado)}</p>
        </div>
        <div className="rounded-xl border-2 border-[#D96725] p-4">
          <p className="text-[11px] font-bold uppercase tracking-widest text-[#F2C894]">Saldo</p>
          <p className="font-mono text-xl font-black text-[#D96725]">{formatMxn(pedido.saldo)}</p>
        </div>
      </section>

      {!data.cobro_activo && (
        <p className="rounded-xl border border-[#D96725] p-4 text-[#F2C894]">
          El cobro desde oficina está desactivado. Actívalo en Configuración.
        </p>
      )}
      {cancelado && <p className="rounded-xl border border-[#D96725] p-4 text-[#F2C894]">Este pedido está cancelado: no se puede cobrar.</p>}

      {data.cobro_activo && !cobrado && !cancelado && (
        <section className="space-y-4" aria-label="Nuevo pago">
          <div className="grid grid-cols-3 gap-3" role="group" aria-label="Método de pago">
            {METODOS.map((m) => (
              <button
                key={m.id}
                type="button"
                aria-pressed={metodo === m.id}
                onClick={() => setMetodo(m.id)}
                className={`flex min-h-20 flex-col items-center justify-center gap-1 rounded-xl border-2 text-sm font-black uppercase tracking-widest ${
                  metodo === m.id
                    ? "border-[#F2C777] bg-[#F2C777] text-[#0D0D0D]"
                    : "border-[#732817] text-[#F2C894]"
                }`}
              >
                <span className="material-symbols-outlined text-3xl" aria-hidden="true">{m.icon}</span>
                {METODO_LABELS[m.id]}
              </button>
            ))}
          </div>

          <label className="block">
            <span className="mb-1 block text-xs font-bold uppercase tracking-widest text-[#F2C894]">
              Monto a cobrar con {METODO_LABELS[metodo].toLowerCase()}
            </span>
            <input inputMode="decimal" value={monto} onChange={(e) => setMonto(e.target.value)} className={CAMPO} />
            {monto !== "" && !montoValido && (
              <span className="mt-1 block text-sm text-[#D96725]">Debe ser mayor a cero y no pasar del saldo ({formatMxn(saldo)}).</span>
            )}
          </label>

          {metodo === "efectivo" && (
            <div className="space-y-2">
              <label className="block">
                <span className="mb-1 block text-xs font-bold uppercase tracking-widest text-[#F2C894]">Recibido</span>
                <input inputMode="decimal" value={recibido} onChange={(e) => setRecibido(e.target.value)} className={CAMPO} />
              </label>
              <p className="font-mono text-2xl font-black text-[#F2C777]" aria-live="polite">
                Cambio: {cambio !== null && cambio >= 0 ? formatMxn(cambio) : "—"}
              </p>
              {cambio !== null && cambio < 0 && (
                <p className="text-sm text-[#D96725]">Falta {formatMxn(-cambio)} para cubrir el monto.</p>
              )}
            </div>
          )}

          {metodo === "transferencia" && (
            <div className="space-y-2">
              {pedido.tiene_comprobante && (
                <button type="button" onClick={verComprobante} className="min-h-11 rounded-lg border border-[#F2C777] px-6 text-sm font-black uppercase tracking-widest text-[#F2C777]">
                  Ver comprobante
                </button>
              )}
              <label className="block">
                <span className="mb-1 block text-xs font-bold uppercase tracking-widest text-[#F2C894]">
                  Referencia o clave de rastreo (obligatoria)
                </span>
                <input value={referencia} onChange={(e) => setReferencia(e.target.value)} maxLength={100} className={CAMPO} />
              </label>
              {esSpeiPendiente && (
                <p className="text-sm text-[#F2C894]">Al registrar la transferencia también queda validado el comprobante SPEI.</p>
              )}
            </div>
          )}

          {metodo === "terminal" && (
            <label className="block">
              <span className="mb-1 block text-xs font-bold uppercase tracking-widest text-[#F2C894]">Referencia de la terminal (opcional)</span>
              <input value={referencia} onChange={(e) => setReferencia(e.target.value)} maxLength={100} className={CAMPO} />
            </label>
          )}

          <button
            type="button"
            onClick={registrar}
            disabled={!puedeEnviar}
            className="flex min-h-16 w-full items-center justify-center rounded-xl bg-[#F2C777] text-lg font-black uppercase tracking-widest text-[#0D0D0D] disabled:cursor-not-allowed disabled:opacity-40"
          >
            {enviando ? "Registrando…" : metodo === "transferencia" ? "Validar y registrar transferencia" : "Registrar pago"}
          </button>
          {montoValido && montoNum < saldo && (
            <p className="text-sm text-[#F2C894]">Pago parcial: quedarán {formatMxn(Math.round((saldo - montoNum) * 100) / 100)} por cobrar con otro método.</p>
          )}
        </section>
      )}

      {cobrado && !cancelado && (
        <p className="rounded-xl border-2 border-[#F2C777] p-4 text-center text-xl font-black uppercase tracking-widest text-[#F2C777]">
          Pedido cobrado
        </p>
      )}

      <section aria-label="Pagos registrados" className="space-y-2">
        <h2 className="text-sm font-black uppercase tracking-widest text-[#F2C894]">Pagos registrados</h2>
        {pagos.length === 0 && <p className="text-[#F2C894]">Todavía no hay pagos.</p>}
        {pagos.map((p) => (
          <div key={p.id} className={`flex items-center justify-between rounded-xl border border-[#732817] p-3 ${p.vigente ? "" : "opacity-50"}`}>
            <div>
              <p className="font-bold text-[#F2C777]">
                {METODO_LABELS[p.metodo]} {p.vigente ? "" : "(anulado)"}
              </p>
              <p className="text-xs text-[#F2C894]">
                {p.referencia ? `Ref. ${p.referencia} · ` : ""}
                {p.metodo === "efectivo" && p.recibido !== null ? `Recibido ${formatMxn(p.recibido)} · Cambio ${formatMxn(p.cambio)} · ` : ""}
                {p.registrado_por ?? ""}
              </p>
            </div>
            <p className={`font-mono text-lg font-black text-[#F2C777] ${p.vigente ? "" : "line-through"}`}>{formatMxn(p.monto)}</p>
          </div>
        ))}
      </section>
    </div>
  );
}
