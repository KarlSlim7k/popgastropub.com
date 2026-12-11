"use client";

import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from "react";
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
// Respaldo flotante, acoplado al borde derecho: una pestaña estrecha que no tapa los botones del contenido.
const POS_INICIAL = { right: 0, bottom: 112 };
// Pantallas operativas donde el aviso de "Activar sonido" debe verse bien.
// La pestaña flotante solo existe en pantallas operativas sin encabezado propio. Los portales
// staff/admin llevan la campana en su encabezado/menú y el sitio público no muestra ninguna.
const RUTAS_FLOTANTE = /^\/(cocina|barra|barra2|oficina)/;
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

interface Contexto {
  esPersonal: boolean;
  role: string;
  lista: Evento[];
  sinLeer: number;
  sonido: ReturnType<typeof useSoundAlert>;
  push: ReturnType<typeof usePushNotifications>;
  abierta: boolean;
  setAbierta: (v: boolean) => void;
  marcarLeidos: () => void;
  abrirEvento: (e: Evento) => void;
  /** Una campana en un encabezado avisa al proveedor para ocultar la flotante. */
  registrarEnLinea: (soloMovil: boolean) => () => void;
}

const EventosContext = createContext<Contexto | null>(null);

function useEventos(): Contexto | null {
  return useContext(EventosContext);
}

/**
 * Avisos en vivo para todos los roles: sonido por tipo de evento, aviso en pantalla,
 * vibración, contador en el título de la pestaña y una campana con el historial reciente.
 * Envuelve la app en el layout raíz; la campana se coloca con <CampanaEventos /> en un
 * encabezado, y donde no hay encabezado aparece una pestaña flotante arrastrable.
 */
export function EventosProvider({ children }: { children: React.ReactNode }) {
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
  const [enLinea, setEnLinea] = useState({ fijas: 0, soloMovil: 0 });
  const ultimo = useRef<number | null>(null);
  const pathRef = useRef(pathname);
  useEffect(() => {
    pathRef.current = pathname;
  }, [pathname]);

  useEffect(() => {
    setLeido(Number(localStorage.getItem(LS_LEIDO)) || 0);
  }, []);

  // Al cambiar de usuario se reinicia el cursor de eventos.
  useEffect(() => {
    ultimo.current = null;
    setLista([]);
  }, [session?.user?.id]);

  // Cerrar el panel al navegar.
  useEffect(() => {
    setAbierta(false);
  }, [pathname]);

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

  const marcarLeidos = useCallback(() => {
    const max = lista.reduce((m, e) => Math.max(m, e.id), leido);
    setLeido(max);
    localStorage.setItem(LS_LEIDO, String(max));
  }, [lista, leido]);

  const abrirEvento = useCallback(
    (e: Evento) => {
      setAbierta(false);
      const destino = urlParaRol(e.url, role);
      if (destino) router.push(destino);
    },
    [role, router],
  );

  const registrarEnLinea = useCallback((soloMovil: boolean) => {
    const campo = soloMovil ? "soloMovil" : "fijas";
    setEnLinea((c) => ({ ...c, [campo]: c[campo] + 1 }));
    return () => setEnLinea((c) => ({ ...c, [campo]: Math.max(0, c[campo] - 1) }));
  }, []);

  const valor = useMemo<Contexto>(
    () => ({ esPersonal, role, lista, sinLeer, sonido, push, abierta, setAbierta, marcarLeidos, abrirEvento, registrarEnLinea }),
    [esPersonal, role, lista, sinLeer, sonido, push, abierta, marcarLeidos, abrirEvento, registrarEnLinea],
  );

  return (
    <EventosContext.Provider value={valor}>
      {children}
      <CampanaFlotante hayFija={enLinea.fijas > 0} haySoloMovil={enLinea.soloMovil > 0} />
    </EventosContext.Provider>
  );
}

/** Panel con el historial, volumen, silencio y avisos del teléfono. */
function PanelAvisos({ className }: { className: string }) {
  const ctx = useEventos();
  if (!ctx) return null;
  const { lista, sonido, push, abrirEvento } = ctx;
  return (
    <div className={`rounded-xl border border-[#732817] bg-[#0D0D0D] p-3 shadow-xl ${className}`}>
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
      {!sonido.desbloqueado && (
        <button
          type="button"
          onClick={sonido.activar}
          className="mb-2 min-h-10 w-full rounded-lg bg-[#D96725] px-3 text-xs font-black uppercase tracking-widest text-[#0D0D0D]"
        >
          Activar sonido
        </button>
      )}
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
        {[...lista].reverse().map((e) => (
          <li key={e.id}>
            <button
              type="button"
              disabled={!e.url}
              onClick={() => abrirEvento(e)}
              className="w-full rounded-lg border border-[#732817]/60 p-2 text-left"
            >
              <p className="text-sm font-bold text-[#F2C777]">{e.titulo}</p>
              {e.cuerpo && <p className="text-xs text-[#F2C894]">{e.cuerpo}</p>}
            </button>
          </li>
        ))}
      </ul>
    </div>
  );
}

/**
 * Campana para colocar dentro de un encabezado (p. ej. a la izquierda del avatar).
 * `soloMovil`: el encabezado solo existe en pantallas chicas; en pantallas grandes
 * se sigue mostrando la pestaña flotante.
 */
