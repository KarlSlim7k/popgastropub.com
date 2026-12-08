"use client";

import { useDeferredValue, useEffect, useMemo, useState } from "react";
import Link from "next/link";
import { toast } from "sonner";
import ProductCustomizeModal from "@/components/order/ProductCustomizeModal";
import { hasPriceFromOptions, startingPrice } from "@/components/order/pricing";
import type { Product, SelectedOption, ShippingZone } from "@/components/order/order-types";
import { APIError, fetchAPI } from "@/lib/api";
import { useAuth } from "@/lib/auth-provider";
import { normalizeRole } from "@/lib/auth-session";
import { CANAL_LABELS } from "@/lib/canales";
import { BotonesComanda, useComandas, type ComandaEstado } from "@/components/pedidos/comandas";
import EstadoEnVivo from "@/components/captura/EstadoEnVivo";

interface Catalogo {
  categorias: { id: number; nombre: string }[];
  productos: Product[];
  mesas: { id: number; nombre: string }[];
  meseros: { id: number; nombre: string }[];
  abierto_ahora: boolean;
  mensaje_estado: string | null;
}

interface Linea {
  key: string;
  producto: Product;
  cantidad: number;
  opciones: SelectedOption[];
  notas: string;
}

interface Resultado {
  message: string;
  tracking_url: string | null;
  pedido: {
    id: number;
    comandas?: ComandaEstado[];
    folio: string;
    total: number;
    mesa: { nombre: string } | null;
    cliente_nombre: string | null;
  };
}

type Paso = "canal" | "datos" | "productos" | "confirmar";

const PASOS: { id: Paso; label: string }[] = [
  { id: "canal", label: "Canal" },
  { id: "datos", label: "Mesa o cliente" },
  { id: "productos", label: "Productos" },
  { id: "confirmar", label: "Confirmar" },
];

const DATOS_VACIOS = {
  mesa_id: "",
  mesero_id: "",
  cliente_nombre: "",
  cliente_telefono: "",
  zona_id: "",
  direccion_calle: "",
  direccion_colonia: "",
  direccion_referencias: "",
  notas: "",
};

const INPUT =
  "w-full min-h-12 rounded-lg border border-[#732817] bg-[#0D0D0D] px-4 text-base text-[#F2C894] placeholder:text-[#F2C894]/40 focus:border-[#F2C777] focus:outline-none";
const BOTON =
  "min-h-12 rounded-lg px-6 text-sm font-black uppercase tracking-widest transition-opacity disabled:cursor-not-allowed disabled:opacity-40";
const PRIMARIO = `${BOTON} bg-[#F2C777] text-[#0D0D0D]`;
const SECUNDARIO = `${BOTON} border border-[#732817] text-[#F2C894]`;

const opcionCls = (activa: boolean) =>
  `min-h-14 rounded-xl border-2 px-4 text-base font-black uppercase tracking-wide ${
    activa ? "border-[#F2C777] bg-[#732817] text-[#F2C777]" : "border-[#732817] text-[#F2C894]"
  }`;

/** Precio unitario estimado. El cobro real siempre lo calcula el servidor. */
function precioUnitario(linea: Pick<Linea, "producto" | "opciones">): number {
  return linea.opciones.reduce((suma, o) => suma + (o.precio_extra || 0), linea.producto.precio_efectivo);
}

const dinero = (n: number) => `$${n.toFixed(2)}`;

const normalizar = (s: string) => s.normalize("NFD").replace(/\p{Diacritic}/gu, "").toLowerCase();

// Se muestra al instante desde la sesión y se refresca en segundo plano (horario incluido).
const CACHE_CATALOGO = "pop:captura:catalogo";

function leerCache(): Catalogo | null {
  try {
    const raw = sessionStorage.getItem(CACHE_CATALOGO);
    return raw ? (JSON.parse(raw) as Catalogo) : null;
  } catch {
    return null;
  }
}

export default function CapturaPedido({ volverHref }: { volverHref: string }) {
  // Cambiar la llave reinicia la captura completa, con una idempotency_key nueva.
  const [intento, setIntento] = useState(0);
  return <Captura key={intento} volverHref={volverHref} onNuevo={() => setIntento((n) => n + 1)} />;
}

