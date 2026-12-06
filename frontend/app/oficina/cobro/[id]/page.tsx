"use client";

import { useParams } from "next/navigation";
import CobroPedido from "@/components/cobro/CobroPedido";
import { RequireRole } from "@/lib/auth-provider";

export default function OficinaCobroPage() {
  const params = useParams<{ id: string }>();

  return (
    <RequireRole roles={["oficina", "admin"]}>
      <main className="min-h-screen bg-[#0D0D0D] p-4 lg:p-10">
        <CobroPedido pedidoId={params.id} />
      </main>
    </RequireRole>
  );
}
