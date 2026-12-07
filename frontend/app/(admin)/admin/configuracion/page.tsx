"use client";

import { useState, useEffect } from "react";
import { fetchWithAuth } from "@/lib/api";
import { getAuthSession } from "@/lib/auth-session";
import { TwoFactorSection } from "@/components/ui/TwoFactorSection";
import { ImageUpload } from "@/components/ui/ImageUpload";
import {
  DEFAULT_HOME_MENU_CARDS,
  HomeMenuCard,
  MAX_HOME_MENU_CARDS,
} from "@/lib/home-menu-categories";

interface ShippingZone {
  id: string;
  nombre: string;
  descripcion: string;
  badge_tone?: string;
  minimo_pedido: number;
  costo_envio: number;
  activa: boolean;
}

interface DaySchedule {
  day_of_week: number;
  nombre: string;
  abierto: boolean;
  apertura: string;
  cierre: string;
}

interface AdminConfigResponse {
  general?: Record<string, string>;
  notificaciones?: Record<string, string>;
  apariencia?: Record<string, string>;
  seguridad?: Record<string, string>;
  pedidos?: Record<string, any>;
  home_menu?: { cards?: HomeMenuCard[] };
}

const DEFAULT_SCHEDULES: DaySchedule[] = [
  { day_of_week: 1, nombre: "Lunes", abierto: true, apertura: "14:00", cierre: "21:30" },
  { day_of_week: 2, nombre: "Martes", abierto: false, apertura: "14:00", cierre: "21:30" },
  { day_of_week: 3, nombre: "Miércoles", abierto: true, apertura: "14:00", cierre: "21:30" },
  { day_of_week: 4, nombre: "Jueves", abierto: true, apertura: "14:00", cierre: "21:30" },
  { day_of_week: 5, nombre: "Viernes", abierto: true, apertura: "14:00", cierre: "22:00" },
  { day_of_week: 6, nombre: "Sábado", abierto: true, apertura: "14:00", cierre: "22:00" },
  { day_of_week: 0, nombre: "Domingo", abierto: true, apertura: "14:00", cierre: "21:00" },
];

