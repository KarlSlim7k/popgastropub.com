"use client";

import CapturaPedido from "@/components/captura/CapturaPedido";
import { RequireRole } from "@/lib/auth-provider";

export default function OficinaCapturarPage() {
  return (
    <RequireRole roles={["oficina", "admin"]}>
      <main className="min-h-screen bg-[#0D0D0D] p-4 lg:p-10">
        <CapturaPedido volverHref="/oficina" />
      </main>
    </RequireRole>
  );
}
