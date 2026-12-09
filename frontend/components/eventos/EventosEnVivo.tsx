"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { usePathname, useRouter } from "next/navigation";
import { toast } from "sonner";
import { useAuth } from "@/lib/auth-provider";
import { fetchWithAuth } from "@/lib/api";
import { useLiveSync } from "@/lib/useLiveSync";
import { useSoundAlert, type TipoSonido } from "@/lib/useSoundAlert";
import { usePushNotifications } from "@/lib/usePushNotifications";

interface Evento {
  id: number;
  tipo: string;
  titulo: string;
  cuerpo: string | null;
  url: string | null;
  created_at: string;
}

interface RespuestaEventos {
  data: Evento[];
  ultimo_id: number;
  inicial: boolean;
}

const SONIDO_POR_TIPO: Record<string, TipoSonido> = {
  pedido_nuevo: "pedido_nuevo",
  comanda: "pedido_nuevo",
  pedido_listo: "pedido_listo",
  pago_pendiente: "pago_pendiente",
  factura: "factura",
  reserva: "reserva",
  pedido_estado: "pedido_listo",
};

const LS_LEIDO = "pop_eventos_leido";
const LS_POS = "pop_eventos_pos";
const TAM = 44;
// Acoplada al borde derecho: una pestaña estrecha que no tapa los botones del contenido.
const POS_INICIAL = { right: 0, bottom: 112 };
// Pantallas operativas donde el aviso de "Activar sonido" debe verse bien.
const RUTAS_OPERATIVAS = /^\/(cocina|barra|barra2|staff\/pedidos|admin\/pedidos|oficina)/;
const TITULO_BASE = "POP Perote";

/** Las URLs del backend son genéricas; cada rol tiene su propia pantalla. */
function urlParaRol(url: string | null, role: string): string | null {
  if (!url) return null;
  if (role === "oficina") {
    if (url.startsWith("/staff/pedidos")) return "/oficina/pedidos";
    if (url.startsWith("/admin/facturacion")) return "/oficina/facturas";
  }
  if (role === "admin") {
    if (url.startsWith("/staff/pedidos")) return "/admin/pedidos";
    if (url.startsWith("/staff/reservaciones")) return "/admin/reservas";
  }
  return url;
}

/**
 * Avisos en vivo para todos los roles: sonido por tipo de evento, aviso en pantalla,
 * vibración, contador en el título de la pestaña y una campana con el historial reciente.
 * Se monta una sola vez en el layout raíz.
 */
