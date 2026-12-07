"use client";

import { KdsBoard } from "@/components/kds/KdsBoard";
import { RequireRole } from "@/lib/auth-provider";

export default function Barra2Page() {
  return (
    <RequireRole roles={["barra", "admin"]}>
      <KdsBoard estacion="barra2" />
    </RequireRole>
  );
}
