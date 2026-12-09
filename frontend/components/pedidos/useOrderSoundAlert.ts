"use client";

import { useEffect, useRef, useCallback } from "react";
import { reproducirTono, desbloquearAudio } from "@/lib/useSoundAlert";

export function useOrderSoundAlert(enabled: boolean, pendingCount: number) {
  // El tono y el desbloqueo del audio viven en lib/useSoundAlert (compartido con las demás pantallas).
  const playChime = useCallback(() => {
    reproducirTono("pedido_nuevo");
  }, []);

  const unlockAudio = useCallback(() => {
    desbloquearAudio();
    playChime();
  }, [playChime]);

  useEffect(() => {
    if (!enabled || pendingCount <= 0) return;

    // Play immediately on mount or when count becomes > 0
    playChime();

    // Repeat every 4.5s while pendingCount > 0 and enabled
    const interval = setInterval(() => {
      playChime();
    }, 4500);

    return () => clearInterval(interval);
  }, [enabled, pendingCount, playChime]);

  // Vibración en móvil/tableta cuando llega un pedido nuevo (no depende del sonido).
  const prevPending = useRef<number | null>(null);
  useEffect(() => {
    const prev = prevPending.current;
    prevPending.current = pendingCount;
    if (prev !== null && pendingCount > prev && typeof navigator !== "undefined" && "vibrate" in navigator) {
      navigator.vibrate([200, 100, 200]);
    }
  }, [pendingCount]);

  return { unlockAudio, playChime };
}

/** Mantiene la pantalla encendida mientras el tablero está visible (meseros con tableta/celular). */
export function useWakeLock() {
  useEffect(() => {
    if (typeof navigator === "undefined" || !("wakeLock" in navigator)) return;
    let lock: WakeLockSentinel | null = null;
    let cancelled = false;

    const request = async () => {
      try {
        const l = await navigator.wakeLock.request("screen");
        if (cancelled) {
          l.release().catch(() => {});
          return;
        }
        lock = l;
      } catch {
        // Sin permiso o batería baja: se ignora.
      }
    };
    const onVisible = () => {
      if (document.visibilityState === "visible") request();
    };

    request();
    document.addEventListener("visibilitychange", onVisible);
    return () => {
      cancelled = true;
      document.removeEventListener("visibilitychange", onVisible);
      lock?.release().catch(() => {});
    };
  }, []);
}
