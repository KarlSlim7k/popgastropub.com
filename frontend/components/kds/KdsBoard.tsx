"use client";

import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { useRouter } from "next/navigation";
import { APIError, fetchAPI } from "@/lib/api";
import { useAuth } from "@/lib/auth-provider";
import { ESTACION_LABEL, ESTADOS, ESTADO_LABEL, urgencia, type Estacion, type EstadoItem, type KdsItem, type KdsPedido } from "@/lib/kds";
import { ThermalTicket, type ThermalOrder } from "@/components/pedidos/ThermalTicket";

interface Producto {
  id: number;
  nombre: string;
  categoria: string | null;
  agotado: boolean;
}

const LS_IMPRESOS = "pop-kds-barra-impresos";

function leerImpresos(): number[] | null {
  try {
    const raw = localStorage.getItem(LS_IMPRESOS);
    return raw ? (JSON.parse(raw) as number[]) : null;
  } catch {
    return null;
  }
}

function aOrdenTermica(p: KdsPedido): ThermalOrder {
  return {
    id: p.id,
    folio: p.etiqueta,
    created_at: p.confirmado_at,
    tipo_entrega: p.tipo_entrega as ThermalOrder["tipo_entrega"],
    mesa: p.tipo_entrega === "mesa" ? { id: p.id, nombre: p.etiqueta } : null,
    notas: p.notas,
    items: p.items.map((i) => ({
      id: i.id,
      nombre: i.nombre,
      cantidad: i.cantidad,
      options: i.opciones.map((o) => ({ name: o })),
      notas: i.notas,
    })),
  };
}

