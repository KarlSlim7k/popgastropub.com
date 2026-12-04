"use client";

import React, { useState, useEffect, useMemo, useRef } from "react";
import Image from "next/image";
import Link from "next/link";
import { fetchAPI } from "@/lib/api";
import { OrderConfig, Category, Product, CartItem, ActiveOrderRecord, SelectedOption } from "./order-types";
import { getCartItems, saveCartItems, getActiveOrders } from "./cart-storage";
import ProductCustomizeModal from "./ProductCustomizeModal";
import { hasPriceFromOptions, startingPrice } from "./pricing";
import OrderCartDrawer from "./OrderCartDrawer";
import CheckoutModal from "./CheckoutModal";
import { productImageSrc } from "./images";
import CategoryScroller from "./CategoryScroller";
import { Icon } from "@/components/ui/Icon";
import { categoryIcon } from "@/lib/category-icons";

export default function MenuOrderClient() {
  const [config, setConfig] = useState<OrderConfig | null>(null);
  const [categories, setCategories] = useState<Category[]>([]);
  const [products, setProducts] = useState<Product[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  // Filters
  const [selectedCategory, setSelectedCategory] = useState<string>("todos");
  const [searchQuery, setSearchQuery] = useState<string>("");

  // Modals & Drawers
  const [selectedProduct, setSelectedProduct] = useState<Product | null>(null);
  const [isCustomizeOpen, setIsCustomizeOpen] = useState(false);
  const [isCartOpen, setIsCartOpen] = useState(false);
  const [isCheckoutOpen, setIsCheckoutOpen] = useState(false);
  const [isZonesModalOpen, setIsZonesModalOpen] = useState(false);

  // Cart state
  const [cartItems, setCartItems] = useState<CartItem[]>([]);
  const [activeOrders, setActiveOrders] = useState<ActiveOrderRecord[]>([]);

  useEffect(() => {
    setCartItems(getCartItems());
    setActiveOrders(getActiveOrders());

    const handleCartUpdate = () => setCartItems(getCartItems());
    window.addEventListener("pop_cart_updated", handleCartUpdate);

    // Fetch config & catalog
    Promise.all([
      fetchAPI<OrderConfig>("/pedidos/config").catch(() => null),
      fetchAPI<{ categorias: Category[]; productos: Product[] }>("/pedidos/catalogo").catch(() => ({ categorias: [], productos: [] })),
    ])
      .then(([cfg, cat]) => {
        if (cfg) setConfig(cfg);
        if (cat) {
          setCategories(cat.categorias || []);
          setProducts(cat.productos || []);
        }
      })
      .catch((err) => {
        setError(err.message || "Error al cargar el menú");
      })
      .finally(() => setLoading(false));

    return () => {
      window.removeEventListener("pop_cart_updated", handleCartUpdate);
    };
  }, []);

  const normalizeCategoryKey = (value: string) =>
    value
      .normalize("NFD")
      .replace(/[\u0300-\u036f]/g, "")
      .replace(/\.+$/, "")
      .trim()
      .toLowerCase();

  const filteredProducts = useMemo(() => {
    return products.filter((p) => {
      const matchCat =
        selectedCategory === "todos" ||
        normalizeCategoryKey(p.categoria) === normalizeCategoryKey(selectedCategory);
      const matchQuery =
        p.nombre.toLowerCase().includes(searchQuery.toLowerCase()) ||
        (p.descripcion && p.descripcion.toLowerCase().includes(searchQuery.toLowerCase()));
      return matchCat && matchQuery;
    });
  }, [products, selectedCategory, searchQuery]);

  // En móvil la lista de "Todos" se separa con un encabezado por categoría.
  const productGroups = useMemo(() => {
    if (selectedCategory !== "todos") {
      return [{ key: selectedCategory, title: selectedCategory, items: filteredProducts }];
    }
    const groups = new Map<string, { key: string; title: string; items: Product[] }>();
    categories.forEach((cat) => {
      const key = normalizeCategoryKey(cat.nombre);
      groups.set(key, { key, title: cat.nombre, items: [] });
    });
    filteredProducts.forEach((p) => {
      const key = normalizeCategoryKey(p.categoria);
      const group = groups.get(key) ?? { key, title: p.categoria, items: [] };
      group.items.push(p);
      groups.set(key, group);
    });
    return Array.from(groups.values()).filter((g) => g.items.length > 0);
  }, [categories, filteredProducts, selectedCategory]);

  const listRef = useRef<HTMLDivElement>(null);

  const selectCategory = (name: string, tab: HTMLElement) => {
    setSelectedCategory(name);
    tab.scrollIntoView({ inline: "center", block: "nearest" });
    // Si la barra fija ya tapaba el inicio de la lista, volver a su comienzo.
    const list = listRef.current;
    if (list && list.getBoundingClientRect().top < 128) {
      list.scrollIntoView({ block: "start" });
    }
  };

  const handleSelectProduct = (product: Product) => {
    if (product.grupos_opciones && product.grupos_opciones.length > 0) {
      setSelectedProduct(product);
      setIsCustomizeOpen(true);
    } else {
      handleAddToCart(product);
    }
  };

  const renderPrice = (product: Product) =>
    hasPriceFromOptions(product) ? (
      <div className="flex items-baseline gap-1.5">
        <span className="text-[10px] font-bold uppercase tracking-widest text-white/50">Desde</span>
        <span className="text-base md:text-lg font-black text-[#F2C777]">
          ${startingPrice(product).toFixed(2)}
        </span>
      </div>
    ) : product.tiene_promo && product.precio_promo ? (
      <div className="flex items-center gap-2">
        <span className="text-base md:text-lg font-black text-[#F2C777]">
          ${product.precio_promo.toFixed(2)}
        </span>
        <span className="text-xs text-white/40 line-through">${product.precio.toFixed(2)}</span>
      </div>
    ) : (
      <span className="text-base md:text-lg font-black text-[#F2C777]">
        ${product.precio_efectivo.toFixed(2)}
      </span>
    );

  // Fila compacta en móvil; tarjeta desde md. La imagen solo aparece si el producto tiene foto.
  const renderProduct = (product: Product) => {
    const imageSrc = productImageSrc(product.imagen);
    return (
      <div
        key={product.id}
        className="relative bg-[#1C1C1C] border border-white/10 rounded-2xl md:rounded-3xl overflow-hidden hover:border-[#F2C777]/30 transition-all duration-300 flex items-center md:items-stretch md:flex-col group"
      >
        {imageSrc && (
          <div className="relative overflow-hidden bg-black/40 shrink-0 w-[72px] h-[72px] ml-3 rounded-xl md:ml-0 md:rounded-none md:w-full md:h-56">
            <Image
              src={imageSrc}
              alt={product.nombre}
              fill
              className="object-cover group-hover:scale-105 transition-transform duration-500"
              sizes="(max-width: 767px) 72px, 33vw"
            />
            {product.tiene_promo && (
              <span className="hidden md:block absolute top-4 left-4 bg-[#D96725] text-white text-[10px] font-black uppercase tracking-widest px-3 py-1 rounded-full shadow-lg">
                Promo Especial
              </span>
            )}
            {product.destacado && (
              <span className="hidden md:block absolute top-4 right-4 bg-[#F2C777] text-[#0D0D0D] text-[10px] font-black uppercase tracking-widest px-3 py-1 rounded-full shadow-lg">
                Destacado <Icon name="star" filled />
              </span>
            )}
          </div>
        )}

        <div className="min-w-0 flex-grow p-3 md:p-6 flex items-center md:items-stretch md:flex-col justify-between gap-3 md:gap-4">
          <div className="min-w-0 space-y-0.5 md:space-y-2">
            <span className="hidden md:inline text-[10px] font-bold uppercase tracking-widest text-[#F2C777]">
              {product.categoria}
            </span>
            <h3 className="text-sm md:text-xl font-black text-white tracking-tight leading-snug">
              {product.nombre}
              {product.destacado && (
                <span className={`ml-1.5 text-[#F2C777] ${imageSrc ? "md:hidden" : ""}`} title="Destacado">
                  <Icon name="star" filled />
                </span>
              )}
              {product.tiene_promo && (
                <span className={`ml-1.5 inline-block align-middle bg-[#D96725] text-white text-[9px] font-black uppercase tracking-widest px-1.5 py-0.5 rounded-full ${imageSrc ? "md:hidden" : ""}`}>
                  Promo
                </span>
              )}
            </h3>
            {product.descripcion && (
              <p className="text-white/60 text-xs line-clamp-1 md:line-clamp-2 leading-relaxed">
                {product.descripcion}
              </p>
            )}
            <div className="md:hidden">{renderPrice(product)}</div>
          </div>

          <span
            aria-hidden="true"
            className="md:hidden shrink-0 w-9 h-9 rounded-xl bg-[#D96725] text-white flex items-center justify-center"
          >
            <span className="material-symbols-outlined text-lg">add</span>
          </span>

          <div className="hidden md:flex items-center justify-between pt-4 border-t border-white/5">
            <div>{renderPrice(product)}</div>
            <button
              onClick={() => handleSelectProduct(product)}
              className="bg-[#D96725] hover:bg-[#F2C777] hover:text-[#0D0D0D] text-white font-black uppercase tracking-widest text-xs px-5 py-3 rounded-xl transition-all shadow-[0_4px_20px_rgba(217,103,37,0.3)] hover:scale-105 flex items-center gap-2"
            >
              <span className="material-symbols-outlined text-sm">add</span>
              Agregar
            </button>
          </div>
        </div>

        {/* En móvil toda la fila agrega el producto */}
        <button
          type="button"
          onClick={() => handleSelectProduct(product)}
          aria-label={`Agregar ${product.nombre}`}
          className="md:hidden absolute inset-0 rounded-2xl active:bg-white/5"
        />
      </div>
    );
  };

  const totalCartCount = useMemo(() => {
    return cartItems.reduce((sum, item) => sum + item.cantidad, 0);
  }, [cartItems]);

  const subtotalCart = useMemo(() => {
    return cartItems.reduce((sum, item) => sum + item.precio_unitario * item.cantidad, 0);
  }, [cartItems]);

  const handleAddToCart = (product: Product, quantity = 1, options: SelectedOption[] = [], notas = "") => {
    // Calculate item unit price including options
    let unitPrice = product.precio_efectivo;
    options.forEach((opt: any) => {
      unitPrice += opt.precio_extra || 0;
    });

    const cartItemId = `${product.id}-${JSON.stringify(options)}-${notas}`;
    const existingIndex = cartItems.findIndex((ci) => ci.cart_item_id === cartItemId);

    let updated: CartItem[];
    if (existingIndex > -1) {
      updated = [...cartItems];
      updated[existingIndex].cantidad += quantity;
    } else {
      updated = [
        ...cartItems,
        {
          cart_item_id: cartItemId,
          producto_id: product.id,
          nombre: product.nombre,
          precio_unitario: unitPrice,
          cantidad: quantity,
          imagen: product.imagen,
          opciones: options,
          notas_item: notas,
        },
      ];
    }

    saveCartItems(updated);
    setIsCartOpen(true);
  };

  return (
    <div className="min-h-screen bg-[#0D0D0D] text-white pt-20 md:pt-24 pb-32">
      {/* Operating Status & Active Orders Banner */}
      <div className="max-w-7xl mx-auto px-4 md:px-8 mb-4 md:mb-8 space-y-2 md:space-y-4">
        {config && (
          <div className={`p-3 md:p-4 rounded-2xl border flex items-center justify-between gap-3 md:gap-4 ${
            config.abierto_ahora && config.recepcion_activa
              ? "bg-green-500/10 border-green-500/30 text-green-400"
              : "bg-red-500/10 border-red-500/30 text-red-400"
          }`}>
            <div className="flex items-center gap-3 min-w-0">
              <span className={`shrink-0 w-3 h-3 rounded-full animate-pulse ${config.abierto_ahora && config.recepcion_activa ? "bg-green-500" : "bg-red-500"}`} />
              <div>
                <p className="font-black uppercase tracking-wider text-xs md:text-sm">
                  <span className="md:hidden">
                    {config.abierto_ahora && config.recepcion_activa ? "Abierto" : "Cerrado / Pausado"}
                  </span>
                  <span className="hidden md:inline">
                    {config.abierto_ahora && config.recepcion_activa ? "Restaurante Abierto — Recibiendo Pedidos" : "Restaurante Cerrado / Pausado temporalmente"}
                  </span>
                </p>
                <p className="text-[11px] md:text-xs text-white/70 font-medium">
                  {config.mensaje_estado ||
                    (typeof config.horario_hoy === "string"
                      ? `Horario hoy: ${config.horario_hoy}`
                      : config.horario_hoy?.abierto
                      ? `Horario hoy: ${config.horario_hoy.apertura} - ${config.horario_hoy.cierre}`
                      : "Cerrado hoy")}
                </p>
              </div>
            </div>
            <div className="flex items-center gap-3 shrink-0">
              <button
                onClick={() => setIsZonesModalOpen(true)}
                className="text-xs font-black uppercase tracking-wider bg-white/10 hover:bg-white/25 px-3 md:px-4 py-2 rounded-xl transition-colors text-white flex items-center gap-2"
              >
                <span className="material-symbols-outlined text-base">local_shipping</span>
                <span className="md:hidden">Zonas</span>
                <span className="hidden md:inline">Zonas y Horarios</span>
              </button>
            </div>
          </div>
        )}

        {/* Active Orders Quick Access */}
        {activeOrders.length > 0 && (
          <div className="bg-[#1C1C1C] border border-[#F2C777]/20 p-3 md:p-4 rounded-2xl flex items-center justify-between gap-4 overflow-x-auto">
            <div className="flex items-center gap-3 flex-shrink-0">
              <span className="material-symbols-outlined text-[#F2C777]">local_shipping</span>
              <span className="text-xs font-black uppercase tracking-wider text-[#F2C777]">Pedidos Activos:</span>
            </div>
            <div className="flex items-center gap-2 overflow-x-auto">
              {activeOrders.map((ao) => (
                <Link
                  key={ao.folio}
                  href={`/pedido/${ao.folio}?t=${ao.tracking_token}`}
                  className="bg-white/5 hover:bg-white/10 border border-white/10 px-4 py-2 rounded-xl text-xs font-bold whitespace-nowrap transition-colors flex items-center gap-2"
                >
                  <span className="text-[#D96725]">#{ao.folio}</span>
                  <span className="text-white/60">Ver seguimiento <Icon name="arrow_forward" /></span>
                </Link>
              ))}
            </div>
          </div>
        )}

        {/* FoodBooking Secondary Banner */}
        {config?.foodbooking?.mostrar && (
          <div className="bg-[#1C1C1C]/60 border border-white/5 px-3 py-2 md:p-4 rounded-2xl flex items-center justify-between gap-3 md:gap-4 text-xs">
            <div className="flex items-center gap-2 text-white/60">
              <span className="material-symbols-outlined text-[#D96725]">info</span>
              <span className="md:hidden">También en</span>
              <span className="hidden md:inline">También puedes realizar pedidos a través de nuestra plataforma asociada FoodBooking.</span>
            </div>
            <a
              href={config.foodbooking.url}
              target="_blank"
              rel="noopener noreferrer"
              className="text-[#F2C777] font-bold hover:underline whitespace-nowrap flex items-center gap-1"
            >
              FoodBooking <span className="material-symbols-outlined text-sm">open_in_new</span>
            </a>
          </div>
        )}
      </div>

      {/* Hero & Search Header */}
      <div className="max-w-7xl mx-auto px-4 md:px-8 mb-1 md:mb-8">
        <div className="flex flex-col md:flex-row md:items-center justify-between gap-3 md:gap-6">
          <div>
            <h1 className="text-2xl md:text-6xl font-black uppercase tracking-tighter text-white">
              Menú <span className="text-[#F2C777]">POP</span>
            </h1>
            <p className="hidden md:block text-white/60 text-base mt-2">
              Sushi artesanal, alitas crujientes, boneless y bebidas para acompañar.
            </p>
          </div>
          <div className="w-full md:w-80 relative">
            <span className="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-white/40">
              search
            </span>
            <input
              type="text"
              placeholder="Buscar platillo o bebida..."
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              className="w-full bg-[#1C1C1C] border border-white/10 rounded-2xl pl-12 pr-4 py-2.5 md:py-3 text-sm text-white placeholder-white/40 focus:outline-none focus:border-[#F2C777] transition-colors"
            />
          </div>
        </div>

      </div>

      {/* Categories Tabs: fijas bajo la barra de navegación en móvil */}
      <div className="sticky top-16 z-30 bg-[#0D0D0D]/95 backdrop-blur-md border-b border-white/5 md:static md:bg-transparent md:backdrop-blur-none md:border-0 mb-3 md:mb-12">
        <CategoryScroller>
          <button
            onClick={(e) => selectCategory("todos", e.currentTarget)}
            className={`px-4 md:px-5 py-2 md:py-2.5 rounded-2xl text-xs font-black uppercase tracking-wider whitespace-nowrap transition-all ${
              selectedCategory === "todos"
                ? "bg-[#D96725] text-white shadow-[0_0_20px_rgba(217,103,37,0.4)]"
                : "bg-[#1C1C1C] text-white/60 hover:text-white border border-white/5"
            }`}
          >
            <Icon name="restaurant_menu" className="mr-1.5" />Todos
          </button>
          {categories.map((cat) => (
            <button
              key={cat.id}
              onClick={(e) => selectCategory(cat.nombre, e.currentTarget)}
              className={`px-4 md:px-5 py-2 md:py-2.5 rounded-2xl text-xs font-black uppercase tracking-wider whitespace-nowrap transition-all ${
                selectedCategory.toLowerCase() === cat.nombre.toLowerCase()
                  ? "bg-[#D96725] text-white shadow-[0_0_20px_rgba(217,103,37,0.4)]"
                  : "bg-[#1C1C1C] text-white/60 hover:text-white border border-white/5"
              }`}
            >
              <Icon name={categoryIcon(cat.emoji, cat.nombre)} className="mr-1.5" />{cat.nombre}
            </button>
          ))}
        </CategoryScroller>
      </div>

      {/* Products Grid */}
      <div ref={listRef} className="max-w-7xl mx-auto px-4 md:px-8 scroll-mt-32">
        {loading ? (
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-2 md:gap-6">
            {[1, 2, 3, 4, 5, 6].map((i) => (
              <div key={i} className="bg-[#1C1C1C]/40 border border-white/5 h-24 md:h-48 rounded-2xl md:rounded-3xl animate-pulse" />
            ))}
          </div>
        ) : error ? (
          <div className="text-center py-20 bg-[#1C1C1C] rounded-3xl border border-red-500/20">
            <span className="material-symbols-outlined text-red-500 text-5xl mb-3">error</span>
            <p className="text-red-400 font-bold">{error}</p>
          </div>
        ) : filteredProducts.length === 0 ? (
          <div className="text-center py-20 bg-[#1C1C1C] rounded-3xl border border-white/5">
            <span className="material-symbols-outlined text-white/30 text-5xl mb-3">search_off</span>
            <p className="text-white/60 font-bold">No se encontraron platillos</p>
          </div>
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 md:gap-6">
            {productGroups.map((group) => (
              <section key={group.key} className="space-y-2 md:contents">
                <h2 className="md:hidden pt-1 text-xs font-black uppercase tracking-widest text-[#F2C777]">
                  {group.title}
                </h2>
                {group.items.map(renderProduct)}
              </section>
            ))}
          </div>
        )}
      </div>

      {/* Floating Cart Bar */}
      {totalCartCount > 0 && (
        <div className="fixed bottom-[calc(4.75rem+env(safe-area-inset-bottom))] md:bottom-6 left-1/2 -translate-x-1/2 w-full max-w-xl px-4 z-40 animate-in fade-in slide-in-from-bottom-6 duration-300">
          <div className="bg-[#1C1C1C] border border-[#F2C777]/30 rounded-3xl p-4 shadow-[0_10px_40px_rgba(0,0,0,0.8)] flex items-center justify-between">
            <div className="flex items-center gap-4">
              <div className="w-12 h-12 rounded-2xl bg-[#D96725]/20 border border-[#D96725]/40 flex items-center justify-center text-[#F2C777] font-black text-lg">
                {totalCartCount}
              </div>
              <div>
                <p className="text-xs font-black uppercase tracking-wider text-white">
                  Tu Carrito
                </p>
                <p className="text-sm font-black text-[#F2C777]">
                  ${subtotalCart.toFixed(2)} MXN
                </p>
              </div>
            </div>
            <div className="flex items-center gap-3">
              <button
                onClick={() => setIsCartOpen(true)}
                className="bg-[#D96725] hover:bg-[#F2C777] hover:text-[#0D0D0D] text-white font-black uppercase tracking-widest text-xs px-6 py-3.5 rounded-2xl transition-all shadow-[0_4px_20px_rgba(217,103,37,0.4)] flex items-center gap-2"
              >
                <span>Ver Pedido</span>
                <span className="material-symbols-outlined text-base">arrow_forward</span>
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Modals */}
      {selectedProduct && isCustomizeOpen && (
        <ProductCustomizeModal
          product={selectedProduct}
          isOpen={isCustomizeOpen}
          onClose={() => {
            setIsCustomizeOpen(false);
            setSelectedProduct(null);
          }}
          onAdd={handleAddToCart}
        />
      )}

      <OrderCartDrawer
        isOpen={isCartOpen}
        onClose={() => setIsCartOpen(false)}
        onCheckout={() => {
          setIsCartOpen(false);
          setIsCheckoutOpen(true);
        }}
      />

      <CheckoutModal
        isOpen={isCheckoutOpen}
        onClose={() => setIsCheckoutOpen(false)}
        config={config}
      />

      {/* Shipping Zones Modal */}
      {isZonesModalOpen && config && (
        <div className="modal-root modal-pad fixed inset-0 bg-black/80 backdrop-blur-md z-[90] flex items-center justify-center animate-in fade-in duration-200">
          <div className="bg-[#1C1C1C] border border-white/10 rounded-3xl max-w-lg w-full p-5 desk:p-8 flex flex-col gap-4 desk:gap-6 max-h-full relative">
            <button
              onClick={() => setIsZonesModalOpen(false)}
              aria-label="Cerrar"
              className="modal-close absolute top-3 right-3 desk:top-6 desk:right-6 text-white/50 hover:text-white"
            >
              <span className="material-symbols-outlined">close</span>
            </button>
            <div className="space-y-2 shrink-0 pr-12 desk:pr-0">
              <h2 className="text-xl desk:text-2xl font-black uppercase tracking-tight text-white">
                Zonas de Envío y Horarios
              </h2>
              <p className="text-xs text-white/60">
                Consulta nuestras coberturas de entrega a domicilio y los montos mínimos requeridos.
              </p>
            </div>

            <div className="min-h-0 overflow-y-auto overscroll-contain space-y-4 desk:space-y-6">
            <div className="space-y-3 desk:max-h-96 desk:overflow-y-auto pr-2">
              {config.zonas_envio.map((zone) => (
                <div key={zone.id} className="bg-white/5 border border-white/5 p-4 rounded-2xl flex items-center justify-between">
                  <div>
                    <p className="text-sm font-black text-white">{zone.nombre}</p>
                    <p className="text-[11px] text-white/50">{zone.descripcion || `Mínimo de pedido: $${zone.minimo_pedido}`}</p>
                  </div>
                  <div className="text-right">
                    <span className="text-xs font-black text-[#F2C777]">
                      Envío ${zone.costo_envio}
                    </span>
                    <p className="text-[10px] text-white/40">Mín. ${zone.minimo_pedido}</p>
                  </div>
                </div>
              ))}
            </div>

            <div className="pt-4 border-t border-white/5 space-y-2">
              <p className="text-xs text-white/50 font-bold">Horarios de atención:</p>
              <p className="text-xs text-[#F2C777] font-medium">{config.mensaje_estado}</p>
              {Array.isArray(config.horarios) && config.horarios.length > 0 && (
                <div className="grid grid-cols-2 gap-1.5 pt-2 text-[11px] text-white/70">
                  {config.horarios.map((h) => (
                    <div key={h.day_of_week} className="flex justify-between bg-white/5 px-2.5 py-1.5 rounded-lg">
                      <span className="font-bold">{h.nombre}</span>
                      <span>{h.abierto ? `${h.apertura} - ${h.cierre}` : "Cerrado"}</span>
                    </div>
                  ))}
                </div>
              )}
            </div>
            </div>

            <button
              onClick={() => setIsZonesModalOpen(false)}
              className="shrink-0 w-full bg-[#D96725] hover:bg-[#F2C777] hover:text-[#0D0D0D] text-white font-black uppercase tracking-widest text-xs py-3.5 rounded-xl transition-all"
            >
              Entendido
            </button>
          </div>
        </div>
      )}
    </div>
  );
}
