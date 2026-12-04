"use client";

import React, { useState, useEffect } from "react";
import Image from "next/image";
import { CartItem } from "./order-types";
import { getCartItems, saveCartItems, clearCart } from "./cart-storage";

interface Props {
  isOpen: boolean;
  onClose: () => void;
  onCheckout: () => void;
}

export default function OrderCartDrawer({ isOpen, onClose, onCheckout }: Props) {
  const [items, setItems] = useState<CartItem[]>([]);

  useEffect(() => {
    if (isOpen) {
      setItems(getCartItems());
    }
  }, [isOpen]);

  if (!isOpen) return null;

  const updateQuantity = (cartItemId: string, delta: number) => {
    const updated = items
      .map((item) => {
        if (item.cart_item_id === cartItemId) {
          const newQty = item.cantidad + delta;
          return newQty > 0 ? { ...item, cantidad: newQty } : null;
        }
        return item;
      })
      .filter(Boolean) as CartItem[];

    setItems(updated);
    saveCartItems(updated);
  };

  const removeItem = (cartItemId: string) => {
    const updated = items.filter((item) => item.cart_item_id !== cartItemId);
    setItems(updated);
    saveCartItems(updated);
  };

  const subtotal = items.reduce((sum, item) => sum + item.precio_unitario * item.cantidad, 0);

  const getProductImage = (img?: string | null) => {
    if (!img) return "/images/sushi_1.webp";
    if (img.startsWith("http") || img.startsWith("/")) return img;
    return `/storage/${img}`;
  };

  return (
    <div className="modal-root fixed inset-0 bg-black/80 backdrop-blur-sm z-[90] flex justify-end pt-[env(safe-area-inset-top)] pb-[env(safe-area-inset-bottom)] animate-in fade-in duration-200">
      <div className="bg-[#1C1C1C] border-l border-white/10 w-full max-w-md h-full flex flex-col justify-between shadow-2xl relative animate-in slide-in-from-right duration-300">
        {/* Header */}
        <div className="p-4 desk:p-6 shrink-0 border-b border-white/5 flex items-center justify-between">
          <div className="flex items-center gap-3">
            <span className="material-symbols-outlined text-[#F2C777]">shopping_bag</span>
            <h2 className="text-xl font-black uppercase tracking-tight text-white">
              Tu Carrito POP
            </h2>
          </div>
          <button
            onClick={onClose}
            aria-label="Cerrar carrito"
            className="modal-close text-white/50 hover:text-white p-2"
          >
            <span className="material-symbols-outlined">close</span>
          </button>
        </div>

        {/* Items List */}
        <div className="p-4 desk:p-6 min-h-0 overflow-y-auto overscroll-contain flex-grow space-y-4">
          {items.length === 0 ? (
            <div className="text-center py-6 desk:py-20 space-y-4">
              <span className="material-symbols-outlined text-white/20 text-6xl">remove_shopping_cart</span>
              <p className="text-white/50 font-bold">Tu carrito está vacío</p>
              <button
                onClick={onClose}
                className="bg-white/10 hover:bg-white/20 text-white text-xs font-black uppercase tracking-wider px-6 py-3 rounded-xl transition-colors"
              >
                Explorar Menú
              </button>
            </div>
          ) : (
            items.map((item) => (
              <div
                key={item.cart_item_id}
                className="bg-white/5 border border-white/5 p-4 rounded-2xl flex gap-4 items-center"
              >
                <div className="relative w-16 h-16 rounded-xl overflow-hidden bg-black/40 flex-shrink-0">
                  <Image
                    src={getProductImage(item.imagen)}
                    alt={item.nombre}
                    fill
                    className="object-cover"
                    sizes="64px"
                  />
                </div>

                <div className="flex-grow min-w-0">
                  <h3 className="text-sm font-black text-white truncate">{item.nombre}</h3>
                  {item.opciones && item.opciones.length > 0 && (
                    <p className="text-[10px] text-white/50 line-clamp-1">
                      {item.opciones.map((o) => o.nombre_opcion).join(", ")}
                    </p>
                  )}
                  {item.notas_item && (
                    <p className="text-[10px] text-[#F2C777] italic">Nota: {item.notas_item}</p>
                  )}
                  <p className="text-xs font-black text-[#F2C777] mt-1">
                    ${(item.precio_unitario * item.cantidad).toFixed(2)} MXN
                  </p>
                </div>

                <div className="flex flex-col items-end gap-2 flex-shrink-0">
                  <button
                    onClick={() => removeItem(item.cart_item_id)}
                    className="text-red-400 hover:text-red-300 text-xs"
                  >
                    <span className="material-symbols-outlined text-base">delete</span>
                  </button>
                  <div className="flex items-center gap-2 bg-white/5 px-2 py-1 rounded-lg">
                    <button
                      onClick={() => updateQuantity(item.cart_item_id, -1)}
                      className="text-white/70 hover:text-white font-black text-xs px-1"
                    >
                      -
                    </button>
                    <span className="text-xs font-black text-white">{item.cantidad}</span>
                    <button
                      onClick={() => updateQuantity(item.cart_item_id, 1)}
                      className="text-white/70 hover:text-white font-black text-xs px-1"
                    >
                      +
                    </button>
                  </div>
                </div>
              </div>
            ))
          )}
        </div>

        {/* Footer Summary & Checkout */}
        {items.length > 0 && (
          <div className="p-4 desk:p-6 shrink-0 bg-[#141414] border-t border-white/5 space-y-3 desk:space-y-4">
            <div className="flex items-center justify-between">
              <span className="text-xs font-bold uppercase tracking-wider text-white/60">Subtotal</span>
              <span className="text-lg font-black text-[#F2C777]">${subtotal.toFixed(2)} MXN</span>
            </div>

            <div className="flex gap-3">
              <button
                onClick={() => {
                  clearCart();
                  setItems([]);
                }}
                className="bg-red-500/10 hover:bg-red-500/20 border border-red-500/20 text-red-400 text-xs font-black uppercase tracking-wider px-4 py-4 rounded-xl transition-colors"
              >
                Vaciar
              </button>
              <button
                onClick={onCheckout}
                className="flex-grow bg-[#D96725] hover:bg-[#F2C777] hover:text-[#0D0D0D] text-white font-black uppercase tracking-widest text-xs py-4 rounded-2xl transition-all shadow-[0_4px_25px_rgba(217,103,37,0.4)] flex items-center justify-center gap-2"
              >
                <span>Proceder al Pago</span>
                <span className="material-symbols-outlined text-base">arrow_forward</span>
              </button>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}
