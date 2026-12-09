"use client";

import Link from "next/link";
import { PedidosPosBoard } from "@/components/pedidos/PedidosPosBoard";

export default function StaffPedidosPage() {
  return (
    <main className="pt-24 lg:pt-20 p-4 lg:p-10 min-h-screen bg-pop-black">
      {/* Escritorio: botón en línea. Móvil/tableta: botón flotante al alcance del pulgar. */}
      <Link
        href="/staff/capturar"
        className="fixed bottom-5 right-5 z-30 flex min-h-14 items-center gap-2 rounded-full bg-[#F2C777] px-6 text-sm font-black uppercase tracking-widest text-[#0D0D0D] shadow-2xl lg:static lg:mb-4 lg:inline-flex lg:min-h-11 lg:rounded-lg lg:shadow-none"
      >
        <span className="material-symbols-outlined text-xl lg:hidden" aria-hidden="true">add</span>
        Nuevo pedido
      </Link>
      <PedidosPosBoard />
    </main>
  );
}
