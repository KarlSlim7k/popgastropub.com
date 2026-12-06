"use client";

import { KdsBoard } from "@/components/kds/KdsBoard";
import { RequireRole } from "@/lib/auth-provider";

export default function BarraPage() {
  return (
    <RequireRole roles={["barra", "admin"]}>
      <KdsBoard estacion="barra" />
    </RequireRole>
  );
}
