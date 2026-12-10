"use client";

import React, { useState, useEffect, useRef, useCallback } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useAuth } from "@/lib/auth-provider";
import { fetchAPI, fetchWithCsrf, API_URL, APIError } from "@/lib/api";
import { OrderConfig, CartItem } from "./order-types";
import { getCartItems, clearCart, saveActiveOrder } from "./cart-storage";

interface Props {
  isOpen: boolean;
  onClose: () => void;
  config: OrderConfig | null;
}

export default function CheckoutModal({ isOpen, onClose, config }: Props) {
  const router = useRouter();
  const { session } = useAuth();

  const [tipoEntrega, setTipoEntrega] = useState<"domicilio" | "recoger">("domicilio");
  const [nombre, setNombre] = useState("");
  const [telefono, setTelefono] = useState("");
  const [email, setEmail] = useState("");

  const [zonaId, setZonaId] = useState<string>("");
  const [modoDireccion, setModoDireccion] = useState<"manual" | "ubicacion">("manual");
  const [calle, setCalle] = useState("");
  const [colonia, setColonia] = useState("");
  const [referencias, setReferencias] = useState("");
  const [ubicacionCoords, setUbicacionCoords] = useState<{ lat: number; lng: number } | null>(null);
  const [locatingGps, setLocatingGps] = useState(false);
  const [gpsError, setGpsError] = useState<string | null>(null);

  const [metodoPago, setMetodoPago] = useState<"efectivo" | "transferencia" | "terminal">("efectivo");
  const [pagoCon, setPagoCon] = useState("");
  const [notas, setNotas] = useState("");

  const [cartItems, setCartItems] = useState<CartItem[]>([]);
  const [loading, setLoading] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);
  const [estadoActual, setEstadoActual] = useState<OrderConfig | null>(null);
  const errorRef = useRef<HTMLDivElement>(null);

  // El `config` del menú puede llevar horas cargado: se vuelve a consultar el horario.
  const actualizarEstado = useCallback(() => {
    fetchAPI<OrderConfig>("/pedidos/config")
      .then(setEstadoActual)
      .catch(() => {});
  }, []);

  useEffect(() => {
    if (!isOpen) return;
    setErrorMsg(null);
    actualizarEstado();
  }, [isOpen, actualizarEstado]);

  useEffect(() => {
    errorRef.current?.scrollIntoView({ behavior: "smooth", block: "nearest" });
  }, [errorMsg]);

  useEffect(() => {
    if (isOpen) {
      setCartItems(getCartItems());
      if (session?.user) {
        setNombre((prev) => prev || session.user.name || "");
        setTelefono((prev) => prev || session.user.phone || "");
        setEmail((prev) => prev || session.user.email || "");
      }
      if (!zonaId && config?.zonas_envio?.length) {
        const firstActive = config.zonas_envio.find((z) => z.activa);
        if (firstActive) setZonaId(String(firstActive.id));
      }
    }
  }, [isOpen, session, config, zonaId]);

  if (!isOpen) return null;

  const subtotal = cartItems.reduce((sum, item) => sum + item.precio_unitario * item.cantidad, 0);
  const activeZones = (config?.zonas_envio || []).filter((z) => z.activa !== false);
  const selectedZone = activeZones.find((z) => String(z.id) === String(zonaId));
  const costoEnvio = tipoEntrega === "domicilio" && selectedZone ? Number(selectedZone.costo_envio || 0) : 0;
  const total = subtotal + costoEnvio;

  const estadoPedidos = estadoActual ?? config;
  const pedidosCerrados = estadoPedidos?.disponible_para_pedir === false;
  const mensajeCerrado =
    estadoPedidos?.mensaje_estado || "El restaurante no está recibiendo pedidos en este momento.";

  const pointsEstimated = Math.floor(total * (config?.points_per_peso || 0.1));

  const isMinimoValid =
    tipoEntrega === "domicilio" && selectedZone
      ? subtotal >= Number(selectedZone.minimo_pedido || 0)
      : true;

  const handleObtenerUbicacion = () => {
    setGpsError(null);
    setErrorMsg(null);
    if (typeof navigator === "undefined" || !navigator.geolocation) {
      setGpsError("Tu navegador no permite compartir ubicación. Usa la opción manual.");
      return;
    }
    setLocatingGps(true);
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        setUbicacionCoords({
          lat: Number(pos.coords.latitude.toFixed(7)),
          lng: Number(pos.coords.longitude.toFixed(7)),
        });
        setLocatingGps(false);
      },
      (err) => {
        setLocatingGps(false);
        if (err.code === err.PERMISSION_DENIED) {
          setGpsError("Permiso de ubicación denegado. Habilítalo en tu navegador o ingresa tu dirección manualmente.");
        } else {
          setGpsError("No pudimos obtener tu ubicación exacta. Intenta de nuevo o ingresa tu dirección manualmente.");
        }
      },
      { enableHighAccuracy: true, timeout: 12000, maximumAge: 0 }
    );
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setErrorMsg(null);

    if (!nombre.trim() || !telefono.trim()) {
      setErrorMsg("Por favor ingresa tu nombre y teléfono de contacto.");
      return;
    }

    if (tipoEntrega === "domicilio") {
      if (!zonaId || !selectedZone) {
        setErrorMsg("Selecciona una zona de envío.");
        return;
      }
      if (modoDireccion === "ubicacion") {
        if (!ubicacionCoords) {
          setErrorMsg("Comparte tu ubicación exacta o cambia a dirección manual.");
          return;
        }
      } else if (!calle.trim() || !colonia.trim() || !referencias.trim()) {
        setErrorMsg("Ingresa calle, colonia y referencias de fachada para la entrega.");
        return;
      }
      if (!isMinimoValid) {
        setErrorMsg(
          `El subtotal mínimo para ${selectedZone.nombre} es $${selectedZone.minimo_pedido}. Te faltan $${(
            selectedZone.minimo_pedido - subtotal
          ).toFixed(2)}.`
        );
        return;
      }
    }

    if (metodoPago === "efectivo" && pagoCon.trim() !== "" && Number(pagoCon) < total) {
      setErrorMsg("El monto con el que pagas no puede ser menor al total del pedido.");
      return;
    }

    if (cartItems.length === 0) {
      setErrorMsg("Tu carrito está vacío.");
      return;
    }

    setLoading(true);

    try {
      const formData = new FormData();
      formData.append("tipo_entrega", tipoEntrega);
      formData.append("cliente_nombre", nombre.trim());
      formData.append("cliente_telefono", telefono.trim());
      if (email.trim()) formData.append("cliente_email", email.trim());

      if (tipoEntrega === "domicilio") {
        formData.append("zona_id", String(zonaId));
        if (modoDireccion === "ubicacion" && ubicacionCoords) {
          formData.append("ubicacion_lat", String(ubicacionCoords.lat));
          formData.append("ubicacion_lng", String(ubicacionCoords.lng));
          if (referencias.trim()) formData.append("direccion_referencias", referencias.trim());
        } else {
          formData.append("direccion_calle", calle.trim());
          formData.append("direccion_colonia", colonia.trim());
          formData.append("direccion_referencias", referencias.trim());
        }
      }

      formData.append("metodo_pago", metodoPago);
      if (metodoPago === "efectivo" && pagoCon.trim() !== "") {
        formData.append("pago_con", pagoCon);
      }
      if (notas.trim()) formData.append("notas", notas.trim());

      const itemsPayload = cartItems.map((ci) => ({
        producto_id: ci.producto_id,
        cantidad: ci.cantidad,
        opciones: ci.opciones.map((o) => ({ grupo_id: o.grupo_id, opcion_id: o.opcion_id })),
        notas_item: ci.notas_item || null,
      }));

      formData.append("items", JSON.stringify(itemsPayload));

      const response = await fetchWithCsrf(`${API_URL}/pedidos`, {
        method: "POST",
        body: formData,
      });

      const data = await response.json();

      if (!response.ok) {
        throw new APIError(data.message || "Error al crear el pedido", response.status, data.errors ?? {});
      }

      const folio = data.pedido?.folio || data.folio;
      const trackingToken = data.tracking_token || "";

      saveActiveOrder({
        folio,
        tracking_token: trackingToken,
        created_at: new Date().toISOString(),
        invitado: !session?.user,
      });

      clearCart();
      onClose();
      router.push(`/pedido/${folio}?t=${encodeURIComponent(trackingToken)}`);
    } catch (err: any) {
      if (err.status === 422) actualizarEstado();
      setErrorMsg(err.getAllMessages ? err.getAllMessages() : err.message || "Error al procesar el pedido");
    } finally {
      setLoading(false);
    }
  };

  const cambioEfectivo = pagoCon && Number(pagoCon) >= total ? Number(pagoCon) - total : 0;

  return (
    // z-[90] queda sobre las barras de navegación. En escritorio se desplaza toda la capa
    // (`my-auto` centra sin recortar arriba); en móvil, solo el cuerpo de la ventana.
    <div className="modal-root modal-pad fixed inset-0 bg-black/85 backdrop-blur-md z-[90] flex items-start justify-center overflow-y-auto animate-in fade-in duration-200">
      <div className="bg-[#1C1C1C] border border-white/10 rounded-3xl max-w-2xl w-full my-auto relative shadow-2xl flex flex-col max-h-full overflow-hidden desk:block desk:max-h-none desk:overflow-visible">
        <button
          type="button"
          onClick={onClose}
          aria-label="Cerrar"
          className="modal-close absolute top-3 right-3 desk:top-6 desk:right-6 text-white/50 hover:text-white"
        >
          <span className="material-symbols-outlined">close</span>
        </button>

        <div className="space-y-1 shrink-0 pl-5 pr-16 pt-5 pb-3 desk:px-8 desk:pt-8 desk:pb-0">
          <h2 className="text-xl desk:text-3xl font-black uppercase tracking-tight text-white">
            Finalizar <span className="text-[#F2C777]">Pedido</span>
          </h2>
          <p className="text-xs text-white/60">
            Completa tus datos para procesar tu orden en POP Perote.
          </p>
        </div>

        <div className="min-h-0 overflow-y-auto overscroll-contain px-5 pb-5 pt-2 space-y-6 desk:overflow-visible desk:px-8 desk:pb-8 desk:pt-6">
        {pedidosCerrados && (
          <div className="bg-[#D96725]/15 border border-[#D96725]/50 p-4 rounded-2xl flex items-start gap-3">
            <span className="material-symbols-outlined text-xl text-[#F2C777]">schedule</span>
            <div className="text-xs space-y-1">
              <p className="font-black uppercase text-[#F2C777]">{mensajeCerrado}</p>
              <p className="text-white/70">
                Por ahora no podemos recibir tu pedido. Tu carrito se queda guardado.
              </p>
            </div>
          </div>
        )}

        <form onSubmit={handleSubmit} className="space-y-6">
          <div className="space-y-3">
            <label className="text-xs font-black uppercase tracking-wider text-white/70">
              Tipo de Entrega
            </label>
            <div className="grid grid-cols-2 gap-4">
              <button
                type="button"
                onClick={() => setTipoEntrega("domicilio")}
                className={`p-4 rounded-2xl border text-left flex items-center gap-3 transition-all ${
                  tipoEntrega === "domicilio"
                    ? "bg-[#D96725]/20 border-[#D96725] text-white"
                    : "bg-white/5 border-white/5 text-white/60 hover:bg-white/10"
                }`}
              >
                <span className="material-symbols-outlined text-xl text-[#F2C777]">local_shipping</span>
                <div>
                  <p className="text-xs font-black uppercase">A Domicilio</p>
                  <p className="text-[10px] text-white/50">
                    Est. {config?.tiempos_estimados?.domicilio ?? 40} min
                  </p>
                </div>
              </button>

              <button
                type="button"
                onClick={() => setTipoEntrega("recoger")}
                className={`p-4 rounded-2xl border text-left flex items-center gap-3 transition-all ${
                  tipoEntrega === "recoger"
                    ? "bg-[#D96725]/20 border-[#D96725] text-white"
                    : "bg-white/5 border-white/5 text-white/60 hover:bg-white/10"
                }`}
              >
                <span className="material-symbols-outlined text-xl text-[#F2C777]">store</span>
                <div>
                  <p className="text-xs font-black uppercase">Para Recoger</p>
                  <p className="text-[10px] text-white/50">
                    Justo Sierra #11 ({config?.tiempos_estimados?.recoger ?? 20} min)
                  </p>
                </div>
              </button>
            </div>
          </div>

          <div className="space-y-4 bg-white/5 p-4 rounded-2xl border border-white/5">
            <h3 className="text-xs font-black uppercase tracking-wider text-[#F2C777]">
              1. Datos de Contacto
            </h3>
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div className="space-y-1">
                <label className="text-[10px] font-bold uppercase text-white/60">Nombre completo *</label>
                <input
                  type="text"
                  required
                  placeholder="Tu nombre"
                  value={nombre}
                  onChange={(e) => setNombre(e.target.value)}
                  className="w-full bg-[#1C1C1C] border border-white/10 rounded-xl px-4 py-3 text-xs text-white focus:outline-none focus:border-[#F2C777]"
                />
              </div>
              <div className="space-y-1">
                <label className="text-[10px] font-bold uppercase text-white/60">Teléfono / WhatsApp *</label>
                <input
                  type="tel"
                  required
                  placeholder="282 000 0000"
                  value={telefono}
                  onChange={(e) => setTelefono(e.target.value)}
                  className="w-full bg-[#1C1C1C] border border-white/10 rounded-xl px-4 py-3 text-xs text-white focus:outline-none focus:border-[#F2C777]"
                />
              </div>
            </div>
            <div className="space-y-1">
              <label className="text-[10px] font-bold uppercase text-white/60">Correo electrónico (opcional)</label>
              <input
                type="email"
                placeholder="correo@dominio.com"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                className="w-full bg-[#1C1C1C] border border-white/10 rounded-xl px-4 py-3 text-xs text-white focus:outline-none focus:border-[#F2C777]"
              />
            </div>
            {!session?.user ? (
              <p className="text-[10px] text-[#F2C777]">
                Puedes pedir como invitado sin registro, o{" "}
                <Link href="/login" className="underline font-black">
                  iniciar sesión
                </Link>{" "}
                para sumar +{pointsEstimated} POP Points al recibir tu pedido.
              </p>
            ) : (
              <p className="text-[10px] text-green-400 font-bold">
                Cuenta conectada ({session.user.name}): ganarás +{pointsEstimated} POP Points al entregarse tu orden.
              </p>
            )}
          </div>

          {tipoEntrega === "domicilio" && (
            <div className="space-y-4 bg-white/5 p-4 rounded-2xl border border-white/5 animate-in fade-in duration-200">
              <h3 className="text-xs font-black uppercase tracking-wider text-[#F2C777]">
                2. Dirección de Envío
              </h3>
              <div className="space-y-1">
                <label className="text-[10px] font-bold uppercase text-white/60">Zona de Envío *</label>
                <select
                  required
                  value={zonaId}
                  onChange={(e) => setZonaId(e.target.value)}
                  className="w-full bg-[#1C1C1C] border border-white/10 rounded-xl px-4 py-3 text-xs text-white focus:outline-none focus:border-[#F2C777]"
                >
                  <option value="">Selecciona tu zona...</option>
                  {activeZones.map((z) => (
                    <option key={String(z.id)} value={String(z.id)}>
                      {z.nombre} (Mín. ${z.minimo_pedido} • Envío ${z.costo_envio})
                    </option>
                  ))}
                </select>
              </div>

              {selectedZone && !isMinimoValid && (
                <div className="bg-orange-500/10 border border-orange-500/30 p-3 rounded-xl text-orange-400 text-xs font-bold">
                  El pedido mínimo para {selectedZone.nombre} es ${selectedZone.minimo_pedido}. Te faltan $
                  {(selectedZone.minimo_pedido - subtotal).toFixed(2)} MXN.
                </div>
              )}

              <div className="space-y-2">
                <label className="text-[10px] font-bold uppercase text-white/60">
                  ¿Cómo deseas indicar tu dirección?
                </label>
                <div className="grid grid-cols-2 gap-3">
                  <button
                    type="button"
                    onClick={() => {
                      setModoDireccion("manual");
                      setGpsError(null);
                    }}
                    className={`p-3 rounded-xl border text-left flex items-center gap-2.5 transition-all ${
                      modoDireccion === "manual"
                        ? "bg-[#D96725]/20 border-[#D96725] text-white"
                        : "bg-[#1C1C1C] border-white/10 text-white/60 hover:bg-white/10"
                    }`}
                  >
                    <span className="material-symbols-outlined text-lg text-[#F2C777]">edit_location_alt</span>
                    <div>
                      <p className="text-xs font-black uppercase">Manual</p>
                      <p className="text-[10px] text-white/50">Calle y colonia</p>
                    </div>
                  </button>

                  <button
                    type="button"
                    onClick={() => {
                      setModoDireccion("ubicacion");
                      if (!ubicacionCoords && !locatingGps) {
                        handleObtenerUbicacion();
                      }
                    }}
                    className={`p-3 rounded-xl border text-left flex items-center gap-2.5 transition-all ${
                      modoDireccion === "ubicacion"
                        ? "bg-[#D96725]/20 border-[#D96725] text-white"
                        : "bg-[#1C1C1C] border-white/10 text-white/60 hover:bg-white/10"
                    }`}
                  >
                    <span className="material-symbols-outlined text-lg text-[#F2C777]">my_location</span>
                    <div>
                      <p className="text-xs font-black uppercase">Ubicación exacta</p>
                      <p className="text-[10px] text-white/50">Enviar GPS a oficina</p>
                    </div>
                  </button>
                </div>
              </div>

              {modoDireccion === "manual" ? (
                <>
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div className="space-y-1">
                      <label className="text-[10px] font-bold uppercase text-white/60">Calle y número *</label>
                      <input
                        type="text"
                        required
                        placeholder="Av. Justo Sierra #11"
                        value={calle}
                        onChange={(e) => setCalle(e.target.value)}
                        className="w-full bg-[#1C1C1C] border border-white/10 rounded-xl px-4 py-3 text-xs text-white focus:outline-none focus:border-[#F2C777]"
                      />
                    </div>
                    <div className="space-y-1">
                      <label className="text-[10px] font-bold uppercase text-white/60">Colonia *</label>
                      <input
                        type="text"
                        required
                        placeholder="Col. Amado Nervo"
                        value={colonia}
                        onChange={(e) => setColonia(e.target.value)}
                        className="w-full bg-[#1C1C1C] border border-white/10 rounded-xl px-4 py-3 text-xs text-white focus:outline-none focus:border-[#F2C777]"
                      />
                    </div>
                  </div>
                  <div className="space-y-1">
                    <label className="text-[10px] font-bold uppercase text-white/60">
                      Referencias de fachada / entre calles *
                    </label>
                    <input
                      type="text"
                      required
                      placeholder="Casa color blanca, portón negro frente al parque..."
                      value={referencias}
                      onChange={(e) => setReferencias(e.target.value)}
                      className="w-full bg-[#1C1C1C] border border-white/10 rounded-xl px-4 py-3 text-xs text-white focus:outline-none focus:border-[#F2C777]"
                    />
                  </div>
                </>
              ) : (
                <div className="bg-[#141414] border border-white/10 p-4 rounded-xl space-y-3">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-xs text-white/80">
                      Comparte tu ubicación exacta para recibirla en oficina y enviarla al repartidor.
                    </p>
                    <button
                      type="button"
                      onClick={handleObtenerUbicacion}
                      disabled={locatingGps}
                      className="inline-flex items-center gap-1.5 text-[10px] font-black uppercase tracking-wider bg-[#F2C777] text-[#0D0D0D] px-3 py-2 rounded-lg hover:bg-[#F2C894] disabled:opacity-50 transition-colors"
                    >
                      <span className="material-symbols-outlined text-sm">my_location</span>
                      {locatingGps
                        ? "Obteniendo ubicación..."
                        : ubicacionCoords
                          ? "Actualizar ubicación"
                          : "Obtener mi ubicación"}
                    </button>
                  </div>

                  {gpsError && (
                    <p className="text-xs text-red-400 font-bold">{gpsError}</p>
                  )}

                  {ubicacionCoords && (
                    <div className="bg-green-500/10 border border-green-500/30 p-3 rounded-xl flex flex-wrap items-center justify-between gap-2">
                      <div className="flex items-center gap-2 text-xs text-green-400 font-bold">
                        <span className="material-symbols-outlined text-base">check_circle</span>
                        <span>
                          Ubicación capturada ({ubicacionCoords.lat}, {ubicacionCoords.lng})
                        </span>
                      </div>
                      <a
                        href={`https://www.google.com/maps?q=${ubicacionCoords.lat},${ubicacionCoords.lng}`}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="text-[10px] font-black uppercase tracking-wider text-[#F2C777] underline"
                      >
                        Ver en Google Maps
                      </a>
                    </div>
                  )}

                  <div className="space-y-1">
                    <label className="text-[10px] font-bold uppercase text-white/60">
                      Referencias adicionales (opcional)
                    </label>
                    <input
                      type="text"
                      placeholder="Casa color blanca, portón negro, tocar timbre..."
                      value={referencias}
                      onChange={(e) => setReferencias(e.target.value)}
                      className="w-full bg-[#1C1C1C] border border-white/10 rounded-xl px-4 py-3 text-xs text-white focus:outline-none focus:border-[#F2C777]"
                    />
                  </div>
                </div>
              )}
            </div>
          )}

          <div className="space-y-4 bg-white/5 p-4 rounded-2xl border border-white/5">
            <h3 className="text-xs font-black uppercase tracking-wider text-[#F2C777]">
              {tipoEntrega === "domicilio" ? "3." : "2."} Método de Pago
            </h3>
            <div className="grid grid-cols-3 gap-3">
              <button
                type="button"
                onClick={() => setMetodoPago("efectivo")}
                className={`p-3 rounded-xl border text-center transition-all ${
                  metodoPago === "efectivo"
                    ? "bg-[#D96725]/20 border-[#D96725] text-white"
                    : "bg-[#1C1C1C] border-white/5 text-white/60 hover:bg-white/10"
                }`}
              >
                <span className="material-symbols-outlined text-xl block mb-1 text-[#F2C777]">payments</span>
                <span className="text-xs font-black uppercase">Efectivo</span>
              </button>

              <button
                type="button"
                onClick={() => setMetodoPago("transferencia")}
                className={`p-3 rounded-xl border text-center transition-all ${
                  metodoPago === "transferencia"
                    ? "bg-[#D96725]/20 border-[#D96725] text-white"
                    : "bg-[#1C1C1C] border-white/5 text-white/60 hover:bg-white/10"
                }`}
              >
                <span className="material-symbols-outlined text-xl block mb-1 text-[#F2C777]">account_balance</span>
                <span className="text-xs font-black uppercase">SPEI</span>
              </button>

              <button
                type="button"
                onClick={() => setMetodoPago("terminal")}
                className={`p-3 rounded-xl border text-center transition-all ${
                  metodoPago === "terminal"
                    ? "bg-[#D96725]/20 border-[#D96725] text-white"
                    : "bg-[#1C1C1C] border-white/5 text-white/60 hover:bg-white/10"
                }`}
              >
                <span className="material-symbols-outlined text-xl block mb-1 text-[#F2C777]">credit_card</span>
                <span className="text-xs font-black uppercase">Terminal</span>
              </button>
            </div>

            {metodoPago === "efectivo" && (
              <div className="space-y-2 pt-2">
                <label className="text-[10px] font-bold uppercase text-white/60">
                  ¿Con cuánto pagarás? (opcional, para llevar tu cambio)
                </label>
                <input
                  type="number"
                  step="0.01"
                  min={0}
                  placeholder="Ej. 500 (déjalo vacío si pagas exacto)"
                  value={pagoCon}
                  onChange={(e) => setPagoCon(e.target.value)}
                  className="w-full bg-[#1C1C1C] border border-white/10 rounded-xl px-4 py-3 text-xs text-white focus:outline-none focus:border-[#F2C777]"
                />
                {pagoCon !== "" && Number(pagoCon) >= total && (
                  <p className="text-xs text-green-400 font-bold">
                    Cambio a entregar: ${cambioEfectivo.toFixed(2)} MXN
                  </p>
                )}
              </div>
            )}

            {metodoPago === "transferencia" && (
              <div className="bg-[#141414] border border-white/10 p-4 rounded-xl flex items-start gap-3">
                <span className="material-symbols-outlined text-xl text-[#F2C777] shrink-0">support_agent</span>
                <p className="text-xs text-white/80 leading-relaxed">
                  Para poder pagar mediante transferencia, nuestro personal se comunicará contigo para recolectar la información y poder realizar el pago mediante transferencia.
                </p>
              </div>
            )}

            {metodoPago === "terminal" && (
              <p className="text-xs text-white/60 bg-[#141414] p-3 rounded-xl">
                {tipoEntrega === "domicilio"
                  ? "El repartidor llevará terminal física bancaria a tu domicilio (tarjeta débito/crédito)."
                  : "Pagarás con terminal física en mostrador al recoger tu pedido."}
              </p>
            )}
          </div>

          <div className="space-y-1">
            <label className="text-[10px] font-bold uppercase text-white/60">Notas generales del pedido (opcional)</label>
            <textarea
              rows={2}
              placeholder="Instrucciones adicionales para el restaurante..."
              value={notas}
              onChange={(e) => setNotas(e.target.value)}
              className="w-full bg-[#1C1C1C] border border-white/10 rounded-xl px-4 py-3 text-xs text-white focus:outline-none focus:border-[#F2C777]"
            />
          </div>

          <div className="bg-[#141414] border border-white/5 p-4 rounded-2xl space-y-2">
            <div className="flex justify-between text-xs text-white/60">
              <span>Subtotal platillos:</span>
              <span>${subtotal.toFixed(2)} MXN</span>
            </div>
            {tipoEntrega === "domicilio" && (
              <div className="flex justify-between text-xs text-white/60">
                <span>Costo de envío ({selectedZone?.nombre || "Selecciona zona"}):</span>
                <span>${costoEnvio.toFixed(2)} MXN</span>
              </div>
            )}
            <div className="flex justify-between text-sm font-black text-white pt-2 border-t border-white/5">
              <span>Total a Pagar:</span>
              <span className="text-[#F2C777]">${total.toFixed(2)} MXN</span>
            </div>
            {session?.user && (
              <div className="flex justify-between text-xs text-green-400 font-bold pt-1">
                <span>Puntos POP estimados al entregar:</span>
                <span>+{pointsEstimated} pts</span>
              </div>
            )}
          </div>

          {errorMsg && !(pedidosCerrados && errorMsg === mensajeCerrado) && (
            <div
              ref={errorRef}
              role="alert"
              className="bg-red-500/10 border border-red-500/30 p-4 rounded-2xl text-red-400 text-xs font-bold"
            >
              {errorMsg}
            </div>
          )}

          {pedidosCerrados && (
            <p role="status" className="text-center text-xs font-bold text-[#F2C777]">
              {mensajeCerrado}
            </p>
          )}

          <button
            type="submit"
            disabled={loading || pedidosCerrados || (tipoEntrega === "domicilio" && !isMinimoValid)}
            className="w-full bg-[#D96725] hover:bg-[#F2C777] hover:text-[#0D0D0D] disabled:opacity-50 text-white font-black uppercase tracking-widest text-xs py-4 rounded-2xl transition-all shadow-[0_4px_25px_rgba(217,103,37,0.4)] flex items-center justify-center gap-2"
          >
            {loading ? (
              <span>Procesando Pedido...</span>
            ) : pedidosCerrados ? (
              <>
                <span>Pedidos cerrados</span>
                <span className="material-symbols-outlined text-base">schedule</span>
              </>
            ) : (
              <>
                <span>Confirmar y Enviar Pedido</span>
                <span className="material-symbols-outlined text-base">check_circle</span>
              </>
            )}
          </button>
        </form>
        </div>
      </div>
    </div>
  );
}