export function KdsBoard({ estacion }: { estacion: Estacion }) {
  const router = useRouter();
  const { logout } = useAuth();
  const [pedidos, setPedidos] = useState<KdsPedido[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [cargando, setCargando] = useState(true);
  const [vista, setVista] = useState<"tablero" | "86">("tablero");
  const [productos, setProductos] = useState<Producto[]>([]);
  const [ultimo, setUltimo] = useState<{ id: number; anterior: EstadoItem } | null>(null);
  const [, setTick] = useState(0);
  const [impresion, setImpresion] = useState<KdsPedido | null>(null);
  const version = useRef({ v: "", at: 0 });
  const cola = useRef<KdsPedido[]>([]);
  const imprimiendo = useRef(false);
  const comandasOficina = useRef(false);

  useEffect(() => {
    if (estacion !== "barra") return;
    fetchAPI<{ impresion?: { comandas_auto?: boolean } }>("/pedidos/config")
      .then((c) => {
        comandasOficina.current = !!c.impresion?.comandas_auto;
      })
      .catch(() => {});
  }, [estacion]);

  const manejarError = useCallback(
    (e: unknown) => {
      if (e instanceof APIError && e.status === 401) {
        router.replace("/login");
        return;
      }
      setError(e instanceof Error ? e.message : "Sin conexión");
    },
    [router],
  );

  const vaciarCola = useCallback(async () => {
    if (imprimiendo.current) return;
    imprimiendo.current = true;
    let siguiente = cola.current.shift();
    while (siguiente) {
      setImpresion(siguiente);
      await new Promise((r) => setTimeout(r, 400));
      window.print();
      siguiente = cola.current.shift();
    }
    imprimiendo.current = false;
  }, []);

  const imprimirNuevos = useCallback(
    (lista: KdsPedido[]) => {
      if (estacion !== "barra" || comandasOficina.current) return;
      const previos = leerImpresos();
      const ids = lista.map((p) => p.id);
      if (previos === null) {
        // Primera vez en este navegador: lo existente no se imprime de golpe.
        localStorage.setItem(LS_IMPRESOS, JSON.stringify(ids));
        return;
      }
      const nuevos = lista.filter((p) => !previos.includes(p.id));
      if (nuevos.length === 0) return;
      localStorage.setItem(LS_IMPRESOS, JSON.stringify([...previos, ...nuevos.map((p) => p.id)].slice(-300)));
      cola.current.push(...nuevos);
      vaciarCola();
    },
    [estacion, vaciarCola],
  );

  const cargar = useCallback(
    async (forzar = false) => {
      try {
        const usar = !forzar && version.current.v && Date.now() - version.current.at < 60_000;
        const q = usar ? `?version=${encodeURIComponent(version.current.v)}` : "";
        const res = await fetchAPI<{ unchanged?: boolean; version: string; data?: KdsPedido[] }>(`/kds/${estacion}${q}`);
        setError(null);
        if (res.unchanged) return;
        version.current = { v: res.version, at: Date.now() };
        const lista = res.data ?? [];
        setPedidos(lista);
        imprimirNuevos(lista);
      } catch (e) {
        manejarError(e);
      } finally {
        setCargando(false);
      }
    },
    [estacion, imprimirNuevos, manejarError],
  );

  useEffect(() => {
    cargar(true);
    const t = setInterval(() => {
      if (document.visibilityState === "visible") cargar();
    }, 5000);
    const reloj = setInterval(() => setTick((n) => n + 1), 30_000);
    return () => {
      clearInterval(t);
      clearInterval(reloj);
    };
  }, [cargar]);

  // Wake Lock: la pantalla no se apaga.
  useEffect(() => {
    let lock: { release: () => Promise<void> } | null = null;
    const pedir = async () => {
      try {
        const nav = navigator as Navigator & { wakeLock?: { request: (t: "screen") => Promise<{ release: () => Promise<void> }> } };
        if (nav.wakeLock && document.visibilityState === "visible") lock = await nav.wakeLock.request("screen");
      } catch {}
    };
    pedir();
    document.addEventListener("visibilitychange", pedir);
    return () => {
      document.removeEventListener("visibilitychange", pedir);
      lock?.release().catch(() => {});
    };
  }, []);

  const mover = async (item: KdsItem, estado: EstadoItem, esDeshacer = false) => {
    try {
      await fetchAPI(`/kds/items/${item.id}`, { method: "PATCH", body: JSON.stringify({ estado }) });
      setUltimo(esDeshacer ? null : { id: item.id, anterior: item.estado });
      await cargar(true);
    } catch (e) {
      manejarError(e);
    }
  };

  const avanzar = (item: KdsItem) => {
    const i = ESTADOS.indexOf(item.estado);
    if (i < ESTADOS.length - 1) mover(item, ESTADOS[i + 1]);
  };

  const cargarProductos = useCallback(async () => {
    try {
      const res = await fetchAPI<{ data: Producto[] }>(`/kds/${estacion}/productos`);
      setProductos(res.data);
    } catch (e) {
      manejarError(e);
    }
  }, [estacion, manejarError]);

  useEffect(() => {
    if (vista === "86") cargarProductos();
  }, [vista, cargarProductos]);

  const toggle86 = async (p: Producto) => {
    try {
      await fetchAPI(`/kds/productos/${p.id}/agotado`, {
        method: "PATCH",
        body: JSON.stringify({ agotado: !p.agotado, estacion }),
      });
      await cargarProductos();
    } catch (e) {
      manejarError(e);
    }
  };

  const columnas = useMemo(
    () =>
      ESTADOS.map((estado) => ({
        estado,
        tarjetas: pedidos
          .map((p) => ({ ...p, items: p.items.filter((i) => i.estado === estado) }))
          .filter((p) => p.items.length > 0),
      })),
    [pedidos],
  );

  const pantallaCompleta = () => {
    if (document.fullscreenElement) document.exitFullscreen().catch(() => {});
    else document.documentElement.requestFullscreen().catch(() => {});
  };

  const itemsDeshacer = ultimo ? pedidos.flatMap((p) => p.items).find((i) => i.id === ultimo.id) : undefined;
  const BTN = "min-h-14 rounded-lg px-5 text-lg font-black uppercase tracking-wider";

  return (
    <main className="min-h-screen bg-[#0D0D0D] p-3 text-[#F2C894]">
      <header className="mb-3 flex flex-wrap items-center gap-3">
        <h1 className="font-epilogue text-4xl font-black uppercase tracking-tighter text-[#F2C777]">
          {ESTACION_LABEL[estacion]}
        </h1>
        {estacion !== "cocina" && (
          <button
            type="button"
            className={`${BTN} border-2 border-[#D96725] text-[#D96725]`}
            onClick={() => router.push(estacion === "barra" ? "/barra2" : "/barra")}
          >
            Ir a {estacion === "barra" ? ESTACION_LABEL.barra2 : ESTACION_LABEL.barra}
          </button>
        )}
        <button type="button" className={`${BTN} ${vista === "tablero" ? "bg-[#F2C777] text-[#0D0D0D]" : "border-2 border-[#732817]"}`} onClick={() => setVista("tablero")}>
          Pedidos
        </button>
        <button type="button" className={`${BTN} ${vista === "86" ? "bg-[#F2C777] text-[#0D0D0D]" : "border-2 border-[#732817]"}`} onClick={() => setVista("86")}>
          Agotados (86)
        </button>
        {itemsDeshacer && ultimo && (
          <button type="button" className={`${BTN} border-2 border-[#D96725] text-[#D96725]`} onClick={() => mover(itemsDeshacer, ultimo.anterior, true)}>
            Deshacer: {itemsDeshacer.nombre}
          </button>
        )}
        <span className="ml-auto flex gap-2">
          {estacion === "barra" && (
            <button
              type="button"
              className={`${BTN} border-2 border-[#F2C777] text-[#F2C777]`}
              onClick={() => {
                cola.current.push(...pedidos);
                vaciarCola();
              }}
            >
              Reimprimir
            </button>
          )}
          <button type="button" className={`${BTN} border-2 border-[#732817]`} onClick={pantallaCompleta}>
            Pantalla completa
          </button>
          <button type="button" className={`${BTN} border-2 border-[#732817] text-[#D96725]`} onClick={logout}>
            Salir
          </button>
        </span>
      </header>

      {error && (
        <p role="alert" className="mb-3 rounded-lg bg-[#D96725] p-3 text-xl font-black text-[#0D0D0D]">
          Sin conexión con el servidor: {error}. Reintentando…
        </p>
      )}

      {vista === "86" ? (
        <ul className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
          {productos.map((p) => (
            <li key={p.id} className="flex items-center justify-between gap-3 rounded-xl border-2 border-[#732817] p-4">
              <span className="text-2xl font-bold">{p.nombre}</span>
              <button
                type="button"
                role="switch"
                aria-checked={p.agotado}
                onClick={() => toggle86(p)}
                className={`${BTN} min-w-40 ${p.agotado ? "bg-[#D96725] text-[#0D0D0D]" : "bg-[#F2C777] text-[#0D0D0D]"}`}
              >
                {p.agotado ? "AGOTADO" : "Disponible"}
              </button>
            </li>
          ))}
          {productos.length === 0 && <li className="text-xl">Sin productos en esta estación.</li>}
        </ul>
      ) : (
        <div className="grid gap-3 lg:grid-cols-3">
          {columnas.map((col) => (
            <section key={col.estado} aria-label={ESTADO_LABEL[col.estado]} className="rounded-xl border-2 border-[#732817] p-2">
              <h2 className="mb-2 text-3xl font-black uppercase text-[#F2C777]">
                {ESTADO_LABEL[col.estado]} ({col.tarjetas.length})
              </h2>
              <div className="space-y-3">
                {cargando && <p className="text-xl">Cargando…</p>}
                {col.tarjetas.map((p) => {
                  const u = urgencia(Math.max(0, Math.floor((Date.now() - new Date(p.confirmado_at).getTime()) / 60000)));
                  const min = Math.max(0, Math.floor((Date.now() - new Date(p.confirmado_at).getTime()) / 60000));
                  return (
                    <article key={p.id} className="rounded-xl bg-[#1a1a1a] p-3">
                      <div className="mb-2 flex items-center justify-between gap-2">
                        <h3 className="text-4xl font-black text-[#F2C777]">{p.etiqueta}</h3>
                        <span className={`rounded-md px-3 py-1 text-xl font-black ${u.clase}`}>
                          {min} min · {u.label}
                        </span>
                      </div>
                      {p.notas && <p className="mb-2 text-xl font-bold text-[#D96725]">Nota: {p.notas}</p>}
                      <ul className="space-y-2">
                        {p.items.map((i) => (
                          <li key={i.id}>
                            <button
                              type="button"
                              disabled={col.estado === "listo"}
                              onClick={() => avanzar(i)}
                              className="w-full rounded-lg border-2 border-[#732817] p-3 text-left disabled:opacity-80"
                            >
                              <span className="text-3xl font-black">
                                {i.cantidad}× {i.nombre}
                              </span>
                              {i.opciones.map((o) => (
                                <strong key={o} className="block text-2xl text-[#F2C777]">
                                  + {o}
                                </strong>
                              ))}
                              {i.notas && <strong className="block text-2xl text-[#D96725]">NOTA: {i.notas}</strong>}
                              {col.estado !== "listo" && (
                                <span className="mt-1 block text-lg uppercase tracking-widest text-[#F2C894]">
                                  Toca para: {ESTADO_LABEL[ESTADOS[ESTADOS.indexOf(i.estado) + 1]]}
                                </span>
                              )}
                            </button>
                          </li>
                        ))}
                      </ul>
                    </article>
                  );
                })}
              </div>
            </section>
          ))}
        </div>
      )}
      {estacion === "barra" && impresion && <ThermalTicket order={aOrdenTermica(impresion)} mode="barra" widthMm={58} />}
    </main>
  );
}
