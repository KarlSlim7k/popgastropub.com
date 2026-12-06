"use client";

import CapturaPedido from "@/components/captura/CapturaPedido";

export default function StaffCapturarPage() {
  return (
    <main className="min-h-screen bg-[#0D0D0D] p-4 pt-24 lg:p-10 lg:pt-20">
      <CapturaPedido volverHref="/staff/pedidos" />
    </main>
  );
}
