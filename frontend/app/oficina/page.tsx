"use client";

import Link from "next/link";
import { PorCobrarLista } from "@/components/cobro/PorCobrarLista";
import { RequireRole, useAuth } from "@/lib/auth-provider";

const BOTON = "flex min-h-24 w-full items-center justify-center rounded-xl px-6 text-xl font-black uppercase tracking-widest";

function PanelOficina() {
  const { logout } = useAuth();

  return (
    <main className="flex min-h-screen flex-col items-center justify-center gap-6 bg-[#0D0D0D] p-6 text-center">
      <h1 className="font-epilogue text-4xl font-black uppercase tracking-tighter text-[#F2C777]">Oficina</h1>
      <div className="flex w-full max-w-md flex-col gap-4">
        <Link href="/oficina/capturar" className={`${BOTON} bg-[#F2C777] text-[#0D0D0D]`}>
          Nuevo pedido
        </Link>
        <Link href="/oficina/pedidos" className={`${BOTON} border-2 border-[#732817] text-[#F2C894]`}>
          Pedidos activos
        </Link>
      </div>
      <PorCobrarLista />
      <button
        type="button"
        onClick={logout}
        className="min-h-11 rounded-lg border border-[#732817] px-6 text-sm font-bold uppercase tracking-widest text-[#D96725] transition-colors hover:bg-[#732817]/30"
      >
        Cerrar sesión
      </button>
    </main>
  );
}

export default function OficinaPage() {
  return (
    <RequireRole roles={["oficina", "admin"]}>
      <PanelOficina />
    </RequireRole>
  );
}
