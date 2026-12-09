"use client";

import { useCallback, useEffect, useState } from "react";

export type TipoSonido = "pedido_nuevo" | "pedido_listo" | "pago_pendiente" | "factura" | "reserva" | "info";

/** Notas (Hz) y duración por tipo: cada evento se distingue de oído. */
const TONOS: Record<TipoSonido, { notas: number[]; paso: number; dur: number }> = {
  pedido_nuevo: { notas: [880, 1320], paso: 0.15, dur: 0.6 },
  pedido_listo: { notas: [660, 880, 1100], paso: 0.12, dur: 0.45 },
  pago_pendiente: { notas: [520, 520, 780], paso: 0.18, dur: 0.4 },
  factura: { notas: [988, 740], paso: 0.14, dur: 0.45 },
  reserva: { notas: [784, 988, 784], paso: 0.14, dur: 0.4 },
  info: { notas: [740], paso: 0, dur: 0.4 },
};

const LS_MUTE = "pop_sonido_silencio";
const LS_VOL = "pop_sonido_volumen";
const EVENTO_CAMBIO = "pop-sonido-cambio";

let ctx: AudioContext | null = null;

function obtenerCtx(): AudioContext | null {
  if (typeof window === "undefined") return null;
  if (!ctx) {
    const Clase = window.AudioContext || (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
    if (!Clase) return null;
    ctx = new Clase();
  }
  return ctx;
}

function leerAjustes() {
  if (typeof window === "undefined") return { silenciado: false, volumen: 0.8 };
  const vol = Number(localStorage.getItem(LS_VOL));
  return {
    silenciado: localStorage.getItem(LS_MUTE) === "1",
    volumen: Number.isFinite(vol) && vol > 0 ? Math.min(vol, 1) : 0.8,
  };
}

/** Reproduce el tono del tipo indicado. Devuelve false si el navegador bloquea el audio. */
export function reproducirTono(tipo: TipoSonido = "info", ignorarSilencio = false): boolean {
  const { silenciado, volumen } = leerAjustes();
  if (silenciado && !ignorarSilencio) return true;
  try {
    const c = obtenerCtx();
    if (!c) return false;
    if (c.state === "suspended") c.resume().catch(() => {});
    if (c.state !== "running") return false;
    const { notas, paso, dur } = TONOS[tipo] ?? TONOS.info;
    const t0 = c.currentTime;
    notas.forEach((freq, i) => {
      const inicio = t0 + i * paso;
      const osc = c.createOscillator();
      const gain = c.createGain();
      osc.type = "sine";
      osc.frequency.setValueAtTime(freq, inicio);
      gain.gain.setValueAtTime(0.3 * volumen, inicio);
      gain.gain.exponentialRampToValueAtTime(0.001, inicio + dur);
      osc.connect(gain);
      gain.connect(c.destination);
      osc.start(inicio);
      osc.stop(inicio + dur);
    });
    return true;
  } catch {
    return false;
  }
}

/** Desbloquea el audio (requiere un gesto del usuario). */
export function desbloquearAudio(): boolean {
  try {
    const c = obtenerCtx();
    if (!c) return false;
    if (c.state === "suspended") c.resume().catch(() => {});
    return true;
  } catch {
    return false;
  }
}

/**
 * Estado del sonido de alertas: silencio y volumen guardados en este dispositivo,
 * y si el navegador ya permite reproducir (hace falta un toque del usuario).
 */
export function useSoundAlert() {
  const [ajustes, setAjustes] = useState({ silenciado: false, volumen: 0.8 });
  const [desbloqueado, setDesbloqueado] = useState(false);

  useEffect(() => {
    const sync = () => setAjustes(leerAjustes());
    sync();
    const revisar = () => setDesbloqueado(!!ctx && ctx.state === "running");
    revisar();
    const t = window.setInterval(revisar, 1500);
    // Cualquier toque en la página desbloquea el audio sin avisar.
    const gesto = () => {
      desbloquearAudio();
      revisar();
    };
    window.addEventListener("pointerdown", gesto, { passive: true });
    window.addEventListener("keydown", gesto);
    window.addEventListener(EVENTO_CAMBIO, sync);
    return () => {
      window.clearInterval(t);
      window.removeEventListener("pointerdown", gesto);
      window.removeEventListener("keydown", gesto);
      window.removeEventListener(EVENTO_CAMBIO, sync);
    };
  }, []);

  const guardar = (clave: string, valor: string) => {
    localStorage.setItem(clave, valor);
    window.dispatchEvent(new Event(EVENTO_CAMBIO));
  };

  const activar = useCallback(() => {
    desbloquearAudio();
    setDesbloqueado(true);
    reproducirTono("info", true);
  }, []);

  const setSilenciado = useCallback((v: boolean) => guardar(LS_MUTE, v ? "1" : "0"), []);
  const setVolumen = useCallback((v: number) => guardar(LS_VOL, String(v)), []);
  const reproducir = useCallback((tipo: TipoSonido) => reproducirTono(tipo), []);

  return { ...ajustes, desbloqueado, activar, setSilenciado, setVolumen, reproducir };
}
