"use client";

import React, { useCallback, useEffect, useRef, useState } from "react";
import Link from "next/link";
import { fetchWithAuth } from "@/lib/api";
import { useAuth } from "@/lib/auth-provider";
import { CANAL_LABELS } from "@/lib/canales";
import { formatMxn, METODO_LABELS, puedeCobrar } from "@/lib/cobro";
import { CobroBadge } from "@/components/cobro/CobroBadge";

interface PedidoFila {
  id: number;
  folio: string;
  estado: string;
  estado_label?: string;
  estado_pago?: string;
  canal_origen?: string;
  cliente_nombre?: string;
  mesa?: { id: number; nombre: string } | null;
  total: number;
  saldo?: number;
  cobrado_at?: string | null;
}

interface Alerta {
  tipo: string;
  titulo: string;
  detalle: string;
  pedido_id: number | null;
}

interface Resumen {
  ventas_cobradas: number;
  pedidos_cobrados: number;
  ticket_promedio: number;
  por_canal: { canal: string; pedidos: number; ventas: number }[];
  por_metodo: { metodo: string; pagos: number; ventas: number }[];
  top_productos: { nombre: string; cantidad: number; ventas: number }[];
}

const ACTIVOS = ["pendiente", "confirmado", "en_preparacion", "listo", "en_camino"];

const CANAL_COLOR: Record<string, string> = {
  mesa: "border-[#F2C777] text-[#F2C777]",
  mostrador: "border-[#F2C894] text-[#F2C894]",
  llamada: "border-[#D96725] text-[#D96725]",
  whatsapp: "border-[#F2C777] text-[#F2C777]",
  foodbooking: "border-[#D96725] text-[#D96725]",
  web: "border-[#F2C894] text-[#F2C894]",
};

const ESTADO_TEXTO: Record<string, string> = {
  pendiente: "Nuevo",
  confirmado: "Confirmado",
  en_preparacion: "En preparación",
  listo: "Listo",
  en_camino: "En camino",
  entregado: "Entregado",
};

const BOTON_GRANDE =
  "flex min-h-24 flex-1 flex-col items-center justify-center gap-1 rounded-2xl px-4 py-3 text-center text-xl font-black uppercase tracking-wide";
const BOTON_FILA =
  "flex min-h-12 min-w-28 items-center justify-center rounded-xl px-5 text-sm font-black uppercase tracking-widest";

function CanalChip({ canal }: { canal?: string }) {
  const c = canal ?? "web";
  return (
    <span className={`inline-block rounded-md border px-2 py-0.5 text-xs font-black uppercase tracking-wider ${CANAL_COLOR[c] ?? CANAL_COLOR.web}`}>
      {CANAL_LABELS[c] ?? c}
    </span>
  );
}

