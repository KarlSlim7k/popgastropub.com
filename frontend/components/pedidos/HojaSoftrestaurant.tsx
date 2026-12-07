"use client";

import { useState } from "react";
import { createPortal } from "react-dom";
import { toast } from "sonner";
import { fetchAPI } from "@/lib/api";

/** Hoja de respaldo para recapturar el pedido en Softrestaurant (oficina y admin). */
export function BotonHojaSoftrestaurant({ pedidoId }: { pedidoId: number | string }) {
  const [texto, setTexto] = useState<string | null>(null);

  const abrir = async () => {
    try {
      const res = await fetchAPI<{ texto: string }>(`/staff/pedidos/${pedidoId}/hoja-sr`);
      setTexto(res.texto);
    } catch (err) {
      toast.error(err instanceof Error ? err.message : "No se pudo abrir la hoja");
    }
  };

  const copiar = async () => {
    try {
      await navigator.clipboard.writeText(texto ?? "");
      toast.success("Hoja copiada");
    } catch {
      toast.error("No se pudo copiar: selecciona el texto y cópialo a mano");
    }
  };

  return (
    <>
      <button
        type="button"
        onClick={abrir}
        className="flex min-h-11 items-center rounded-xl border border-[#F2C777] px-3.5 py-2 text-[10px] font-black uppercase tracking-widest text-[#F2C777] hover:bg-[#732817]"
      >
        Hoja para Softrestaurant
      </button>
      {texto !== null &&
        createPortal(
          <div
            role="dialog"
            aria-modal="true"
            aria-label="Hoja para Softrestaurant"
            className="fixed inset-0 z-50 flex items-center justify-center bg-[#0D0D0D]/90 p-4"
          >
            <div className="flex max-h-full w-full max-w-lg flex-col gap-4 rounded-2xl border border-[#732817] bg-[#0D0D0D] p-5">
              <h2 className="text-lg font-black uppercase text-[#F2C777]">Hoja para Softrestaurant</h2>
              <pre className="select-all overflow-auto whitespace-pre-wrap rounded-lg border border-[#732817] p-4 text-base leading-relaxed text-[#F2C894]">
                {texto}
              </pre>
              <div className="flex justify-end gap-3">
                <button
                  type="button"
                  onClick={() => setTexto(null)}
                  className="min-h-11 rounded-lg border border-[#732817] px-5 text-sm font-bold uppercase text-[#F2C894]"
                >
                  Cerrar
                </button>
                <button
                  type="button"
                  onClick={copiar}
                  className="min-h-11 rounded-lg bg-[#F2C777] px-5 text-sm font-black uppercase text-[#0D0D0D]"
                >
                  Copiar
                </button>
              </div>
            </div>
          </div>,
          document.body
        )}
    </>
  );
}
