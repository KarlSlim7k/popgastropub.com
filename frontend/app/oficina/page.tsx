"use client";

import { OficinaHome } from "@/components/oficina/OficinaHome";
import { RequireRole } from "@/lib/auth-provider";

export default function OficinaPage() {
  return (
    <RequireRole roles={["oficina", "admin"]}>
      <OficinaHome />
    </RequireRole>
  );
}
