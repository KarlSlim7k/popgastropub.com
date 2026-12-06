"use client";

import React, { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import { toast } from "sonner";
import { fetchWithAuth } from "@/lib/api";
import { RequireRole, useAuth } from "@/lib/auth-provider";

interface Factura {
  id: number;
  folio: string;
  rfc: string;
  razon_social: string;
  uso_cfdi: string;
  email: string | null;
  estado: string;
  puede_marcar_enviada: boolean;
  created_at: string | null;
}

const ESTADO_TEXTO: Record<string, string> = {
  recibida: "Recibida",
  en_proceso: "En proceso",
  enviada_contadores: "Enviada al contador",
  completada: "Completada",
  rechazada: "Rechazada",
};

function Facturas() {
  const { session } = useAuth();
  const token = session?.token ?? "";
  const [facturas, setFacturas] = useState<Factura[]>([]);
  const [cargando, setCargando] = useState(true);
  const [confirmando, setConfirmando] = useState<number | null>(null);
  const [enviando, setEnviando] = useState<number | null>(null);

  const cargar = useCallback(async () => {
    if (!token) return;
    try {
      const res = await fetchWithAuth<{ data: Factura[] }>("/oficina/facturas?per_page=50", token);
      setFacturas(res.data ?? []);
    } catch {
      toast.error("No se pudieron cargar las facturas.");
    } finally {
      setCargando(false);
    }
  }, [token]);

  useEffect(() => {
    cargar();
  }, [cargar]);

  const marcar = async (f: Factura) => {
    setEnviando(f.id);
    try {
      await fetchWithAuth(`/oficina/facturas/${f.id}/enviada`, token, { method: "PATCH", body: JSON.stringify({}) });
      toast.success(`${f.folio} marcada como enviada al contador.`);
      setConfirmando(null);
      await cargar();
    } catch (e: any) {
      toast.error(e?.message || "No se pudo marcar la factura.");
    } finally {
      setEnviando(null);
    }
  };

  return (
    <main className="min-h-screen bg-[#0D0D0D] px-4 py-6 text-[#F2C894] lg:px-10">
      <div className="mx-auto max-w-4xl space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <h1 className="font-epilogue text-3xl font-black uppercase tracking-tighter text-[#F2C777]">Facturas</h1>
          <Link href="/oficina" className="flex min-h-11 items-center rounded-lg border border-[#732817] px-6 text-sm font-bold uppercase tracking-widest text-[#F2C894]">
            Volver
          </Link>
        </div>
        {cargando && <p>Cargando…</p>}
        {!cargando && facturas.length === 0 && <p className="rounded-xl border border-[#732817] p-4">No hay facturas.</p>}
        <ul className="space-y-3">
          {facturas.map((f) => (
            <li key={f.id} className="space-y-3 rounded-xl border border-[#732817] p-4">
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="space-y-1">
                  <p className="text-lg font-bold text-[#F2C777]">
                    {f.folio} · {f.razon_social}
                  </p>
                  <p className="text-sm">RFC {f.rfc} · Uso CFDI {f.uso_cfdi}</p>
                  {f.email && <p className="text-sm">{f.email}</p>}
                  <p className="inline-block rounded-md border border-[#F2C777] px-2 py-0.5 text-xs font-black uppercase tracking-wider text-[#F2C777]">
                    {ESTADO_TEXTO[f.estado] ?? f.estado}
                  </p>
                </div>
                {f.puede_marcar_enviada && confirmando !== f.id && (
                  <button
                    type="button"
                    onClick={() => setConfirmando(f.id)}
                    className="min-h-12 rounded-xl bg-[#F2C777] px-5 text-sm font-black uppercase tracking-widest text-[#0D0D0D]"
                  >
                    Marcar enviada al contador
                  </button>
                )}
              </div>
              {confirmando === f.id && (
                <div role="alertdialog" aria-label="Confirmar" className="space-y-3 rounded-xl border-2 border-[#D96725] bg-[#732817]/30 p-3">
                  <p className="font-bold text-[#F2C777]">
                    ¿Ya mandaste {f.folio} al contador? Se avisará al cliente y esto no se puede deshacer aquí.
                  </p>
                  <div className="flex flex-wrap gap-3">
                    <button
                      type="button"
                      disabled={enviando === f.id}
                      onClick={() => marcar(f)}
                      className="min-h-12 rounded-xl bg-[#D96725] px-5 text-sm font-black uppercase tracking-widest text-[#0D0D0D] disabled:opacity-50"
                    >
                      {enviando === f.id ? "Guardando…" : "Sí, ya la mandé"}
                    </button>
                    <button
                      type="button"
                      onClick={() => setConfirmando(null)}
                      className="min-h-12 rounded-xl border border-[#732817] px-5 text-sm font-bold uppercase tracking-widest text-[#F2C894]"
                    >
                      No, volver
                    </button>
                  </div>
                </div>
              )}
            </li>
          ))}
        </ul>
      </div>
    </main>
  );
}

export default function OficinaFacturasPage() {
  return (
    <RequireRole roles={["oficina", "admin"]}>
      <Facturas />
    </RequireRole>
  );
}
