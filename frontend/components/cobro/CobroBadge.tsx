import React from "react";

interface CobroBadgeProps {
  cobradoAt?: string | null;
  estadoPago?: string | null;
  className?: string;
}

/** Estado de cobro con texto (no solo color). Solo se muestra con cobro_oficina encendido. */
export function CobroBadge({ cobradoAt, estadoPago, className = "" }: CobroBadgeProps) {
  const cobrado = !!cobradoAt || estadoPago === "pagado";

  return (
    <span
      className={`inline-flex items-center gap-1 rounded-md border px-2.5 py-1 text-[10px] font-black uppercase tracking-widest ${
        cobrado
          ? "border-[#F2C777] bg-[#F2C777] text-[#0D0D0D]"
          : "border-[#D96725] bg-[#732817] text-[#F2C894]"
      } ${className}`}
    >
      <span className="material-symbols-outlined text-sm" aria-hidden="true">
        {cobrado ? "check_circle" : "payments"}
      </span>
      {cobrado ? "Cobrado" : "Por cobrar"}
    </span>
  );
}