export default function AdminConfiguracionPage() {
  const [activeTab, setActiveTab] = useState<"general" | "pedidos" | "home_menu" | "notificaciones" | "apariencia" | "seguridad">("general");
  const [settings, setSettings] = useState<Record<string, Record<string, string>>>({
    general: {},
    pedidos: {},
    notificaciones: {},
    apariencia: {},
    seguridad: {},
  });
  const [homeMenuCards, setHomeMenuCards] = useState<HomeMenuCard[]>(DEFAULT_HOME_MENU_CARDS);
  const [shippingZones, setShippingZones] = useState<ShippingZone[]>([]);
  const [schedules, setSchedules] = useState<DaySchedule[]>(DEFAULT_SCHEDULES);

  const [saving, setSaving] = useState(false);
  const [message, setMessage] = useState("");

  useEffect(() => {
    const session = getAuthSession();
    if (!session) return;
    fetchWithAuth<AdminConfigResponse>("/admin/configuracion", session.token)
      .then((data) => {
        setSettings({
          general: { nombre: "POP Perote", telefono: "282-825-32-43", email: "contacto@popgastropub.com", direccion: "Justo Sierra No. 11, Col. Amado Nervo, Perote, Veracruz", timezone: "America/Mexico_City", idioma: "es", ...data.general },
          pedidos: {
            recepcion_activa: String(data.pedidos?.recepcion_activa ?? "true"),
            captura_personal: String(data.pedidos?.captura_personal ?? "false"),
            cobro_oficina: String(data.pedidos?.cobro_oficina ?? "false"),
            atribucion_bebidas: String(data.pedidos?.atribucion_bebidas ?? "false"),
            comandas_auto: String(data.pedidos?.comandas_auto ?? "false"),
            mensaje_pausa: String(data.pedidos?.mensaje_pausa ?? "Por alta demanda en cocina hemos pausado temporalmente los pedidos en línea."),
            tiempo_estimado_domicilio_min: String(data.pedidos?.tiempo_estimado_domicilio_min ?? "40"),
            tiempo_estimado_recoger_min: String(data.pedidos?.tiempo_estimado_recoger_min ?? "20"),
            ancho_ticket_mm: String(data.pedidos?.ancho_ticket_mm ?? "58"),
            auto_imprimir_confirmar: String(data.pedidos?.auto_imprimir_confirmar ?? "true"),
            mostrar_enlace_foodbooking: String(data.pedidos?.mostrar_enlace_foodbooking ?? "true"),
            foodbooking_url: String(data.pedidos?.foodbooking_url ?? ""),
            banco_nombre: String(data.pedidos?.banco_nombre ?? "Transferencia SPEI"),
            banco_beneficiario: String(data.pedidos?.banco_beneficiario ?? "POP Perote"),
            banco_clabe: String(data.pedidos?.banco_clabe ?? ""),
            banco_cuenta: String(data.pedidos?.banco_cuenta ?? ""),
            banco_instrucciones: String(data.pedidos?.banco_instrucciones ?? ""),
            whatsapp_pedidos: String(data.pedidos?.whatsapp_pedidos ?? "522828253243"),
          },
          notificaciones: { nuevos_registros: "true", pedidos_facturacion: "true", promos_expirar: "true", ranking_meseros: "false", canjes_puntos: "true", stock_bajo: "true", resenas_google: "false", ...data.notificaciones },
          apariencia: { tema: "dark", densidad: "Normal", sidebar_colapsada: "false", ...data.apariencia },
          seguridad: { two_factor: "false", session_timeout: "60", ...data.seguridad },
        });

        if (Array.isArray(data.home_menu?.cards)) {
          setHomeMenuCards(data.home_menu.cards);
        }

        const rawZones = data.pedidos?.zonas_envio;
        if (Array.isArray(rawZones)) {
          setShippingZones(rawZones);
        } else if (typeof rawZones === "string") {
          try {
            setShippingZones(JSON.parse(rawZones));
          } catch {}
        }

        const rawHorarios = data.pedidos?.horarios;
        if (Array.isArray(rawHorarios)) {
          setSchedules(rawHorarios);
        } else if (typeof rawHorarios === "string") {
          try {
            setSchedules(JSON.parse(rawHorarios));
          } catch {}
        }
      }).catch(() => {});
  }, []);

  const updateField = (group: string, key: string, value: string) => {
    setSettings((prev) => ({ ...prev, [group]: { ...prev[group], [key]: value } }));
  };

  const addShippingZone = () => {
    setShippingZones([
      ...shippingZones,
      {
        id: `z_${Date.now()}`,
        nombre: "Nueva Zona",
        descripcion: "Descripción de cobertura",
        badge_tone: "gold",
        minimo_pedido: 150,
        costo_envio: 0,
        activa: true,
      },
    ]);
  };

  const updateShippingZone = (id: string, patch: Partial<ShippingZone>) => {
    setShippingZones(shippingZones.map((z) => (z.id === id ? { ...z, ...patch } : z)));
  };

  const removeShippingZone = (id: string) => {
    setShippingZones(shippingZones.filter((z) => z.id !== id));
  };

  const saveGroup = async (group: string) => {
    const session = getAuthSession();
    if (!session) return;
    setSaving(true);
    setMessage("");
    try {
      const payloadData = {
        ...settings[group],
        ...(group === "pedidos"
          ? {
              zonas_envio: JSON.stringify(shippingZones),
              horarios: JSON.stringify(schedules),
            }
          : {}),
      };

      await fetchWithAuth("/admin/configuracion", session.token, {
        method: "PUT",
        body: JSON.stringify({ group, data: payloadData }),
      });
      setMessage("Configuración guardada exitosamente");
      setTimeout(() => setMessage(""), 3000);
    } catch {
      setMessage("Error al guardar configuración");
    } finally {
      setSaving(false);
    }
  };

  const saveHomeMenuCards = async () => {
    const session = getAuthSession();
    if (!session) return;
    setSaving(true);
    setMessage("");
    try {
      const res = await fetchWithAuth<{ message: string; cards?: HomeMenuCard[] }>("/admin/configuracion", session.token, {
        method: "PUT",
        body: JSON.stringify({ group: "home_menu", data: { cards: homeMenuCards } }),
      });
      if (Array.isArray(res.cards)) setHomeMenuCards(res.cards);
      setMessage("Tarjetas de inicio guardadas");
      setTimeout(() => setMessage(""), 3000);
    } catch {
      setMessage("Error al guardar tarjetas");
    } finally {
      setSaving(false);
    }
  };

  const tabs = [
    { id: "general" as const, label: "General", icon: "tune" },
    { id: "pedidos" as const, label: "Pedidos y Envíos", icon: "point_of_sale" },
    { id: "home_menu" as const, label: "Inicio (Menú)", icon: "photo_library" },
    { id: "notificaciones" as const, label: "Notificaciones", icon: "notifications" },
    { id: "apariencia" as const, label: "Apariencia", icon: "palette" },
    { id: "seguridad" as const, label: "Seguridad", icon: "security" },
  ];

  return (
    <main className="pt-24 lg:pt-20 p-4 lg:p-10 min-h-screen bg-pop-black">
      <header className="mb-8 lg:mb-10">
        <h1 className="text-4xl lg:text-5xl font-black tracking-tighter text-white font-epilogue uppercase flex items-center gap-3">
          <span className="material-symbols-outlined text-pop-gold text-5xl">settings</span>Configuración
        </h1>
        <p className="text-gray-400 mt-2 text-base lg:text-lg font-manrope">Ajustes generales, pedidos, zonas y seguridad</p>
      </header>

      {message && (
        <div className={`mb-6 p-4 rounded-xl text-sm font-bold ${message.includes("Error") ? "bg-red-500/10 text-red-400" : "bg-green-500/10 text-green-400"}`}>
          {message}
        </div>
      )}

      <section className="flex overflow-x-auto gap-2 mb-8 pb-2 -mx-4 px-4 lg:mx-0 lg:px-0 lg:gap-0 lg:bg-pop-cardGreen lg:rounded-xl lg:p-1.5 lg:border lg:border-white/5 lg:w-fit">
        {tabs.map((tab) => (
          <button
            key={tab.id}
            onClick={() => setActiveTab(tab.id)}
            className={`flex items-center gap-2 px-5 py-3 text-sm font-bold uppercase tracking-wider rounded-lg whitespace-nowrap transition-all ${
              activeTab === tab.id ? "bg-pop-gold text-pop-black" : "bg-pop-cardGreen lg:bg-transparent text-gray-400 hover:text-white hover:bg-white/5"
            }`}
          >
            <span className="material-symbols-outlined text-lg">{tab.icon}</span>
            {tab.label}
          </button>
        ))}
      </section>

      {activeTab === "general" && (
        <section className="space-y-8">
          <div className="bg-pop-cardGreen rounded-xl border border-white/5 overflow-hidden">
            <div className="p-6 border-b border-white/5">
              <h2 className="text-xl font-black uppercase font-epilogue tracking-tighter text-white flex items-center gap-3">
                <span className="material-symbols-outlined text-pop-gold">tune</span>Configuración General
              </h2>
            </div>
            <div className="p-6 space-y-6">
              <div>
                <label className="text-[10px] uppercase font-bold text-gray-500 block mb-2">Nombre del Restaurante</label>
                <input
                  type="text"
                  value={settings.general?.nombre || ""}
                  onChange={(e) => updateField("general", "nombre", e.target.value)}
                  className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-4 py-3 text-sm text-white focus:outline-none focus:border-pop-gold/50"
                />
              </div>
              <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                  <label className="text-[10px] uppercase font-bold text-gray-500 block mb-2">Teléfono</label>
                  <input
                    type="tel"
                    value={settings.general?.telefono || ""}
                    onChange={(e) => updateField("general", "telefono", e.target.value)}
                    className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-4 py-3 text-sm text-white focus:outline-none focus:border-pop-gold/50"
                  />
                </div>
                <div>
                  <label className="text-[10px] uppercase font-bold text-gray-500 block mb-2">Email de Contacto</label>
                  <input
                    type="email"
                    value={settings.general?.email || ""}
                    onChange={(e) => updateField("general", "email", e.target.value)}
                    className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-4 py-3 text-sm text-white focus:outline-none focus:border-pop-gold/50"
                  />
                </div>
              </div>
              <div>
                <label className="text-[10px] uppercase font-bold text-gray-500 block mb-2">Dirección</label>
                <input
                  type="text"
                  value={settings.general?.direccion || ""}
                  onChange={(e) => updateField("general", "direccion", e.target.value)}
                  className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-4 py-3 text-sm text-white focus:outline-none focus:border-pop-gold/50"
                />
              </div>
            </div>
          </div>

          <div className="flex justify-end">
            <button
              onClick={() => saveGroup("general")}
              disabled={saving}
              className="px-8 py-3 text-sm font-semibold text-pop-black bg-pop-gold rounded-lg hover:bg-pop-light-gold transition-all flex items-center gap-2 disabled:opacity-50"
            >
              <span className="material-symbols-outlined text-lg">save</span>
              {saving ? "Guardando..." : "Guardar General"}
            </button>
          </div>
        </section>
      )}

      {/* PEDIDOS Y ENVÍOS TAB */}
      {activeTab === "pedidos" && (
        <section className="space-y-8">
          <div className="bg-pop-cardGreen rounded-xl border border-white/5 overflow-hidden">
            <div className="p-6 border-b border-white/5">
              <h2 className="text-xl font-black uppercase font-epilogue tracking-tighter text-white flex items-center gap-3">
                <span className="material-symbols-outlined text-pop-gold">point_of_sale</span>
                Control de Recepción y Envíos
              </h2>
            </div>
            <div className="p-6 space-y-6">
              <div className="flex items-center justify-between p-5 bg-black/20 rounded-xl border border-white/5">
                <div>
                  <h4 className="text-white font-bold text-sm">Recepción Activa de Pedidos</h4>
                  <p className="text-xs text-gray-400 mt-0.5">Permite a los clientes enviar nuevos pedidos desde la web/app</p>
                </div>
                <input
                  type="checkbox"
                  checked={settings.pedidos?.recepcion_activa === "true"}
                  onChange={(e) => updateField("pedidos", "recepcion_activa", e.target.checked ? "true" : "false")}
                  className="w-6 h-6 accent-pop-gold cursor-pointer"
                />
              </div>

              <div className="flex items-center justify-between p-5 bg-black/20 rounded-xl border border-white/5">
                <div>
                  <h4 className="text-white font-bold text-sm">Captura de Pedidos por Personal</h4>
                  <p className="text-xs text-gray-400 mt-0.5">Permite a oficina y meseros registrar pedidos de mesa, mostrador y otros canales</p>
                </div>
                <input
                  type="checkbox"
                  aria-label="Captura de pedidos por personal"
                  checked={settings.pedidos?.captura_personal === "true"}
                  onChange={(e) => updateField("pedidos", "captura_personal", e.target.checked ? "true" : "false")}
                  className="w-6 h-6 accent-pop-gold cursor-pointer"
                />
              </div>

              <div className="flex items-center justify-between p-5 bg-black/20 rounded-xl border border-white/5">
                <div>
                  <h4 className="text-white font-bold text-sm">Cobro desde Oficina</h4>
                  <p className="text-xs text-gray-400 mt-0.5">Oficina registra los pagos (efectivo, terminal, transferencia, mixtos). Entregar un pedido deja de marcarlo como pagado y los puntos del cliente se acreditan al cobrar</p>
                </div>
                <input
                  type="checkbox"
                  aria-label="Cobro desde oficina"
                  checked={settings.pedidos?.cobro_oficina === "true"}
                  onChange={(e) => updateField("pedidos", "cobro_oficina", e.target.checked ? "true" : "false")}
                  className="w-6 h-6 accent-pop-gold cursor-pointer"
                />
              </div>

              <div className="flex items-center justify-between p-5 bg-black/20 rounded-xl border border-white/5">
                <div>
                  <h4 className="text-white font-bold text-sm">Ranking automático de bebidas</h4>
                  <p className="text-xs text-gray-400 mt-0.5">Al cobrar un pedido, las bebidas con mesero asignado crean ventas pendientes en Ventas Bar Stars para que las apruebes. No registres a mano lo vendido en pedidos POP</p>
                </div>
                <input
                  type="checkbox"
                  aria-label="Ranking automático de bebidas"
                  checked={settings.pedidos?.atribucion_bebidas === "true"}
                  onChange={(e) => updateField("pedidos", "atribucion_bebidas", e.target.checked ? "true" : "false")}
                  className="w-6 h-6 accent-pop-gold cursor-pointer"
                />
              </div>

              <div className="flex items-center justify-between p-5 bg-black/20 rounded-xl border border-white/5">
                <div>
                  <h4 className="text-white font-bold text-sm">Impresión automática de comandas</h4>
                  <p className="text-xs text-gray-400 mt-0.5">El tablero de Oficina (Pedidos), abierto con --kiosk-printing, imprime solo las comandas de cocina y barra de cada pedido aceptado</p>
                </div>
                <input
                  type="checkbox"
                  aria-label="Impresión automática de comandas"
                  checked={settings.pedidos?.comandas_auto === "true"}
                  onChange={(e) => updateField("pedidos", "comandas_auto", e.target.checked ? "true" : "false")}
                  className="w-6 h-6 accent-pop-gold cursor-pointer"
                />
              </div>

              <div>
                <label className="text-[10px] uppercase font-bold text-gray-500 block mb-2">Mensaje de Pausa (cuando está desactivada)</label>
                <textarea
                  rows={2}
                  value={settings.pedidos?.mensaje_pausa || ""}
                  onChange={(e) => updateField("pedidos", "mensaje_pausa", e.target.value)}
                  className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-4 py-3 text-sm text-white focus:outline-none focus:border-pop-gold/50 resize-none"
                />
              </div>

              <div className="grid grid-cols-1 md:grid-cols-4 gap-6">
                <div>
                  <label className="text-[10px] uppercase font-bold text-gray-500 block mb-2">Est. Domicilio (min)</label>
                  <input
                    type="number"
                    value={settings.pedidos?.tiempo_estimado_domicilio_min || "40"}
                    onChange={(e) => updateField("pedidos", "tiempo_estimado_domicilio_min", e.target.value)}
                    className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-4 py-3 text-sm text-white focus:outline-none focus:border-pop-gold/50 font-mono"
                  />
                </div>
                <div>
                  <label className="text-[10px] uppercase font-bold text-gray-500 block mb-2">Est. Recoger (min)</label>
                  <input
                    type="number"
                    value={settings.pedidos?.tiempo_estimado_recoger_min || "20"}
                    onChange={(e) => updateField("pedidos", "tiempo_estimado_recoger_min", e.target.value)}
                    className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-4 py-3 text-sm text-white focus:outline-none focus:border-pop-gold/50 font-mono"
                  />
                </div>
                <div>
                  <label className="text-[10px] uppercase font-bold text-gray-500 block mb-2">Ancho de Ticket Térmico</label>
                  <select
                    value={settings.pedidos?.ancho_ticket_mm || "58"}
                    onChange={(e) => updateField("pedidos", "ancho_ticket_mm", e.target.value)}
                    className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-4 py-3 text-sm text-white focus:outline-none focus:border-pop-gold/50"
                  >
                    <option value="58">58 mm (POS-5890U)</option>
                    <option value="80">80 mm (Estándar)</option>
                  </select>
                </div>
                <div className="flex items-center justify-between pt-6">
                  <div>
                    <h4 className="text-white font-bold text-xs uppercase">Auto-imprimir al confirmar</h4>
                  </div>
                  <input
                    type="checkbox"
                    checked={settings.pedidos?.auto_imprimir_confirmar === "true"}
                    onChange={(e) => updateField("pedidos", "auto_imprimir_confirmar", e.target.checked ? "true" : "false")}
                    className="w-5 h-5 accent-pop-gold"
                  />
                </div>
              </div>

              {/* FoodBooking integration */}
              <div className="pt-4 border-t border-white/5 space-y-4">
                <div className="flex items-center justify-between">
                  <h3 className="text-white font-bold text-sm uppercase tracking-wider">Enlace Secundario FoodBooking</h3>
                  <label className="flex items-center gap-2 cursor-pointer text-xs">
                    <input
                      type="checkbox"
                      checked={settings.pedidos?.mostrar_enlace_foodbooking === "true"}
                      onChange={(e) => updateField("pedidos", "mostrar_enlace_foodbooking", e.target.checked ? "true" : "false")}
                      className="w-4 h-4 accent-pop-gold"
                    />
                    <span>Mostrar enlace temporal</span>
                  </label>
                </div>
                <div>
                  <label className="text-[10px] uppercase font-bold text-gray-500 block mb-2">URL FoodBooking (Widget / Menú Completo)</label>
                  <input
                    type="text"
                    value={settings.pedidos?.foodbooking_url || ""}
                    onChange={(e) => updateField("pedidos", "foodbooking_url", e.target.value)}
                    className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-4 py-3 text-sm text-white focus:outline-none focus:border-pop-gold/50"
                  />
                </div>
              </div>

              {/* SPEI bank details */}
              <div className="pt-4 border-t border-white/5 space-y-4">
                <h3 className="text-white font-bold text-sm uppercase tracking-wider">Datos Bancarios SPEI y WhatsApp</h3>
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div>
                    <label className="text-[10px] uppercase font-bold text-gray-500 block mb-1">Banco</label>
                    <input
                      type="text"
                      value={settings.pedidos?.banco_nombre || ""}
                      onChange={(e) => updateField("pedidos", "banco_nombre", e.target.value)}
                      className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-3.5 py-2.5 text-sm text-white"
                    />
                  </div>
                  <div>
                    <label className="text-[10px] uppercase font-bold text-gray-500 block mb-1">Beneficiario</label>
                    <input
                      type="text"
                      value={settings.pedidos?.banco_beneficiario || ""}
                      onChange={(e) => updateField("pedidos", "banco_beneficiario", e.target.value)}
                      className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-3.5 py-2.5 text-sm text-white"
                    />
                  </div>
                  <div>
                    <label className="text-[10px] uppercase font-bold text-gray-500 block mb-1">CLABE Interbancaria (18 dígitos)</label>
                    <input
                      type="text"
                      value={settings.pedidos?.banco_clabe || ""}
                      onChange={(e) => updateField("pedidos", "banco_clabe", e.target.value)}
                      className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-3.5 py-2.5 text-sm text-white font-mono"
                    />
                  </div>
                  <div>
                    <label className="text-[10px] uppercase font-bold text-gray-500 block mb-1">Número de Cuenta</label>
                    <input
                      type="text"
                      value={settings.pedidos?.banco_cuenta || ""}
                      onChange={(e) => updateField("pedidos", "banco_cuenta", e.target.value)}
                      className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-3.5 py-2.5 text-sm text-white font-mono"
                    />
                  </div>
                </div>
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div>
                    <label className="text-[10px] uppercase font-bold text-gray-500 block mb-1">WhatsApp para Comprobantes</label>
                    <input
                      type="text"
                      value={settings.pedidos?.whatsapp_pedidos || ""}
                      onChange={(e) => updateField("pedidos", "whatsapp_pedidos", e.target.value)}
                      className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-3.5 py-2.5 text-sm text-white"
                    />
                  </div>
                  <div>
                    <label className="text-[10px] uppercase font-bold text-gray-500 block mb-1">Instrucciones SPEI</label>
                    <input
                      type="text"
                      value={settings.pedidos?.banco_instrucciones || ""}
                      onChange={(e) => updateField("pedidos", "banco_instrucciones", e.target.value)}
                      className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-3.5 py-2.5 text-sm text-white"
                    />
                  </div>
                </div>
              </div>

              {/* ZONAS DE ENVÍO EDITOR VISUAL */}
              <div className="pt-4 border-t border-white/5 space-y-4">
                <div className="flex justify-between items-center">
                  <h3 className="text-white font-bold text-sm uppercase tracking-wider">Editor Visual de Zonas de Envío</h3>
                  <button
                    type="button"
                    onClick={addShippingZone}
                    className="px-4 py-2 bg-pop-gold text-pop-black font-black uppercase text-[10px] tracking-widest rounded-lg hover:bg-pop-light-gold"
                  >
                    + Agregar Zona
                  </button>
                </div>
                <div className="space-y-3">
                  {shippingZones.map((zone) => (
                    <div key={zone.id} className="bg-pop-black/60 p-4 rounded-xl border border-white/10 flex flex-col md:flex-row gap-4 items-center">
                      <div className="flex-1 w-full space-y-2">
                        <input
                          type="text"
                          placeholder="Nombre de la Zona"
                          value={zone.nombre}
                          onChange={(e) => updateShippingZone(zone.id, { nombre: e.target.value })}
                          className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-3 py-2 text-xs text-white"
                        />
                        <input
                          type="text"
                          placeholder="Descripción (Colonias / Cobertura)"
                          value={zone.descripcion}
                          onChange={(e) => updateShippingZone(zone.id, { descripcion: e.target.value })}
                          className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-3 py-2 text-xs text-gray-300"
                        />
                      </div>
                      <div className="flex items-center gap-3 w-full md:w-auto">
                        <div>
                          <label className="text-[8px] uppercase font-bold text-gray-500 block">Mínimo ($)</label>
                          <input
                            type="number"
                            value={zone.minimo_pedido}
                            onChange={(e) => updateShippingZone(zone.id, { minimo_pedido: Number(e.target.value) })}
                            className="w-24 bg-gray-800/50 border border-white/10 rounded-lg px-3 py-2 text-xs text-white font-mono"
                          />
                        </div>
                        <div>
                          <label className="text-[8px] uppercase font-bold text-gray-500 block">Costo ($)</label>
                          <input
                            type="number"
                            value={zone.costo_envio}
                            onChange={(e) => updateShippingZone(zone.id, { costo_envio: Number(e.target.value) })}
                            className="w-24 bg-gray-800/50 border border-white/10 rounded-lg px-3 py-2 text-xs text-white font-mono"
                          />
                        </div>
                        <label className="flex items-center gap-1.5 text-xs cursor-pointer pt-4">
                          <input
                            type="checkbox"
                            checked={zone.activa}
                            onChange={(e) => updateShippingZone(zone.id, { activa: e.target.checked })}
                            className="w-4 h-4 accent-pop-gold"
                          />
                          <span>Activa</span>
                        </label>
                        <button
                          type="button"
                          onClick={() => removeShippingZone(zone.id)}
                          className="text-red-400 hover:text-red-300 p-2 mt-4"
                        >
                          <span className="material-symbols-outlined text-base">delete</span>
                        </button>
                      </div>
                    </div>
                  ))}
                </div>
              </div>

              {/* HORARIOS POR DÍA DE LA SEMANA */}
              <div className="pt-4 border-t border-white/5 space-y-4">
                <h3 className="text-white font-bold text-sm uppercase tracking-wider">Editor de Horarios por Día</h3>
                <div className="space-y-2">
                  {schedules.map((sch) => (
                    <div key={sch.day_of_week} className="bg-pop-black/40 p-3 rounded-xl border border-white/5 flex items-center justify-between gap-4">
                      <span className="w-28 text-sm font-bold text-white">{sch.nombre}</span>
                      <label className="flex items-center gap-2 cursor-pointer text-xs">
                        <input
                          type="checkbox"
                          checked={sch.abierto}
                          onChange={(e) =>
                            setSchedules((prev) =>
                              prev.map((d) =>
                                d.day_of_week === sch.day_of_week ? { ...d, abierto: e.target.checked } : d
                              )
                            )
                          }
                          className="w-4 h-4 accent-pop-gold"
                        />
                        <span className={sch.abierto ? "text-green-400 font-bold" : "text-red-400 font-bold"}>
                          {sch.abierto ? "Abierto" : "Cerrado"}
                        </span>
                      </label>
                      {sch.abierto && (
                        <div className="flex items-center gap-2">
                          <input
                            type="text"
                            value={sch.apertura}
                            onChange={(e) =>
                              setSchedules((prev) =>
                                prev.map((d) =>
                                  d.day_of_week === sch.day_of_week ? { ...d, apertura: e.target.value } : d
                                )
                              )
                            }
                            className="w-24 bg-gray-800/50 border border-white/10 rounded-lg px-2 py-1.5 text-xs text-white text-center font-mono"
                          />
                          <span className="text-gray-500">a</span>
                          <input
                            type="text"
                            value={sch.cierre}
                            onChange={(e) =>
                              setSchedules((prev) =>
                                prev.map((d) =>
                                  d.day_of_week === sch.day_of_week ? { ...d, cierre: e.target.value } : d
                                )
                              )
                            }
                            className="w-24 bg-gray-800/50 border border-white/10 rounded-lg px-2 py-1.5 text-xs text-white text-center font-mono"
                          />
                        </div>
                      )}
                    </div>
                  ))}
                </div>
              </div>
            </div>
          </div>

          <div className="flex justify-end">
            <button
              onClick={() => saveGroup("pedidos")}
              disabled={saving}
              className="px-8 py-3 text-sm font-semibold text-pop-black bg-pop-gold rounded-lg hover:bg-pop-light-gold transition-all flex items-center gap-2 disabled:opacity-50"
            >
              <span className="material-symbols-outlined text-lg">save</span>
              {saving ? "Guardando..." : "Guardar Pedidos y Envíos"}
            </button>
          </div>
        </section>
      )}

      {activeTab === "home_menu" && (
        <section className="space-y-8">
          <div className="bg-pop-cardGreen rounded-xl border border-white/5 p-6 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div>
              <h2 className="text-xl font-black uppercase font-epilogue tracking-tighter text-white flex items-center gap-3">
                <span className="material-symbols-outlined text-pop-gold">photo_library</span>
                Tarjetas de &ldquo;Nuestro Menú&rdquo; en Inicio
              </h2>
              <p className="text-xs text-gray-400 mt-1">
                Edita imágenes, títulos, etiquetas y orden de las categorías visibles en la página principal ({homeMenuCards.length}/{MAX_HOME_MENU_CARDS}).
              </p>
            </div>
            <div className="flex flex-wrap gap-3">
              <button
                type="button"
                onClick={() => setHomeMenuCards(DEFAULT_HOME_MENU_CARDS)}
                className="px-4 py-2.5 text-xs font-bold uppercase tracking-wider text-gray-300 border border-white/10 rounded-lg hover:border-pop-gold/50 hover:text-white transition-all flex items-center gap-2"
              >
                <span className="material-symbols-outlined text-base">restart_alt</span>
                Restaurar predeterminadas
              </button>
              <button
                type="button"
                onClick={() => {
                  if (homeMenuCards.length >= MAX_HOME_MENU_CARDS) return;
                  const suffix = `${Date.now().toString(36)}_${Math.random().toString(36).slice(2, 6)}`;
                  setHomeMenuCards((prev) => [
                    ...prev,
                    { id: `cat_${suffix}`, title: "", desc: "", label: null, image: "", active: true },
                  ]);
                }}
                disabled={homeMenuCards.length >= MAX_HOME_MENU_CARDS}
                className="px-4 py-2.5 text-xs font-bold uppercase tracking-wider text-pop-black bg-pop-gold rounded-lg hover:bg-pop-light-gold transition-all flex items-center gap-2 disabled:opacity-40"
              >
                <span className="material-symbols-outlined text-base">add</span>
                Agregar categoría
              </button>
            </div>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
            {homeMenuCards.map((card, idx) => (
              <div key={card.id} className="bg-pop-cardGreen rounded-xl border border-white/5 overflow-hidden flex flex-col">
                <div className="px-5 py-3.5 border-b border-white/5 flex items-center justify-between gap-2">
                  <span className="text-xs font-black uppercase tracking-widest text-pop-gold">#{idx + 1}</span>
                  <div className="flex items-center gap-1.5">
                    <button
                      type="button"
                      onClick={() => {
                        const target = idx - 1;
                        if (target < 0) return;
                        setHomeMenuCards((prev) => {
                          const next = [...prev];
                          const [moved] = next.splice(idx, 1);
                          next.splice(target, 0, moved);
                          return next;
                        });
                      }}
                      disabled={idx === 0}
                      className="p-1.5 rounded-lg text-gray-400 hover:text-white hover:bg-white/5 disabled:opacity-30"
                    >
                      <span className="material-symbols-outlined text-base">arrow_upward</span>
                    </button>
                    <button
                      type="button"
                      onClick={() => {
                        const target = idx + 1;
                        if (target >= homeMenuCards.length) return;
                        setHomeMenuCards((prev) => {
                          const next = [...prev];
                          const [moved] = next.splice(idx, 1);
                          next.splice(target, 0, moved);
                          return next;
                        });
                      }}
                      disabled={idx === homeMenuCards.length - 1}
                      className="p-1.5 rounded-lg text-gray-400 hover:text-white hover:bg-white/5 disabled:opacity-30"
                    >
                      <span className="material-symbols-outlined text-base">arrow_downward</span>
                    </button>
                    <button
                      type="button"
                      onClick={() => setHomeMenuCards((prev) => prev.filter((_, i) => i !== idx))}
                      className="p-1.5 rounded-lg text-red-400 hover:bg-red-500/10"
                    >
                      <span className="material-symbols-outlined text-base">delete</span>
                    </button>
                  </div>
                </div>

                <div className="p-5 space-y-4 flex-1">
                  <div>
                    <label className="text-[10px] uppercase font-bold text-gray-500 block mb-2">Imagen (Vertical 4:5)</label>
                    <ImageUpload
                      value={card.image}
                      onChange={(url) =>
                        setHomeMenuCards((prev) => prev.map((c, i) => (i === idx ? { ...c, image: url } : c)))
                      }
                      folder="home"
                      allowManualUrl={false}
                      previewClassName="aspect-[4/5] max-h-64"
                    />
                  </div>
                  <div>
                    <label className="text-[10px] uppercase font-bold text-gray-500 block mb-1.5">Título *</label>
                    <input
                      type="text"
                      value={card.title}
                      onChange={(e) =>
                        setHomeMenuCards((prev) => prev.map((c, i) => (i === idx ? { ...c, title: e.target.value } : c)))
                      }
                      className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-3.5 py-2.5 text-sm text-white"
                    />
                  </div>
                  <div>
                    <label className="text-[10px] uppercase font-bold text-gray-500 block mb-1.5">Etiqueta destacada</label>
                    <input
                      type="text"
                      value={card.label ?? ""}
                      onChange={(e) =>
                        setHomeMenuCards((prev) =>
                          prev.map((c, i) => (i === idx ? { ...c, label: e.target.value || null } : c))
                        )
                      }
                      className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-3.5 py-2.5 text-sm text-white"
                    />
                  </div>
                  <div>
                    <label className="text-[10px] uppercase font-bold text-gray-500 block mb-1.5">Descripción</label>
                    <textarea
                      rows={2}
                      value={card.desc}
                      onChange={(e) =>
                        setHomeMenuCards((prev) => prev.map((c, i) => (i === idx ? { ...c, desc: e.target.value } : c)))
                      }
                      className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-3.5 py-2 text-sm text-white resize-none"
                    />
                  </div>
                </div>
              </div>
            ))}
          </div>

          <div className="flex justify-end">
            <button
              onClick={saveHomeMenuCards}
              disabled={saving}
              className="px-8 py-3 text-sm font-semibold text-pop-black bg-pop-gold rounded-lg hover:bg-pop-light-gold transition-all flex items-center gap-2 disabled:opacity-50"
            >
              <span className="material-symbols-outlined text-lg">save</span>
              {saving ? "Guardando..." : "Guardar Tarjetas de Inicio"}
            </button>
          </div>
        </section>
      )}

      {activeTab === "notificaciones" && (
        <section className="space-y-8">
          <div className="bg-pop-cardGreen rounded-xl border border-white/5 overflow-hidden">
            <div className="p-6 border-b border-white/5">
              <h2 className="text-xl font-black uppercase font-epilogue tracking-tighter text-white flex items-center gap-3">
                <span className="material-symbols-outlined text-pop-gold">notifications</span>Preferencias de Notificación
              </h2>
            </div>
            <div className="divide-y divide-gray-800/50">
              {[
                { key: "nuevos_registros", title: "Nuevos registros de clientes" },
                { key: "pedidos_facturacion", title: "Pedidos de facturación" },
                { key: "canjes_puntos", title: "Canjes de puntos POP" },
              ].map((n) => (
                <div key={n.key} className="p-6 flex items-center justify-between">
                  <p className="text-sm font-semibold text-white">{n.title}</p>
                  <input
                    type="checkbox"
                    checked={settings.notificaciones?.[n.key] === "true"}
                    onChange={(e) => updateField("notificaciones", n.key, e.target.checked ? "true" : "false")}
                    className="w-5 h-5 accent-pop-gold"
                  />
                </div>
              ))}
            </div>
          </div>
          <div className="flex justify-end">
            <button onClick={() => saveGroup("notificaciones")} disabled={saving} className="px-8 py-3 text-sm font-semibold text-pop-black bg-pop-gold rounded-lg">
              Guardar Notificaciones
            </button>
          </div>
        </section>
      )}

      {activeTab === "apariencia" && (
        <section className="space-y-8">
          <div className="bg-pop-cardGreen rounded-xl border border-white/5 p-6 space-y-6">
            <h2 className="text-xl font-black uppercase font-epilogue tracking-tighter text-white flex items-center gap-3">
              <span className="material-symbols-outlined text-pop-gold">palette</span>Apariencia del Panel
            </h2>
            <div>
              <label className="text-[10px] uppercase font-bold text-gray-500 block mb-2">Tema</label>
              <select
                value={settings.apariencia?.tema || "dark"}
                onChange={(e) => updateField("apariencia", "tema", e.target.value)}
                className="w-full bg-gray-800/50 border border-white/10 rounded-lg px-4 py-3 text-sm text-white"
              >
                <option value="dark">Oscuro</option>
                <option value="light">Claro</option>
              </select>
            </div>
          </div>
          <div className="flex justify-end">
            <button onClick={() => saveGroup("apariencia")} disabled={saving} className="px-8 py-3 text-sm font-semibold text-pop-black bg-pop-gold rounded-lg">
              Guardar Apariencia
            </button>
          </div>
        </section>
      )}

      {activeTab === "seguridad" && (
        <section className="space-y-8">
          <div className="bg-pop-cardGreen rounded-xl border border-white/5 p-6 space-y-6">
            <h2 className="text-xl font-black uppercase font-epilogue tracking-tighter text-white flex items-center gap-3">
              <span className="material-symbols-outlined text-pop-gold">security</span>Seguridad
            </h2>
            <TwoFactorSection />
          </div>
          <div className="flex justify-end">
            <button onClick={() => saveGroup("seguridad")} disabled={saving} className="px-8 py-3 text-sm font-semibold text-pop-black bg-pop-gold rounded-lg">
              Guardar Seguridad
            </button>
          </div>
        </section>
      )}
    </main>
  );
}
