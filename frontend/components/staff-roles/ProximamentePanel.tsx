"use client";

import { RequireRole, useAuth } from "@/lib/auth-provider";

function Panel({ titulo }: { titulo: string }) {
  const { logout } = useAuth();

  return (
    <main className="min-h-screen flex flex-col items-center justify-center gap-6 p-6 text-center bg-[#0D0D0D]">
      <h1 className="text-4xl font-black uppercase tracking-tighter font-epilogue text-[#F2C777]">{titulo}</h1>
      <p className="text-lg font-manrope text-[#F2C894]">Próximamente</p>
      <button
        type="button"
        onClick={logout}
        className="min-h-11 px-6 rounded-lg border border-[#732817] text-sm font-bold uppercase tracking-widest text-[#D96725] hover:bg-[#732817]/30 transition-colors"
      >
        Cerrar sesión
      </button>
    </main>
  );
}

export default function ProximamentePanel({ role, titulo }: { role: "oficina" | "cocina" | "barra"; titulo: string }) {
  return (
    <RequireRole roles={[role, "admin"]}>
      <Panel titulo={titulo} />
    </RequireRole>
  );
}