export default function EventosEnVivo() {
  const { session } = useAuth();
  const router = useRouter();
  const pathname = usePathname();
  const role = session?.user?.role ?? "";
  const esPersonal = !!role && role !== "cliente";
  const sonido = useSoundAlert();
  const push = usePushNotifications(session?.token ?? null);

  const [lista, setLista] = useState<Evento[]>([]);
  const [leido, setLeido] = useState(0);
  const [abierta, setAbierta] = useState(false);
  const ultimo = useRef<number | null>(null);
  // Posición arrastrable (distancia a la esquina inferior derecha) para no tapar botones de cada pantalla.
  const [pos, setPos] = useState(POS_INICIAL);
  const arrastre = useRef<{ x: number; y: number; right: number; bottom: number; movido: boolean } | null>(null);
  const pathRef = useRef(pathname);
  useEffect(() => {
    pathRef.current = pathname;
  }, [pathname]);

  const limitar = useCallback((p: { right: number; bottom: number }) => ({
    right: Math.min(Math.max(0, p.right), Math.max(4, window.innerWidth - TAM - 4)),
    bottom: Math.min(Math.max(4, p.bottom), Math.max(4, window.innerHeight - TAM - 4)),
  }), []);

  useEffect(() => {
    setLeido(Number(localStorage.getItem(LS_LEIDO)) || 0);
    try {
      const guardada = JSON.parse(localStorage.getItem(LS_POS) ?? "null");
      if (guardada && typeof guardada.right === "number") setPos(limitar(guardada));
    } catch {}
    const ajustar = () => setPos((p) => limitar(p));
    window.addEventListener("resize", ajustar);
    return () => window.removeEventListener("resize", ajustar);
  }, [limitar]);

  const iniciarArrastre = (e: React.PointerEvent) => {
    arrastre.current = { x: e.clientX, y: e.clientY, right: pos.right, bottom: pos.bottom, movido: false };
    (e.currentTarget as HTMLElement).setPointerCapture(e.pointerId);
  };
  const moverArrastre = (e: React.PointerEvent) => {
    const a = arrastre.current;
    if (!a) return;
    const dx = e.clientX - a.x;
    const dy = e.clientY - a.y;
    if (!a.movido && Math.hypot(dx, dy) < 6) return;
    a.movido = true;
    setPos(limitar({ right: a.right - dx, bottom: a.bottom - dy }));
  };
  const terminarArrastre = () => {
    const a = arrastre.current;
    arrastre.current = null;
    if (a?.movido) localStorage.setItem(LS_POS, JSON.stringify(pos));
    return a?.movido ?? false;
  };

  // Al cambiar de usuario se reinicia el cursor de eventos.
  useEffect(() => {
    ultimo.current = null;
    setLista([]);
  }, [session?.user?.id]);

  const procesar = useCallback(
    (nuevos: Evento[]) => {
      for (const e of nuevos) {
        // El tablero de pedidos ya tiene su propia alarma repetida para pedidos nuevos.
        const tableroActivo = /^\/(staff|admin|oficina)\/pedidos/.test(pathRef.current ?? "");
        if (!(e.tipo === "pedido_nuevo" && tableroActivo)) {
          sonido.reproducir(SONIDO_POR_TIPO[e.tipo] ?? "info");
        }
        // Abajo y breve: arriba taparía los botones de cada pantalla (Salir, Volver, etc.).
        toast(e.titulo, { description: e.cuerpo ?? undefined, duration: 5000, position: "bottom-center" });
      }
      if (nuevos.length > 0 && "vibrate" in navigator) navigator.vibrate([200, 100, 200]);
    },
    // sonido.reproducir es estable (useCallback).
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [sonido.reproducir],
  );

  useLiveSync(
    async () => {
      const q = ultimo.current !== null ? `?since=${ultimo.current}` : "";
      const res = await fetchWithAuth<RespuestaEventos>(`/eventos${q}`, session?.token ?? "");
      if (res.inicial) {
        setLista(res.data);
        ultimo.current = res.ultimo_id;
        return;
      }
      ultimo.current = res.ultimo_id;
      if (res.data.length === 0) return;
      setLista((prev) => [...prev, ...res.data].slice(-30));
      procesar(res.data);
    },
    { enabled: !!session?.user, intervalMs: 5000 },
  );

  const sinLeer = lista.filter((e) => e.id > leido).length;

  // Contador en el título de la pestaña.
  useEffect(() => {
    document.title = document.title.replace(/^\(\d+\)\s/, "");
    // Solo el personal tiene campana para limpiar el contador.
    if (esPersonal && sinLeer > 0) document.title = `(${sinLeer}) ${document.title || TITULO_BASE}`;
  }, [sinLeer, pathname, esPersonal]);

  const marcarLeidos = () => {
    const max = lista.reduce((m, e) => Math.max(m, e.id), leido);
    setLeido(max);
    localStorage.setItem(LS_LEIDO, String(max));
  };

  if (!esPersonal) return null;
  const acoplada = pos.right <= 4;
  const mostrarAvisoSonido = !sonido.desbloqueado && RUTAS_OPERATIVAS.test(pathname ?? "");

  return (
    <div
      className="fixed z-[60] flex items-center gap-2 print:hidden"
      style={{ right: pos.right, bottom: pos.bottom }}
    >
      {mostrarAvisoSonido && (
        <button
          type="button"
          onClick={sonido.activar}
          className="min-h-11 rounded-full bg-[#D96725] px-4 text-xs font-black uppercase tracking-widest text-[#0D0D0D]"
        >
          Activar sonido
        </button>
      )}
      <div className="relative">
        <button
          type="button"
          aria-label="Notificaciones"
          onPointerDown={iniciarArrastre}
          onPointerMove={moverArrastre}
          onPointerUp={() => {
            if (terminarArrastre()) return;
            setAbierta((a) => !a);
            if (!abierta) marcarLeidos();
          }}
          onKeyDown={(e) => {
            if (e.key === "Enter" || e.key === " ") {
              e.preventDefault();
              setAbierta((a) => !a);
              if (!abierta) marcarLeidos();
            }
          }}
          style={{ touchAction: "none" }}
          title="Arrastra para mover"
          className={`relative flex h-11 cursor-grab items-center justify-center border border-[#732817] bg-[#0D0D0D]/90 text-[#F2C777] shadow-lg ${
            acoplada ? "w-[22px] rounded-l-full rounded-r-none border-r-0" : "w-11 rounded-full"
          }`}
        >
          <span className={`material-symbols-outlined ${acoplada ? "!text-[18px] -ml-0.5" : ""}`}>{sonido.silenciado ? "notifications_off" : "notifications"}</span>
          {!sonido.desbloqueado && !mostrarAvisoSonido && sinLeer === 0 && (
            <span className="absolute left-0.5 top-0.5 h-2 w-2 rounded-full bg-[#D96725]" title="Toca la pantalla para activar el sonido" />
          )}
          {sinLeer > 0 && (
            <span className={`absolute -top-1 min-w-5 rounded-full bg-[#D96725] px-1 text-center text-[11px] font-black text-[#0D0D0D] ${acoplada ? "-left-3" : "-right-1"}`}>
              {sinLeer > 9 ? "9+" : sinLeer}
            </span>
          )}
        </button>
        {abierta && (
          <div
            className={`absolute right-0 w-80 max-w-[90vw] rounded-xl border border-[#732817] bg-[#0D0D0D] p-3 shadow-xl ${
              pos.bottom < window.innerHeight / 2 ? "bottom-full mb-2" : "top-full mt-2"
            }`}
          >
            <div className="mb-2 flex items-center justify-between gap-2">
              <span className="text-xs font-black uppercase tracking-widest text-[#F2C894]">Avisos</span>
              <label className="flex items-center gap-1 text-xs text-[#F2C894]">
                <input type="checkbox" checked={sonido.silenciado} onChange={(e) => sonido.setSilenciado(e.target.checked)} />
                Silenciar
              </label>
            </div>
            <input
              type="range"
              min={0.2}
              max={1}
              step={0.1}
              value={sonido.volumen}
              onChange={(e) => sonido.setVolumen(Number(e.target.value))}
              aria-label="Volumen"
              className="mb-2 w-full"
            />
            {push.permission !== "denied" && (
              <button
                type="button"
                onClick={() => (push.subscribed ? push.unsubscribe() : push.subscribe())}
                className="mb-2 min-h-10 w-full rounded-lg border border-[#732817] px-3 text-xs font-bold uppercase tracking-widest text-[#F2C894]"
              >
                {push.subscribed ? "Avisos del teléfono: activados" : "Activar avisos del teléfono"}
              </button>
            )}
            <ul className="max-h-72 space-y-2 overflow-y-auto">
              {lista.length === 0 && <li className="text-sm text-[#F2C894]/70">Sin avisos recientes.</li>}
              {[...lista].reverse().map((e) => {
                const destino = urlParaRol(e.url, role);
                return (
                  <li key={e.id}>
                    <button
                      type="button"
                      disabled={!destino}
                      onClick={() => {
                        setAbierta(false);
                        if (destino) router.push(destino);
                      }}
                      className="w-full rounded-lg border border-[#732817]/60 p-2 text-left"
                    >
                      <p className="text-sm font-bold text-[#F2C777]">{e.titulo}</p>
                      {e.cuerpo && <p className="text-xs text-[#F2C894]">{e.cuerpo}</p>}
                    </button>
                  </li>
                );
              })}
            </ul>
          </div>
        )}
      </div>
    </div>
  );
}