export function OficinaHome() {
  const { session, logout } = useAuth();
  const token = session?.token ?? "";
  const nombre = session?.user?.name?.split(" ")[0] ?? "";
  const mostrarCobro = puedeCobrar(session?.user?.role);

  const [pedidos, setPedidos] = useState<PedidoFila[]>([]);
  const [cobroActivo, setCobroActivo] = useState(false);
  const [alertas, setAlertas] = useState<Alerta[]>([]);
  const [resumen, setResumen] = useState<Resumen | null>(null);
  const [cargando, setCargando] = useState(true);
  const [error, setError] = useState(false);
  const sync = useRef({ version: "", fullAt: 0 });

  const cargar = useCallback(async () => {
    if (!token) return;
    try {
      // Si nada cambió, el servidor responde sin consultar los pedidos (se pide completa cada minuto).
      const usarVersion = Date.now() - sync.current.fullAt < 60_000;
      const query = usarVersion ? `&version=${encodeURIComponent(sync.current.version)}` : "";
      const [lista, al, res] = await Promise.all([
        fetchWithAuth<{ unchanged?: boolean; version?: string; data?: PedidoFila[]; cobro_oficina?: boolean }>(
          `/staff/pedidos?bucket=todos&per_page=100${query}`,
          token,
        ),
        fetchWithAuth<{ data: Alerta[] }>("/oficina/alertas", token),
        fetchWithAuth<Resumen>("/oficina/resumen", token),
      ]);
      if (!lista.unchanged) {
        sync.current = { version: lista.version ?? "", fullAt: Date.now() };
        setPedidos(Array.isArray(lista.data) ? lista.data : []);
        setCobroActivo(!!lista.cobro_oficina);
      }
      setAlertas(al.data ?? []);
      setResumen(res);
      setError(false);
    } catch {
      setError(true);
    } finally {
      setCargando(false);
    }
  }, [token]);

  useEffect(() => {
    cargar();
    const id = setInterval(() => document.visibilityState === "visible" && cargar(), 5000);
    return () => clearInterval(id);
  }, [cargar]);

  const porCobrar = cobroActivo ? pedidos.filter((p) => p.estado !== "cancelado" && !p.cobrado_at && p.estado_pago !== "pagado") : [];
  const activos = pedidos.filter((p) => ACTIVOS.includes(p.estado));

  const accion = (p: PedidoFila) => {
    const cobrar = cobroActivo && mostrarCobro && p.estado !== "cancelado" && !p.cobrado_at && p.estado_pago !== "pagado";
    return (
      <Link
        href={`/oficina/cobro/${p.id}`}
        className={`${BOTON_FILA} ${cobrar ? "bg-[#F2C777] text-[#0D0D0D]" : "border-2 border-[#732817] text-[#F2C894]"}`}
      >
        {cobrar ? "Cobrar" : "Ver"}
      </Link>
    );
  };

  const fila = (p: PedidoFila) => (
    <li key={p.id} className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[#732817] bg-[#0D0D0D] p-4">
      <div className="min-w-0 space-y-1">
        <div className="flex flex-wrap items-center gap-2">
          <CanalChip canal={p.canal_origen} />
          <span className="text-xs font-bold uppercase tracking-wider text-[#F2C894]">{ESTADO_TEXTO[p.estado] ?? p.estado_label ?? p.estado}</span>
        </div>
        <p className="truncate text-lg font-bold text-[#F2C777]">
          #{p.folio} · {p.mesa?.nombre ?? p.cliente_nombre ?? "Cliente"}
        </p>
        <p className="text-sm text-[#F2C894]">
          Total {formatMxn(p.total)}
          {cobroActivo && !p.cobrado_at && p.estado_pago !== "pagado" && <> · Falta cobrar {formatMxn(p.saldo ?? p.total)}</>}
        </p>
        {cobroActivo && <CobroBadge cobradoAt={p.cobrado_at} estadoPago={p.estado_pago} />}
      </div>
      {accion(p)}
    </li>
  );

  return (
    <main className="min-h-screen bg-[#0D0D0D] px-4 py-6 text-[#F2C894] lg:px-10">
      <div className="mx-auto max-w-5xl space-y-8">
        <header className="flex flex-wrap items-center justify-between gap-3">
          <h1 className="font-epilogue text-3xl font-black uppercase tracking-tighter text-[#F2C777]">
            Hola{nombre ? `, ${nombre}` : ""}
          </h1>
          <div className="flex gap-2">
            <Link href="/oficina/facturas" className="flex min-h-11 items-center rounded-lg border border-[#732817] px-4 text-sm font-bold uppercase tracking-widest text-[#F2C894]">
              Facturas
            </Link>
            <button
              type="button"
              onClick={logout}
              className="min-h-11 rounded-lg border border-[#732817] px-4 text-sm font-bold uppercase tracking-widest text-[#D96725]"
            >
              Cerrar sesión
            </button>
          </div>
        </header>

        <nav aria-label="Acciones principales" className="flex flex-col gap-4 sm:flex-row">
          <Link href="/oficina/capturar" className={`${BOTON_GRANDE} bg-[#F2C777] text-[#0D0D0D]`}>
            Nuevo pedido
            <span className="text-xs font-bold normal-case tracking-normal">Anotar un pedido</span>
          </Link>
          {mostrarCobro && (
            <a href="#por-cobrar" className={`${BOTON_GRANDE} bg-[#D96725] text-[#0D0D0D]`}>
              Cobrar
              <span className="text-xs font-bold normal-case tracking-normal">
                {cobroActivo ? `${porCobrar.length} por cobrar` : "Cobro desactivado"}
              </span>
            </a>
          )}
          <Link href="/oficina/pedidos" className={`${BOTON_GRANDE} border-2 border-[#F2C777] text-[#F2C777]`}>
            Pedidos activos
            <span className="text-xs font-bold normal-case tracking-normal">{activos.length} en curso</span>
          </Link>
        </nav>

        {error && (
          <p role="alert" className="rounded-xl border border-[#D96725] bg-[#732817]/40 p-3 font-bold text-[#F2C777]">
            No hay conexión con el servidor. Se intentará de nuevo solo.
          </p>
        )}

        <section aria-labelledby="alertas-titulo" className="space-y-3">
          <h2 id="alertas-titulo" className="text-lg font-black uppercase tracking-widest text-[#F2C777]">
            Alertas de hoy
          </h2>
          {!cargando && alertas.length === 0 && (
            <p className="rounded-xl border border-[#732817] p-4">Todo en orden. No hay alertas.</p>
          )}
          <ul className="space-y-2">
            {alertas.map((a, i) => {
              const contenido = (
                <>
                  <span className="mr-2 rounded bg-[#D96725] px-2 py-0.5 text-xs font-black uppercase text-[#0D0D0D]">Atención</span>
                  <span className="font-bold text-[#F2C777]">{a.titulo}</span>
                  <span className="block text-sm text-[#F2C894]">{a.detalle}</span>
                </>
              );
              const caja = "block min-h-11 rounded-xl border-2 border-[#D96725] bg-[#732817]/30 p-3";
              return (
                <li key={`${a.tipo}-${a.pedido_id ?? i}`}>
                  {a.pedido_id ? (
                    <Link href={`/oficina/cobro/${a.pedido_id}`} className={caja}>
                      {contenido}
                    </Link>
                  ) : (
                    <Link href="/oficina/pedidos" className={caja}>
                      {contenido}
                    </Link>
                  )}
                </li>
              );
            })}
          </ul>
        </section>

        {mostrarCobro && cobroActivo && (
          <section id="por-cobrar" aria-labelledby="cobrar-titulo" className="space-y-3 scroll-mt-4">
            <h2 id="cobrar-titulo" className="text-lg font-black uppercase tracking-widest text-[#F2C777]">
              Por cobrar ({porCobrar.length})
            </h2>
            {porCobrar.length === 0 && <p className="rounded-xl border border-[#732817] p-4">No hay pedidos pendientes de cobro.</p>}
            <ul className="space-y-2">{porCobrar.map(fila)}</ul>
          </section>
        )}

        <section aria-labelledby="activos-titulo" className="space-y-3">
          <h2 id="activos-titulo" className="text-lg font-black uppercase tracking-widest text-[#F2C777]">
            Pedidos activos ({activos.length})
          </h2>
          {!cargando && activos.length === 0 && <p className="rounded-xl border border-[#732817] p-4">No hay pedidos en curso.</p>}
          <ul className="space-y-2">{activos.map(fila)}</ul>
        </section>

        <section aria-labelledby="resumen-titulo" className="space-y-3 pb-10">
          <h2 id="resumen-titulo" className="text-lg font-black uppercase tracking-widest text-[#F2C777]">
            Resumen de hoy <span className="text-sm font-bold normal-case tracking-normal text-[#F2C894]">(solo para ver)</span>
          </h2>
          {resumen && (
            <>
              <dl className="grid gap-3 sm:grid-cols-3">
                <div className="rounded-xl border border-[#732817] p-4">
                  <dt className="text-sm font-bold">Vendido y cobrado</dt>
                  <dd className="text-2xl font-black text-[#F2C777]">{formatMxn(resumen.ventas_cobradas)}</dd>
                </div>
                <div className="rounded-xl border border-[#732817] p-4">
                  <dt className="text-sm font-bold">Pedidos cobrados</dt>
                  <dd className="text-2xl font-black text-[#F2C777]">{resumen.pedidos_cobrados}</dd>
                </div>
                <div className="rounded-xl border border-[#732817] p-4">
                  <dt className="text-sm font-bold">Promedio por pedido</dt>
                  <dd className="text-2xl font-black text-[#F2C777]">{formatMxn(resumen.ticket_promedio)}</dd>
                </div>
              </dl>
              <div className="grid gap-3 md:grid-cols-3">
                <div className="rounded-xl border border-[#732817] p-4">
                  <h3 className="mb-2 font-black text-[#F2C777]">Por canal</h3>
                  {resumen.por_canal.length === 0 && <p className="text-sm">Sin datos todavía.</p>}
                  <ul className="space-y-1 text-sm">
                    {resumen.por_canal.map((c) => (
                      <li key={c.canal} className="flex justify-between gap-2">
                        <span>{CANAL_LABELS[c.canal] ?? c.canal} ({c.pedidos})</span>
                        <span className="font-mono">{formatMxn(c.ventas)}</span>
                      </li>
                    ))}
                  </ul>
                </div>
                <div className="rounded-xl border border-[#732817] p-4">
                  <h3 className="mb-2 font-black text-[#F2C777]">Por forma de pago</h3>
                  {resumen.por_metodo.length === 0 && <p className="text-sm">Sin cobros todavía.</p>}
                  <ul className="space-y-1 text-sm">
                    {resumen.por_metodo.map((m) => (
                      <li key={m.metodo} className="flex justify-between gap-2">
                        <span>{METODO_LABELS[m.metodo as keyof typeof METODO_LABELS] ?? m.metodo}</span>
                        <span className="font-mono">{formatMxn(m.ventas)}</span>
                      </li>
                    ))}
                  </ul>
                </div>
                <div className="rounded-xl border border-[#732817] p-4">
                  <h3 className="mb-2 font-black text-[#F2C777]">Lo más pedido</h3>
                  {resumen.top_productos.length === 0 && <p className="text-sm">Sin pedidos todavía.</p>}
                  <ol className="space-y-1 text-sm">
                    {resumen.top_productos.map((t) => (
                      <li key={t.nombre} className="flex justify-between gap-2">
                        <span className="truncate">{t.nombre}</span>
                        <span className="font-mono">×{t.cantidad}</span>
                      </li>
                    ))}
                  </ol>
                </div>
              </div>
            </>
          )}
        </section>
      </div>
    </main>
  );
}