export function CampanaEventos({ soloMovil = false, escritorio = false }: { soloMovil?: boolean; escritorio?: boolean }) {
  const ctx = useEventos();
  const registrar = ctx?.registrarEnLinea;
  const visible = !!ctx?.esPersonal;

  useEffect(() => {
    if (!registrar || !visible) return;
    return registrar(soloMovil);
  }, [registrar, visible, soloMovil]);

  if (!ctx || !ctx.esPersonal) return null;
  const { sinLeer, abierta, setAbierta, marcarLeidos, sonido } = ctx;

  return (
    <div className={`relative ${soloMovil ? "lg:hidden" : ""} ${escritorio ? "hidden lg:block" : ""}`}>
      <button
        type="button"
        aria-label="Notificaciones"
        aria-expanded={abierta}
        onClick={() => {
          setAbierta(!abierta);
          if (!abierta) marcarLeidos();
        }}
        className="relative flex h-9 w-9 items-center justify-center rounded-full text-[#F2C777] transition-colors hover:bg-white/5"
      >
        <span className="material-symbols-outlined text-2xl">{sonido.silenciado ? "notifications_off" : "notifications"}</span>
        {sinLeer > 0 && (
          <span className="absolute -right-0.5 -top-0.5 min-w-4 rounded-full bg-[#D96725] px-1 text-center text-[10px] font-black leading-4 text-[#0D0D0D]">
            {sinLeer > 9 ? "9+" : sinLeer}
          </span>
        )}
        {!sonido.desbloqueado && sinLeer === 0 && (
          <span className="absolute right-1 top-1 h-2 w-2 rounded-full bg-[#D96725]" title="Toca la pantalla para activar el sonido" />
        )}
      </button>
      {abierta && (
        <>
          <div className="fixed inset-0 z-[65]" onClick={() => setAbierta(false)} aria-hidden />
          <PanelAvisos className={`fixed z-[70] w-[min(20rem,calc(100vw-1.5rem))] ${escritorio ? "left-4 top-20" : "right-3 top-16"}`} />
        </>
      )}
    </div>
  );
}

/** Respaldo para pantallas sin encabezado (cocina, barra, oficina, sitio público, escritorio). */
function CampanaFlotante({ hayFija, haySoloMovil }: { hayFija: boolean; haySoloMovil: boolean }) {
  const ctx = useEventos();
  const pathname = usePathname();
  // Posición arrastrable (distancia a la esquina inferior derecha) para no tapar botones de cada pantalla.
  const [pos, setPos] = useState(POS_INICIAL);
  const arrastre = useRef<{ x: number; y: number; right: number; bottom: number; movido: boolean } | null>(null);

  const limitar = useCallback(
    (p: { right: number; bottom: number }) => ({
      right: Math.min(Math.max(0, p.right), Math.max(4, window.innerWidth - TAM - 4)),
      bottom: Math.min(Math.max(4, p.bottom), Math.max(4, window.innerHeight - TAM - 4)),
    }),
    [],
  );

  useEffect(() => {
    try {
      const guardada = JSON.parse(localStorage.getItem(LS_POS) ?? "null");
      if (guardada && typeof guardada.right === "number") setPos(limitar(guardada));
    } catch {}
    const ajustar = () => setPos((p) => limitar(p));
    window.addEventListener("resize", ajustar);
    return () => window.removeEventListener("resize", ajustar);
  }, [limitar]);

  if (!ctx || !ctx.esPersonal || hayFija || !RUTAS_FLOTANTE.test(pathname ?? "")) return null;
  const { sinLeer, abierta, setAbierta, marcarLeidos, sonido } = ctx;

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
  const alternar = () => {
    setAbierta(!abierta);
    if (!abierta) marcarLeidos();
  };

  const acoplada = pos.right <= 4;
  const mostrarAvisoSonido = !sonido.desbloqueado && RUTAS_OPERATIVAS.test(pathname ?? "");

  return (
    <div
      // Si hay una campana en el encabezado solo en móvil, esta se muestra únicamente en pantallas grandes.
      className={`fixed z-[60] items-center gap-2 print:hidden ${haySoloMovil ? "hidden lg:flex" : "flex"}`}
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
            alternar();
          }}
          onKeyDown={(e) => {
            if (e.key === "Enter" || e.key === " ") {
              e.preventDefault();
              alternar();
            }
          }}
          style={{ touchAction: "none" }}
          title="Arrastra para mover"
          className={`relative flex h-11 cursor-grab items-center justify-center border border-[#732817] bg-[#0D0D0D]/90 text-[#F2C777] shadow-lg ${
            acoplada ? "w-[22px] rounded-l-full rounded-r-none border-r-0" : "w-11 rounded-full"
          }`}
        >
          <span className={`material-symbols-outlined ${acoplada ? "!text-[18px] -ml-0.5" : ""}`}>
            {sonido.silenciado ? "notifications_off" : "notifications"}
          </span>
          {!sonido.desbloqueado && !mostrarAvisoSonido && sinLeer === 0 && (
            <span className="absolute left-0.5 top-0.5 h-2 w-2 rounded-full bg-[#D96725]" title="Toca la pantalla para activar el sonido" />
          )}
          {sinLeer > 0 && (
            <span
              className={`absolute -top-1 min-w-5 rounded-full bg-[#D96725] px-1 text-center text-[11px] font-black text-[#0D0D0D] ${
                acoplada ? "-left-3" : "-right-1"
              }`}
            >
              {sinLeer > 9 ? "9+" : sinLeer}
            </span>
          )}
        </button>
        {abierta && (
          <>
            <div className="fixed inset-0 -z-10" onClick={() => setAbierta(false)} aria-hidden />
            <PanelAvisos
              className={`absolute right-0 w-80 max-w-[90vw] ${
                pos.bottom < window.innerHeight / 2 ? "bottom-full mb-2" : "top-full mt-2"
              }`}
            />
          </>
        )}
      </div>
    </div>
  );
}

export default EventosProvider;
