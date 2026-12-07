"use client";

import Link from "next/link";
import { PedidosPosBoard } from "@/components/pedidos/PedidosPosBoard";
import { RequireRole } from "@/lib/auth-provider";

export default function OficinaPedidosPage() {
  return (
    <RequireRole roles={["oficina", "admin"]}>
      <main className="min-h-screen space-y-4 bg-[#0D0D0D] p-4 lg:p-10">
        <div className="flex flex-wrap gap-3">
          <Link href="/oficina" className="flex min-h-11 items-center rounded-lg border border-[#732817] px-6 text-sm font-bold uppercase tracking-widest text-[#F2C894]">
            Volver
          </Link>
          <Link href="/oficina/capturar" className="flex min-h-11 items-center rounded-lg bg-[#F2C777] px-6 text-sm font-black uppercase tracking-widest text-[#0D0D0D]">
            Nuevo pedido
          </Link>
        </div>
        <PedidosPosBoard autoComandas />
      </main>
    </RequireRole>
  );
}
