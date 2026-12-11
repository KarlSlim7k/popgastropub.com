"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useState, useRef, useEffect } from "react";
import { useAuth } from "@/lib/auth-provider";
import { CampanaEventos } from "@/components/eventos/EventosEnVivo";

type NavItem = { label: string; href: string; icon: string };
type NavGroup = { id: string; label: string; icon: string; items: NavItem[] };

const dashboardItem: NavItem = {
  label: "Dashboard",
  href: "/admin/dashboard",
  icon: "dashboard",
};

const navGroups: NavGroup[] = [
  {
    id: "operacion",
    label: "Operación",
    icon: "storefront",
    items: [
      { label: "Gestión Pedidos", href: "/admin/pedidos", icon: "point_of_sale" },
      { label: "Reservas", href: "/admin/reservas", icon: "event_seat" },
      { label: "Mesas", href: "/admin/mesas", icon: "table_restaurant" },
    ],
  },
  {
    id: "menu",
    label: "Menú",
    icon: "restaurant_menu",
    items: [
      { label: "Gestión Menú", href: "/admin/gestion-menu", icon: "restaurant_menu" },
      { label: "Tipos Bebida", href: "/admin/tipos-bebida", icon: "local_drink" },
    ],
  },
  {
    id: "marketing",
    label: "Marketing",
    icon: "campaign",
    items: [
      { label: "Marketing y Campañas", href: "/admin/promociones", icon: "campaign" },
      { label: "Newsletter", href: "/admin/newsletter", icon: "mail" },
    ],
  },
  {
    id: "fidelidad",
    label: "Fidelidad",
    icon: "military_tech",
    items: [
      { label: "Puntos POP", href: "/admin/puntos", icon: "military_tech" },
      { label: "Recompensas", href: "/admin/recompensas", icon: "redeem" },
    ],
  },
  {
    id: "bar-stars",
    label: "Bar Stars",
    icon: "star",
    items: [
      { label: "Ranking Staff", href: "/admin/meseros", icon: "star" },
      { label: "Ventas Bar Stars", href: "/admin/ventas-meseros", icon: "fact_check" },
      { label: "Periodos Ranking", href: "/admin/ranking-periodos", icon: "calendar_month" },
    ],
  },
  {
    id: "administracion",
    label: "Administración",
    icon: "admin_panel_settings",
    items: [
      { label: "Usuarios", href: "/admin/usuarios", icon: "group" },
      { label: "Facturación", href: "/admin/facturacion", icon: "receipt_long" },
    ],
  },
];

const isItemActive = (pathname: string, href: string) =>
  pathname === href || pathname.startsWith(href + "/");

interface AdminSidebarProps {
  isOpen: boolean;
  onClose: () => void;
}

