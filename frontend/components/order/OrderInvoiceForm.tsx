"use client";

import React, { useState } from "react";
import { APIError, fetchAPI } from "@/lib/api";
import { regimenesFiscales, usosCFDI } from "@/lib/cfdi";

const inputClass =
  "w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 text-sm text-white placeholder-white/40 focus:outline-none focus:border-[#F2C777]";

/** Solicitud de factura de un pedido propio: el ticket se adjunta en el servidor. */
export default function OrderInvoiceForm({ folio, defaultEmail }: { folio: string; defaultEmail: string }) {
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const handleSubmit = async (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await fetchAPI(`/pedidos/${encodeURIComponent(folio)}/factura`, {
        method: "POST",
        body: JSON.stringify(Object.fromEntries(new FormData(e.currentTarget))),
      });
      setDone(true);
    } catch (err) {
      setError(
        err instanceof APIError ? err.getAllMessages() : "No se pudo enviar la solicitud."
      );
    } finally {
      setBusy(false);
    }
  };

  if (done) {
    return (
      <p role="status" className="text-center text-sm font-bold text-green-400">
        Solicitud de factura enviada. Puedes ver su estado en Mis Facturas.
      </p>
    );
  }

  if (!open) {
    return (
      <button
        type="button"
        onClick={() => setOpen(true)}
        className="w-full bg-white/10 hover:bg-white/20 text-white font-black uppercase tracking-widest text-xs py-4 rounded-2xl"
      >
        Facturar este pedido
      </button>
    );
  }

  return (
    <form onSubmit={handleSubmit} className="bg-[#1C1C1C] border border-white/10 rounded-3xl p-5 space-y-3">
      <h2 className="text-sm font-black uppercase tracking-wider text-white">Datos de facturación</h2>
      <input name="rfc" required maxLength={13} placeholder="RFC" aria-label="RFC" className={`${inputClass} uppercase`} />
      <input name="razon_social" required placeholder="Nombre o razón social (como en el SAT)" aria-label="Nombre o razón social" className={inputClass} />
      <select name="regimen_fiscal" required defaultValue="" aria-label="Régimen fiscal" className={inputClass}>
        <option value="" disabled className="bg-[#1C1C1C]">Régimen fiscal</option>
        {regimenesFiscales.map((r) => (
          <option key={r} value={r} className="bg-[#1C1C1C]">{r}</option>
        ))}
      </select>
      <select name="uso_cfdi" required defaultValue="" aria-label="Uso de CFDI" className={inputClass}>
        <option value="" disabled className="bg-[#1C1C1C]">Uso de CFDI</option>
        {usosCFDI.map((u) => (
          <option key={u} value={u} className="bg-[#1C1C1C]">{u}</option>
        ))}
      </select>
      <input name="codigo_postal" required inputMode="numeric" pattern="\d{5}" maxLength={5} placeholder="Código postal fiscal" aria-label="Código postal fiscal" className={inputClass} />
      <input name="email" type="email" required defaultValue={defaultEmail} placeholder="Correo para la factura" aria-label="Correo" className={inputClass} />
      {error && <p role="alert" className="text-xs font-bold text-red-400">{error}</p>}
      <button
        type="submit"
        disabled={busy}
        className="w-full bg-[#D96725] hover:bg-[#F2C777] hover:text-[#0D0D0D] text-white font-black uppercase tracking-widest text-xs py-4 rounded-2xl disabled:opacity-50"
      >
        {busy ? "Enviando..." : "Solicitar factura"}
      </button>
    </form>
  );
}
