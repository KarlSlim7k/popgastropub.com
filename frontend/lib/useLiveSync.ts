"use client";

import { useCallback, useEffect, useRef } from "react";

interface LiveSyncOptions {
  /** Milisegundos entre consultas (por defecto 8 s). */
  intervalMs?: number;
  /** Si es false no consulta (por ejemplo, sin sesión). */
  enabled?: boolean;
}

/**
 * Consulta periódica para mantener una pantalla al día sin recargar la página.
 * - Consulta al montar y cada `intervalMs` solo con la pestaña visible.
 * - Al volver a la pestaña o recuperar la conexión consulta de inmediato.
 * - Si `load` lanza error, espacia los reintentos (hasta 8x) y vuelve al ritmo normal al recuperarse.
 * `load` puede cambiar en cada render: siempre se usa la última versión.
 * Devuelve `refresh` para forzar una consulta (p. ej. tras una acción del usuario).
 */
export function useLiveSync(load: () => Promise<unknown> | void, options: LiveSyncOptions = {}) {
  const { intervalMs = 8000, enabled = true } = options;
  const loadRef = useRef(load);
  useEffect(() => {
    loadRef.current = load;
  });
  const busy = useRef(false);
  const failures = useRef(0);
  const nextAt = useRef(0);

  const run = useCallback(async (force = false) => {
    if (busy.current) return;
    if (!force && Date.now() < nextAt.current) return;
    busy.current = true;
    try {
      await loadRef.current();
      failures.current = 0;
      nextAt.current = 0;
    } catch {
      failures.current = Math.min(failures.current + 1, 3);
      nextAt.current = Date.now() + intervalMs * 2 ** failures.current;
    } finally {
      busy.current = false;
    }
  }, [intervalMs]);

  useEffect(() => {
    if (!enabled) return;
    run(true);

    const timer = window.setInterval(() => {
      if (document.visibilityState === "visible") run();
    }, intervalMs);
    const reanudar = () => {
      if (document.visibilityState === "visible") run(true);
    };
    document.addEventListener("visibilitychange", reanudar);
    window.addEventListener("online", reanudar);

    return () => {
      window.clearInterval(timer);
      document.removeEventListener("visibilitychange", reanudar);
      window.removeEventListener("online", reanudar);
    };
  }, [enabled, intervalMs, run]);

  const refresh = useCallback(() => run(true), [run]);
  return { refresh };
}
