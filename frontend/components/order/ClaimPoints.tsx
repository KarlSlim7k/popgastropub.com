"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
import { fetchAPI } from "@/lib/api";
import { useAuth } from "@/lib/auth-provider";
import { normalizeRole } from "@/lib/auth-session";
import { getActiveOrders, getClaimableOrders, markOrdersLinked, saveActiveOrder } from "./cart-storage";
import { ActiveOrderRecord } from "./order-types";

interface ClaimResult {
  reclamados: { folio: string; puntos: number; pendiente_entrega: boolean }[];
  puntos_acreditados: number;
  nuevo_saldo: number;
}

async function claimOrders(orders: ActiveOrderRecord[]): Promise<string> {
  const result = await fetchAPI<ClaimResult>("/pedidos/reclamar", {
    method: "POST",
    body: JSON.stringify({
      pedidos: orders.map((o) => ({ folio: o.folio, token: o.tracking_token })),
    }),
  });
  markOrdersLinked(orders.map((o) => o.folio));

  if (result.reclamados.length === 0) return "No había pedidos pendientes de vincular.";
  if (result.puntos_acreditados > 0) {
    return `¡Listo! Sumaste ${result.puntos_acreditados} POP Points. Saldo: ${result.nuevo_saldo}.`;
  }
  return "Pedido vinculado. Los puntos se suman cuando se entregue.";
}

function useClaim() {
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  const claim = async (orders: ActiveOrderRecord[], onDone?: () => void) => {
    setBusy(true);
    setError(null);
    try {
      setMessage(await claimOrders(orders));
      onDone?.();
    } catch (err) {
      setError(err instanceof Error ? err.message : "No se pudieron reclamar los puntos.");
    } finally {
      setBusy(false);
    }
  };

  return { busy, message, error, claim };
}

const buttonClass =
  "bg-[#D96725] hover:bg-[#F2C777] hover:text-[#0D0D0D] text-white font-black uppercase tracking-widest text-xs px-5 py-3 rounded-xl transition-all disabled:opacity-50";

interface CardProps {
  folio: string;
  token: string;
  createdAt: string;
  puntos: number;
  venceAt?: string | null;
  onClaimed?: () => void;
}

/** Tarjeta para un pedido de invitado, en el seguimiento y en el recibo. */
export function ClaimPointsCard({ folio, token, createdAt, puntos, venceAt, onClaimed }: CardProps) {
  const { session, isLoading } = useAuth();
  const { busy, message, error, claim } = useClaim();

  // Se guarda en este dispositivo para poder reclamar después de crear la cuenta,
  // incluso si se llegó aquí escaneando el QR del recibo.
  useEffect(() => {
    if (isLoading || session || !token) return;
    if (getActiveOrders().some((o) => o.folio === folio)) return;
    saveActiveOrder({ folio, tracking_token: token, created_at: createdAt, invitado: true });
  }, [isLoading, session, folio, token, createdAt]);

  if (isLoading || !token) return null;
  if (session && normalizeRole(session.user.role) !== "cliente") return null;

  const vence = venceAt
    ? new Date(venceAt).toLocaleDateString("es-MX", { day: "numeric", month: "long" })
    : null;
  const returnTo = encodeURIComponent(`/pedido/${folio}/recibo?t=${token}`);

  return (
    <div className="bg-[#1C1C1C] border border-[#F2C777]/40 rounded-3xl p-5 space-y-3 text-center print:hidden">
      {message ? (
        <p role="status" className="text-sm font-bold text-green-400">{message}</p>
      ) : (
        <>
          <p className="text-sm font-black text-white">
            {puntos > 0 ? `Este pedido vale ${puntos} POP Points` : "Vincula este pedido a tu cuenta"}
          </p>
          {vence && <p className="text-xs text-white/60">Puedes reclamarlos hasta el {vence}.</p>}
          {session ? (
            <button
              type="button"
              disabled={busy}
              className={buttonClass}
              onClick={() => claim([{ folio, tracking_token: token, created_at: createdAt }], onClaimed)}
            >
              {busy ? "Reclamando..." : "Reclamar mis puntos"}
            </button>
          ) : (
            <div className="flex flex-wrap justify-center gap-3">
              <Link href="/registro" className={buttonClass}>Crear cuenta</Link>
              <Link
                href={`/login?redirect=${returnTo}`}
                className="bg-white/10 hover:bg-white/20 text-white font-black uppercase tracking-widest text-xs px-5 py-3 rounded-xl"
              >
                Iniciar sesión
              </Link>
            </div>
          )}
          {error && <p role="alert" className="text-xs font-bold text-red-400">{error}</p>}
        </>
      )}
    </div>
  );
}

/** Aviso en el panel del cliente cuando este dispositivo tiene pedidos sin vincular. */
export function ClaimPointsBanner() {
  const { session } = useAuth();
  const [orders, setOrders] = useState<ActiveOrderRecord[]>([]);
  const { busy, message, error, claim } = useClaim();
  const [closed, setClosed] = useState(false);

  useEffect(() => {
    if (session) setOrders(getClaimableOrders());
  }, [session]);

  if (!session || closed || orders.length === 0) return null;

  return (
    <div className="fixed bottom-24 lg:bottom-6 inset-x-4 mx-auto max-w-md z-40 bg-[#1C1C1C] border border-[#F2C777]/40 rounded-3xl p-4 shadow-2xl flex items-center gap-3">
      <div className="flex-grow min-w-0">
        <p role="status" className="text-xs font-bold text-white">
          {message ??
            (orders.length === 1
              ? "Tienes 1 pedido sin vincular a tu cuenta."
              : `Tienes ${orders.length} pedidos sin vincular a tu cuenta.`)}
        </p>
        {error && <p role="alert" className="text-xs font-bold text-red-400">{error}</p>}
      </div>
      {!message && (
        <button type="button" disabled={busy} onClick={() => claim(orders)} className={`shrink-0 ${buttonClass}`}>
          {busy ? "..." : "Reclamar puntos"}
        </button>
      )}
      <button type="button" aria-label="Cerrar aviso" onClick={() => setClosed(true)} className="shrink-0 text-white/50 hover:text-white">
        <span className="material-symbols-outlined">close</span>
      </button>
    </div>
  );
}