export default function AdminSidebar({ isOpen, onClose }: AdminSidebarProps) {
  const pathname = usePathname();
  const { session, logout } = useAuth();
  const [showUserMenu, setShowUserMenu] = useState(false);
  const menuRef = useRef<HTMLDivElement>(null);
  const activeGroupId = navGroups.find((g) =>
    g.items.some((i) => isItemActive(pathname, i.href)),
  )?.id;
  const [openGroups, setOpenGroups] = useState<string[]>(
    activeGroupId ? [activeGroupId] : [],
  );

  // Abre automáticamente el grupo de la ruta activa
  useEffect(() => {
    if (activeGroupId) {
      setOpenGroups((prev) =>
        prev.includes(activeGroupId) ? prev : [...prev, activeGroupId],
      );
    }
  }, [activeGroupId]);

  const toggleGroup = (id: string) =>
    setOpenGroups((prev) =>
      prev.includes(id) ? prev.filter((g) => g !== id) : [...prev, id],
    );

  const userName = session?.user?.name || "Admin User";
  const userInitials = userName
    .split(" ")
    .map((n) => n[0])
    .join("")
    .toUpperCase()
    .slice(0, 2);
  const userEmail = session?.user?.email || "admin@popgastropub.com";

  // Close dropdown on outside click
  useEffect(() => {
    function handleClickOutside(event: MouseEvent) {
      if (menuRef.current && !menuRef.current.contains(event.target as Node)) {
        setShowUserMenu(false);
      }
    }
    if (showUserMenu) {
      document.addEventListener("mousedown", handleClickOutside);
    }
    return () => document.removeEventListener("mousedown", handleClickOutside);
  }, [showUserMenu]);

  const handleLogout = async () => {
    setShowUserMenu(false);
    onClose();
    await logout();
  };

  return (
    <>
      {/* Backdrop for mobile */}
      {isOpen && (
        <div
          className="modal-lock fixed inset-0 bg-black/60 backdrop-blur-sm z-[60] lg:hidden"
          onClick={onClose}
        />
      )}

      <nav
        className={`fixed top-0 left-0 w-64 h-dvh lg:h-full pt-[env(safe-area-inset-top)] pb-[env(safe-area-inset-bottom)] bg-pop-darkGreen border-r border-white/10 z-[70] lg:z-50 flex flex-col transition-transform duration-300 transform ${
          isOpen ? "translate-x-0" : "-translate-x-full lg:translate-x-0"
        }`}
      >
        <div className="p-5 desk:p-8 flex justify-between items-center">
          <Link
            href="/admin/dashboard"
            className="flex flex-col"
            onClick={onClose}
          >
            <span className="text-2xl font-black text-pop-gold font-epilogue tracking-tighter">
              POP PEROTE
            </span>
            <span className="text-[10px] text-pop-orange font-bold uppercase tracking-[0.3em] mt-1">
              CONTROL CENTRAL
            </span>
          </Link>
          <CampanaEventos escritorio />
          <button
            onClick={onClose}
            aria-label="Cerrar menú"
            className="modal-close lg:hidden text-gray-500 hover:text-white"
          >
            <span className="material-symbols-outlined">close</span>
          </button>
        </div>

        <div className="flex-1 min-h-0 px-4 py-4 space-y-1 overflow-y-auto overscroll-contain">
          {(() => {
            const active = isItemActive(pathname, dashboardItem.href);
            return (
              <Link
                href={dashboardItem.href}
                onClick={onClose}
                className={`flex items-center gap-4 px-4 py-3 rounded-lg transition-all duration-300 group ${
                  active
                    ? "bg-pop-gold/10 text-pop-gold"
                    : "text-gray-500 hover:text-white hover:bg-white/5"
                }`}
              >
                <span
                  className={`material-symbols-outlined text-2xl ${
                    active ? "text-pop-gold" : "text-gray-600 group-hover:text-pop-lightGold"
                  }`}
                  style={{ fontVariationSettings: active ? "'FILL' 1" : "'FILL' 0" }}
                >
                  {dashboardItem.icon}
                </span>
                <span className="text-sm font-bold tracking-tight uppercase font-manrope">
                  {dashboardItem.label}
                </span>
              </Link>
            );
          })()}

          {navGroups.map((group) => {
            const open = openGroups.includes(group.id);
            const hasActive = group.id === activeGroupId;
            return (
              <div key={group.id}>
                <button
                  type="button"
                  onClick={() => toggleGroup(group.id)}
                  aria-expanded={open}
                  className={`w-full flex items-center gap-4 px-4 py-3 rounded-lg transition-all duration-200 group ${
                    hasActive
                      ? "text-pop-gold"
                      : "text-gray-500 hover:text-white hover:bg-white/5"
                  }`}
                >
                  <span
                    className="material-symbols-outlined text-2xl"
                    style={{ fontVariationSettings: hasActive ? "'FILL' 1" : "'FILL' 0" }}
                  >
                    {group.icon}
                  </span>
                  <span className="flex-1 text-left text-sm font-bold tracking-tight uppercase font-manrope">
                    {group.label}
                  </span>
                  <span
                    className={`material-symbols-outlined text-lg transition-transform duration-200 ${
                      open ? "rotate-180" : ""
                    }`}
                  >
                    expand_more
                  </span>
                </button>
                {open && (
                  <div className="ml-6 mt-1 mb-2 pl-3 border-l border-white/10 space-y-1">
                    {group.items.map((item) => {
                      const active = isItemActive(pathname, item.href);
                      return (
                        <Link
                          key={item.href}
                          href={item.href}
                          onClick={onClose}
                          className={`flex items-center gap-3 px-3 py-2.5 rounded-lg transition-all duration-200 ${
                            active
                              ? "bg-pop-gold/10 text-pop-gold"
                              : "text-gray-500 hover:text-white hover:bg-white/5"
                          }`}
                        >
                          <span
                            className="material-symbols-outlined text-xl"
                            style={{ fontVariationSettings: active ? "'FILL' 1" : "'FILL' 0" }}
                          >
                            {item.icon}
                          </span>
                          <span className="text-[13px] font-bold tracking-tight uppercase font-manrope">
                            {item.label}
                          </span>
                        </Link>
                      );
                    })}
                  </div>
                )}
              </div>
            );
          })}
        </div>

        {/* User Section with Dropdown */}
        <div
          className="relative bg-pop-black border-t border-white/10"
          ref={menuRef}
        >
          <button
            onClick={() => setShowUserMenu(!showUserMenu)}
            className="w-full p-4 desk:p-6 flex items-center gap-4 hover:bg-white/5 transition-colors text-left"
          >
            <div className="w-10 h-10 rounded-full bg-gradient-to-br from-pop-orange to-pop-gold p-[2px] flex-shrink-0">
              <div className="w-full h-full rounded-full bg-pop-black flex items-center justify-center text-pop-gold font-bold text-xs">
                {userInitials}
              </div>
            </div>
            <div className="flex-1 min-w-0">
              <p className="text-xs font-bold text-white uppercase tracking-wider truncate">
                {userName}
              </p>
              <p className="text-[10px] text-pop-orange font-bold uppercase">
                Master Access
              </p>
            </div>
            <span
              className={`material-symbols-outlined text-gray-500 text-lg transition-transform duration-200 ${
                showUserMenu ? "rotate-180" : ""
              }`}
            >
              expand_more
            </span>
          </button>

          {/* Dropdown Menu */}
          {showUserMenu && (
            <div className="absolute bottom-full left-0 right-0 bg-pop-darkGreen border-t border-white/10 border-b border-white/10 shadow-[0_-10px_40px_rgba(0,0,0,0.5)] animate-in fade-in slide-in-from-bottom-2 duration-200">
              <div className="p-3 space-y-1">
                {/* User Info Header */}
                <div className="px-3 py-2 mb-1 bg-black/30 rounded-lg">
                  <p className="text-xs font-bold text-white">{userName}</p>
                  <p className="text-[10px] text-gray-500 truncate">
                    {userEmail}
                  </p>
                </div>

                {/* Perfil */}
                <Link
                  href="/admin/perfil"
                  onClick={() => {
                    setShowUserMenu(false);
                    onClose();
                  }}
                  className="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm text-gray-300 hover:text-white hover:bg-white/5 transition-all duration-200"
                >
                  <span className="material-symbols-outlined text-lg text-gray-500">
                    person_outline
                  </span>
                  Perfil
                </Link>

                {/* Configuración */}
                <Link
                  href="/admin/configuracion"
                  onClick={() => {
                    setShowUserMenu(false);
                    onClose();
                  }}
                  className="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm text-gray-300 hover:text-white hover:bg-white/5 transition-all duration-200"
                >
                  <span className="material-symbols-outlined text-lg text-gray-500">
                    settings
                  </span>
                  Configuración
                </Link>

                {/* Divider */}
                <div className="border-t border-white/10 my-1" />

                {/* Cerrar Sesión */}
                <button
                  onClick={handleLogout}
                  className="w-full flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm text-error hover:bg-error/10 transition-all duration-200"
                >
                  <span className="material-symbols-outlined text-lg">
                    logout
                  </span>
                  Cerrar Sesión
                </button>
              </div>
            </div>
          )}
        </div>
      </nav>
    </>
  );
}
