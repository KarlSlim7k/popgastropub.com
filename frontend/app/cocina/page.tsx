"use client";

import { KdsBoard } from "@/components/kds/KdsBoard";
import { RequireRole } from "@/lib/auth-provider";

export default function CocinaPage() {
  return (
    <RequireRole roles={["cocina", "admin"]}>
      <KdsBoard estacion="cocina" />
    </RequireRole>
  );
}