function Captura({ volverHref, onNuevo }: { volverHref: string; onNuevo: () => void }) {
  const { session } = useAuth();
  const esMesero = normalizeRole(session?.user?.role) === "mesero";

  // Se genera al abrir y se conserva en los reintentos: el servidor no duplica el pedido.
  const [idempotencyKey] = useState(() => crypto.randomUUID());
  const [catalogo, setCatalogo] = useState<Catalogo | null>(null);
  const [zonas, setZonas] = useState<ShippingZone[]>([]);
  const [errorCarga, setErrorCarga] = useState("");

  // Meseros: casi siempre es mesa, así que se arranca en elegir mesa.
  const [paso, setPaso] = useState<Paso>(esMesero ? "datos" : "canal");
  const [canal, setCanal] = useState(esMesero ? "mesa" : "");
  const [entrega, setEntrega] = useState<"recoger" | "domicilio">("recoger");
  const [datos, setDatos] = useState(DATOS_VACIOS);
  const [lineas, setLineas] = useState<Linea[]>([]);
  const [busqueda, setBusqueda] = useState("");
  const busquedaDiferida = useDeferredValue(busqueda);
  const [categoria, setCategoria] = useState("");
  const [personalizando, setPersonalizando] = useState<Product | null>(null);
  const [enviando, setEnviando] = useState(false);
  const [error, setError] = useState("");
  const [resultado, setResultado] = useState<Resultado | null>(null);
  const { imprimir, hojas } = useComandas();

  const tipoEntrega = canal === "mesa" ? "mesa" : entrega;

  // La sesión puede llegar después del primer render.
  useEffect(() => {
    if (esMesero && paso === "canal" && !canal) {
      setCanal("mesa");
      setPaso("datos");
    }
  }, [esMesero, paso, canal]);

  useEffect(() => {
    const enCache = leerCache();
    if (enCache) setCatalogo(enCache);
    fetchAPI<Catalogo>("/staff/catalogo-interno")
      .then((cat) => {
        setCatalogo(cat);
        try {
          sessionStorage.setItem(CACHE_CATALOGO, JSON.stringify(cat));
        } catch {}
      })
      .catch((err) => {
        if (!enCache) setErrorCarga(err?.message || "No se pudo cargar el catálogo.");
      });
    fetchAPI<{ zonas_envio: ShippingZone[] }>("/pedidos/config")
      .then((cfg) => setZonas((cfg.zonas_envio ?? []).filter((z) => z.activa)))
      .catch(() => {});
  }, []);

  const set = (campo: keyof typeof DATOS_VACIOS) => (e: { target: { value: string } }) =>
    setDatos((d) => ({ ...d, [campo]: e.target.value }));

  // Nombres normalizados una sola vez por catálogo, no en cada tecla.
  const indice = useMemo(
    () => (catalogo?.productos ?? []).map((p) => ({ p, n: normalizar(p.nombre) })),
    [catalogo]
  );

  const visibles = useMemo(() => {
    const q = normalizar(busquedaDiferida.trim());
    return indice
      .filter(({ p, n }) => (q ? n.includes(q) : !categoria || p.categoria === categoria))
      .map(({ p }) => p);
  }, [indice, busquedaDiferida, categoria]);

  const enCarrito = useMemo(() => {
    const m = new Map<number, number>();
    for (const l of lineas) m.set(l.producto.id, (m.get(l.producto.id) ?? 0) + l.cantidad);
    return m;
  }, [lineas]);

  const subtotal = lineas.reduce((suma, l) => suma + precioUnitario(l) * l.cantidad, 0);
  const zona = zonas.find((z) => String(z.id) === datos.zona_id);
  const envio = tipoEntrega === "domicilio" ? Number(zona?.costo_envio ?? 0) : 0;

  const datosCompletos =
    tipoEntrega === "mesa"
      ? datos.mesa_id !== ""
      : datos.cliente_nombre.trim() !== "" &&
        (tipoEntrega !== "domicilio" ||
          [datos.cliente_telefono, datos.zona_id, datos.direccion_calle, datos.direccion_colonia].every((v) => v.trim()));

  const agregar = (producto: Product, cantidad: number, opciones: SelectedOption[], notas: string) => {
    setLineas((actuales) => {
      const firma = JSON.stringify([producto.id, opciones.map((o) => [o.grupo_id, o.opcion_id]), notas]);
      const existe = actuales.find((l) => l.key === firma);
      return existe
        ? actuales.map((l) => (l === existe ? { ...l, cantidad: Math.min(99, l.cantidad + cantidad) } : l))
        : [...actuales, { key: firma, producto, cantidad, opciones, notas }];
    });
    toast.success(`${producto.nombre} agregado`, { id: "captura-agregado", duration: 1200 });
  };

  const elegir = (producto: Product) =>
    producto.grupos_opciones?.length ? setPersonalizando(producto) : agregar(producto, 1, [], "");

  const cambiarCantidad = (key: string, delta: number) =>
    setLineas((actuales) =>
      actuales
        .map((l) => (l.key === key ? { ...l, cantidad: Math.min(99, l.cantidad + delta) } : l))
        .filter((l) => l.cantidad > 0)
    );

  const enviar = async () => {
    setEnviando(true);
    setError("");
    try {
      const res = await fetchAPI<Resultado>("/staff/pedidos", {
        method: "POST",
        body: JSON.stringify({
          ...datos,
          mesa_id: datos.mesa_id || null,
          mesero_id: datos.mesero_id || null,
          canal_origen: canal,
          tipo_entrega: tipoEntrega,
          idempotency_key: idempotencyKey,
          items: lineas.map((l) => ({
            producto_id: l.producto.id,
            cantidad: l.cantidad,
            opciones: l.opciones.map((o) => ({ grupo_id: String(o.grupo_id), opcion_id: String(o.opcion_id) })),
            notas_item: l.notas || null,
          })),
        }),
      });
      setResultado(res);
    } catch (err) {
      setError(
        err instanceof APIError
          ? err.getAllMessages()
          : "No hubo respuesta. Vuelve a intentar: el pedido no se duplicará."
      );
    } finally {
      setEnviando(false);
    }
  };

  const copiarEnlace = async (url: string) => {
    try {
      await navigator.clipboard.writeText(url);
      toast.success("Enlace copiado");
    } catch {
      window.prompt("Copia el enlace de seguimiento:", url);
    }
  };

  const encabezado = (
    <div className="flex items-center justify-between gap-4">
      <h1 className="font-epilogue text-2xl font-black uppercase tracking-tighter text-[#F2C777]">Nuevo pedido</h1>
      <Link href={volverHref} className={`${SECUNDARIO} flex items-center`}>
        Volver
      </Link>
    </div>
  );

  if (errorCarga || !catalogo) {
    return (
      <div className="mx-auto max-w-3xl space-y-6">
        {encabezado}
        <p role="status" className="text-center text-base text-[#F2C894]">
          {errorCarga || "Cargando catálogo…"}
        </p>
      </div>
    );
  }

  if (resultado) {
    const { pedido, tracking_url } = resultado;
    return (
      <div className="mx-auto max-w-xl space-y-6 text-center">
        <p className="font-epilogue text-3xl font-black uppercase text-[#F2C777]">Pedido #{pedido.folio}</p>
        <p role="status" className="text-base text-[#F2C894]">{resultado.message}</p>
        <p className="text-xl font-bold text-[#F2C894]">
          {pedido.mesa?.nombre ?? pedido.cliente_nombre} · Total {dinero(pedido.total)}
        </p>
        <div className="flex flex-wrap justify-center gap-3">
          <BotonesComanda pedidoId={pedido.id} comandas={pedido.comandas ?? []} imprimir={imprimir} />
        </div>
        {hojas}
        <EstadoEnVivo pedidoId={pedido.id} />
        <div className="flex flex-col gap-3">
          {tracking_url && (
            <button type="button" onClick={() => copiarEnlace(tracking_url)} className={PRIMARIO}>
              Copiar enlace de seguimiento
            </button>
          )}
          <button type="button" onClick={onNuevo} className={tracking_url ? SECUNDARIO : PRIMARIO}>
            Capturar otro pedido
          </button>
          <Link href={volverHref} className={`${SECUNDARIO} flex items-center justify-center`}>
            Volver
          </Link>
        </div>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-3xl space-y-6 font-manrope">
      {encabezado}

      <ol className="flex flex-wrap gap-2 text-xs font-bold uppercase tracking-widest">
        {PASOS.map((p, i) => (
          <li
            key={p.id}
            aria-current={p.id === paso ? "step" : undefined}
            className={`rounded-md border px-3 py-1.5 ${
              p.id === paso ? "border-[#F2C777] text-[#F2C777]" : "border-[#732817] text-[#F2C894]/60"
            }`}
          >
            {i + 1}. {p.label}
          </li>
        ))}
      </ol>

      {!catalogo.abierto_ahora && (
        <p role="alert" className="rounded-lg border-2 border-[#D96725] p-4 font-bold text-[#D96725]">
          No se puede capturar ahora. {catalogo.mensaje_estado}
        </p>
      )}

      {paso === "canal" && (
        <div className="grid grid-cols-2 gap-4">
          {Object.entries(CANAL_LABELS).map(([valor, label]) => (
            <button
              key={valor}
              type="button"
              onClick={() => {
                setCanal(valor);
                setPaso("datos");
              }}
              className={`${opcionCls(canal === valor)} min-h-24 text-lg`}
            >
              {label}
            </button>
          ))}
        </div>
      )}

      {paso === "datos" && (
        <div className="space-y-5">
          {tipoEntrega === "mesa" ? (
            <fieldset>
              <legend className="mb-3 font-bold text-[#F2C894]">Mesa</legend>
              <div className="grid grid-cols-3 gap-3 sm:grid-cols-4">
                {catalogo.mesas.map((m) => (
                  <button
                    key={m.id}
                    type="button"
                    aria-pressed={datos.mesa_id === String(m.id)}
                    onClick={() => {
                      setDatos((d) => ({ ...d, mesa_id: String(m.id) }));
                      if (esMesero) setPaso("productos");
                    }}
                    className={opcionCls(datos.mesa_id === String(m.id))}
                  >
                    {m.nombre}
                  </button>
                ))}
              </div>
            </fieldset>
          ) : (
            <>
              <div className="grid grid-cols-2 gap-3">
                {(["recoger", "domicilio"] as const).map((t) => (
                  <button
                    key={t}
                    type="button"
                    aria-pressed={entrega === t}
                    onClick={() => setEntrega(t)}
                    className={opcionCls(entrega === t)}
                  >
                    {t === "recoger" ? "Para recoger" : "A domicilio"}
                  </button>
                ))}
              </div>
              <input className={INPUT} aria-label="Nombre del cliente" placeholder="Nombre del cliente" value={datos.cliente_nombre} onChange={set("cliente_nombre")} />
              <input className={INPUT} type="tel" aria-label="Teléfono" placeholder={tipoEntrega === "domicilio" ? "Teléfono" : "Teléfono (opcional)"} value={datos.cliente_telefono} onChange={set("cliente_telefono")} />
              {tipoEntrega === "domicilio" && (
                <>
                  <select className={INPUT} aria-label="Zona de envío" value={datos.zona_id} onChange={set("zona_id")}>
                    <option value="">Zona de envío…</option>
                    {zonas.map((z) => (
                      <option key={z.id} value={z.id}>
                        {z.nombre}
                      </option>
                    ))}
                  </select>
                  <input className={INPUT} aria-label="Calle y número" placeholder="Calle y número" value={datos.direccion_calle} onChange={set("direccion_calle")} />
                  <input className={INPUT} aria-label="Colonia" placeholder="Colonia" value={datos.direccion_colonia} onChange={set("direccion_colonia")} />
                  <input className={INPUT} aria-label="Referencias" placeholder="Referencias (opcional)" value={datos.direccion_referencias} onChange={set("direccion_referencias")} />
                </>
              )}
            </>
          )}

          {!esMesero && (
            <select className={INPUT} aria-label="Mesero responsable" value={datos.mesero_id} onChange={set("mesero_id")}>
              <option value="">Mesero responsable (opcional)</option>
              {catalogo.meseros.map((m) => (
                <option key={m.id} value={m.id}>
                  {m.nombre}
                </option>
              ))}
            </select>
          )}

          <div className="flex justify-between gap-3">
            <button type="button" onClick={() => setPaso("canal")} className={SECUNDARIO}>Atrás</button>
            <button type="button" onClick={() => setPaso("productos")} disabled={!datosCompletos} className={PRIMARIO}>Siguiente</button>
          </div>
        </div>
      )}

      {paso === "productos" && (
        <div className="space-y-4">
          <div className="sticky top-0 z-10 space-y-2 bg-[#0D0D0D] pb-2 pt-1">
            <input className={INPUT} type="search" aria-label="Buscar producto" placeholder="Buscar producto…" value={busqueda} onChange={(e) => setBusqueda(e.target.value)} />
            <div className="flex gap-2 overflow-x-auto pb-1">
              {[{ id: 0, nombre: "" }, ...catalogo.categorias].map((c) => (
                <button
                  key={c.id}
                  type="button"
                  aria-pressed={!busqueda && categoria === c.nombre}
                  onClick={() => {
                    setCategoria(c.nombre);
                    setBusqueda("");
                  }}
                  className={`${opcionCls(!busqueda && categoria === c.nombre)} min-h-11 shrink-0 whitespace-nowrap text-xs`}
                >
                  {c.nombre || "Todo"}
                </button>
              ))}
            </div>
          </div>
          <ul className="grid gap-2 sm:grid-cols-2">
            {visibles.map((p) => {
              const n = enCarrito.get(p.id) ?? 0;
              return (
              <li key={p.id}>
                <button
                  type="button"
                  onClick={() => elegir(p)}
                  className={`flex min-h-16 w-full items-center justify-between gap-3 rounded-lg border-2 px-4 text-left text-[#F2C894] active:bg-[#732817] ${
                    n > 0 ? "border-[#F2C777]" : "border-[#732817]"
                  }`}
                >
                  <span className="flex items-center gap-2 font-bold">
                    {n > 0 && (
                      <span aria-label={`${n} en el pedido`} className="rounded-md bg-[#F2C777] px-2 py-0.5 text-sm font-black text-[#0D0D0D]">
                        ×{n}
                      </span>
                    )}
                    {p.nombre}
                  </span>
                  <span className="shrink-0 font-black text-[#F2C777]">
                    {hasPriceFromOptions(p) && "Desde "}
                    {dinero(startingPrice(p))}
                  </span>
                </button>
              </li>
              );
            })}
          </ul>
          {visibles.length === 0 && <p className="text-center text-[#F2C894]">Sin resultados.</p>}

          <div className="sticky bottom-24 flex justify-between gap-3 rounded-xl border border-[#732817] bg-[#0D0D0D] p-3 lg:bottom-4">
            <button type="button" onClick={() => setPaso("datos")} className={SECUNDARIO}>Atrás</button>
            <button type="button" onClick={() => setPaso("confirmar")} disabled={lineas.length === 0} className={PRIMARIO}>
              Revisar ({lineas.reduce((n, l) => n + l.cantidad, 0)}) {dinero(subtotal)}
            </button>
          </div>
        </div>
      )}

      {paso === "confirmar" && (
        <div className="space-y-4">
          <p className="text-base font-bold text-[#F2C777]">
            {CANAL_LABELS[canal]} ·{" "}
            {tipoEntrega === "mesa"
              ? catalogo.mesas.find((m) => String(m.id) === datos.mesa_id)?.nombre
              : `${datos.cliente_nombre} · ${tipoEntrega === "domicilio" ? "A domicilio" : "Para recoger"}`}
          </p>

          <ul className="space-y-2">
            {lineas.map((l) => (
              <li key={l.key} className="flex items-center justify-between gap-3 rounded-lg border border-[#732817] p-3 text-[#F2C894]">
                <div className="min-w-0">
                  <p className="font-bold">{l.producto.nombre}</p>
                  {l.opciones.length > 0 && <p className="text-xs">{l.opciones.map((o) => o.nombre_opcion).join(", ")}</p>}
                  {l.notas && <p className="text-xs text-[#D96725]">Nota: {l.notas}</p>}
                  <p className="text-sm font-black text-[#F2C777]">{dinero(precioUnitario(l) * l.cantidad)}</p>
                </div>
                <div className="flex shrink-0 items-center gap-2">
                  <button type="button" aria-label={`Quitar uno de ${l.producto.nombre}`} onClick={() => cambiarCantidad(l.key, -1)} className="h-11 w-11 rounded-lg border border-[#732817] text-xl font-black">−</button>
                  <span className="w-6 text-center font-black">{l.cantidad}</span>
                  <button type="button" aria-label={`Agregar uno de ${l.producto.nombre}`} onClick={() => cambiarCantidad(l.key, 1)} className="h-11 w-11 rounded-lg border border-[#732817] text-xl font-black">+</button>
                </div>
              </li>
            ))}
          </ul>

          <input className={INPUT} aria-label="Notas del pedido" placeholder="Notas del pedido (opcional)" value={datos.notas} onChange={set("notas")} />

          <div className="space-y-1 text-right text-[#F2C894]">
            {envio > 0 && <p>Envío {dinero(envio)}</p>}
            <p className="text-2xl font-black text-[#F2C777]">Total estimado {dinero(subtotal + envio)}</p>
          </div>

          {error && (
            <p role="alert" className="rounded-lg border-2 border-[#D96725] p-4 font-bold text-[#D96725]">
              {error}
            </p>
          )}

          <div className="flex justify-between gap-3">
            <button type="button" onClick={() => setPaso("productos")} disabled={enviando} className={SECUNDARIO}>Atrás</button>
            <button type="button" onClick={enviar} disabled={enviando || lineas.length === 0 || !catalogo.abierto_ahora} className={PRIMARIO}>
              {enviando ? "Enviando…" : "Confirmar pedido"}
            </button>
          </div>
        </div>
      )}

      {personalizando && (
        <ProductCustomizeModal
          key={personalizando.id}
          product={personalizando}
          isOpen
          onClose={() => setPersonalizando(null)}
          onAdd={agregar}
        />
      )}
    </div>
  );
}
