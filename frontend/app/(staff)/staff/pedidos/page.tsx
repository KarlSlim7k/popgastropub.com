"use client";

import Link from "next/link";
import { PedidosPosBoard } from "@/components/pedidos/PedidosPosBoard";

export default function StaffPedidosPage() {
  return (
    <main className="pt-24 lg:pt-20 p-4 lg:p-10 min-h-screen bg-pop-black">
      <Link
        href="/staff/capturar"
        className="mb-4 inline-flex min-h-11 items-center rounded-lg bg-[#F2C777] px-6 text-sm font-black uppercase tracking-widest text-[#0D0D0D]"
      >
        Nuevo pedido
      </Link>
      <PedidosPosBoard />
    </main>
  );
}
