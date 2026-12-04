"use client";

import React, { useState } from "react";
import Image from "next/image";
import { Product, SelectedOption } from "./order-types";
import { definesPrice, groupMinimum } from "./pricing";
import { productImageSrc } from "./images";

interface Props {
  product: Product;
  isOpen: boolean;
  onClose: () => void;
  onAdd: (product: Product, quantity: number, options: SelectedOption[], notas: string) => void;
}

export default function ProductCustomizeModal({ product, isOpen, onClose, onAdd }: Props) {
  const [quantity, setQuantity] = useState(1);
  const [selectedOptions, setSelectedOptions] = useState<Record<string, string[]>>({});
  const [notasItem, setNotasItem] = useState("");
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  if (!isOpen) return null;

  const handleOptionToggle = (
    grupoIdRaw: string | number,
    opcionIdRaw: string | number,
    multiple: boolean,
    maxSel: number
  ) => {
    setErrorMsg(null);
    const grupoId = String(grupoIdRaw);
    const opcionId = String(opcionIdRaw);
    const current = selectedOptions[grupoId] || [];

    if (multiple) {
      if (current.includes(opcionId)) {
        setSelectedOptions({
          ...selectedOptions,
          [grupoId]: current.filter((id) => id !== opcionId),
        });
      } else {
        if (maxSel > 0 && current.length >= maxSel) {
          setErrorMsg(`Máximo puedes seleccionar ${maxSel} opciones en este grupo.`);
          return;
        }
        setSelectedOptions({
          ...selectedOptions,
          [grupoId]: [...current, opcionId],
        });
      }
    } else {
      setSelectedOptions({
        ...selectedOptions,
        [grupoId]: [opcionId],
      });
    }
  };

  // Falta elegir el ingrediente o paquete que define el precio.
  const priceIsPending = (product.grupos_opciones ?? []).some(
    (grupo) =>
      definesPrice(product, grupo) &&
      (selectedOptions[String(grupo.id)]?.length ?? 0) < Math.max(1, grupo.min_selecciones || 1)
  );

  const calculateTotalPrice = () => {
    let base =
      product.tiene_promo && product.precio_promo !== null && product.precio_promo !== undefined
        ? product.precio_promo
        : product.precio_efectivo;

    if (product.grupos_opciones) {
      product.grupos_opciones.forEach((grupo) => {
        const chosen = selectedOptions[String(grupo.id)] || [];
        let groupTotal = 0;
        grupo.opciones.forEach((opt) => {
          if (chosen.includes(String(opt.id))) {
            groupTotal += opt.precio_extra || 0;
          }
        });
        // Mientras no se elija, se parte del precio mínimo para que los extras sumen sobre él.
        base += definesPrice(product, grupo) ? Math.max(groupTotal, groupMinimum(grupo)) : groupTotal;
      });
    }
    return base * quantity;
  };

  const handleConfirm = () => {
    if (product.grupos_opciones) {
      for (const grupo of product.grupos_opciones) {
        const chosen = selectedOptions[String(grupo.id)] || [];
        const minReq = grupo.min_selecciones || 1;
        if (grupo.requerido && chosen.length < minReq) {
          setErrorMsg(`El grupo "${grupo.nombre}" requiere al menos ${minReq} selección(es).`);
          return;
        }
      }
    }

    const flatOptions: SelectedOption[] = [];
    if (product.grupos_opciones) {
      product.grupos_opciones.forEach((grupo) => {
        const chosen = selectedOptions[String(grupo.id)] || [];
        grupo.opciones.forEach((opt) => {
          if (chosen.includes(String(opt.id))) {
            flatOptions.push({
              grupo_id: grupo.id,
              opcion_id: opt.id,
              nombre_grupo: grupo.nombre,
              nombre_opcion: opt.nombre,
              precio_extra: opt.precio_extra,
            });
          }
        });
      });
    }

    onAdd(product, quantity, flatOptions, notasItem);
    onClose();
  };

  const imageSrc = productImageSrc(product.imagen);

  return (
    <div className="modal-root modal-pad fixed inset-0 bg-black/80 backdrop-blur-md z-[90] flex items-center justify-center animate-in fade-in duration-200">
      <div className="bg-[#1C1C1C] border border-white/10 rounded-3xl max-w-xl w-full max-h-full desk:max-h-[min(90vh,100%)] flex flex-col overflow-hidden shadow-2xl relative">
        <button
          onClick={onClose}
          aria-label="Cerrar"
          className="modal-close absolute top-3 right-3 desk:top-6 desk:right-6 w-10 h-10 bg-black/60 rounded-full flex items-center justify-center text-white/70 hover:text-white z-10"
        >
          <span className="material-symbols-outlined">close</span>
        </button>

        <div
          className={
            imageSrc
              ? "relative h-32 min-h-16 shrink desk:h-48 w-full bg-black/40"
              : "shrink-0 pl-4 desk:pl-6 pr-16 desk:pr-20 pt-4 desk:pt-6"
          }
        >
          {imageSrc && (
            <>
              <Image src={imageSrc} alt={product.nombre} fill className="object-cover" sizes="600px" />
              <div className="absolute inset-0 bg-gradient-to-t from-[#1C1C1C] via-[#1C1C1C]/40 to-transparent" />
            </>
          )}
          <div className={imageSrc ? "absolute bottom-4 left-6 right-6" : "min-h-10"}>
            <span className="text-[10px] font-black uppercase tracking-widest text-[#F2C777]">
              {product.categoria}
            </span>
            <h2 className="text-2xl font-black text-white tracking-tight">
              {product.nombre}
            </h2>
          </div>
        </div>

        <div className="p-4 desk:p-6 min-h-28 shrink-[999] overflow-y-auto overscroll-contain space-y-6 flex-grow">
          <p className="text-xs text-white/60 leading-relaxed">
            {product.descripcion || "Personaliza tu platillo al gusto."}
          </p>

          {errorMsg && (
            <div className="bg-red-500/10 border border-red-500/30 p-3 rounded-xl text-red-400 text-xs font-bold">
              {errorMsg}
            </div>
          )}

          {product.grupos_opciones?.map((grupo) => {
            const chosen = selectedOptions[String(grupo.id)] || [];
            const availableOptions = (grupo.opciones || []).filter((opt) => opt.disponible !== false);
            return (
              <div key={String(grupo.id)} className="space-y-3 bg-white/5 p-4 rounded-2xl border border-white/5">
                <div className="flex items-center justify-between">
                  <div>
                    <h3 className="text-sm font-black text-white uppercase tracking-wider">
                      {grupo.nombre}
                    </h3>
                    <p className="text-[10px] text-white/50">
                      {grupo.requerido ? "Obligatorio" : "Opcional"} •{" "}
                      {grupo.multiple ? `Selección múltiple (máx. ${grupo.max_selecciones || 10})` : "Selecciona una"}
                      {definesPrice(product, grupo) && " • Define el precio"}
                    </p>
                  </div>
                  {grupo.requerido && (
                    <span className="text-[10px] bg-[#D96725]/20 text-[#D96725] px-2 py-0.5 rounded font-black">
                      Requerido
                    </span>
                  )}
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                  {availableOptions.map((opt) => {
                    const isSelected = chosen.includes(String(opt.id));
                    return (
                      <button
                        key={String(opt.id)}
                        type="button"
                        onClick={() =>
                          handleOptionToggle(grupo.id, opt.id, grupo.multiple, grupo.max_selecciones)
                        }
                        className={`p-3 rounded-xl border text-left flex items-center justify-between transition-all ${
                          isSelected
                            ? "bg-[#D96725]/20 border-[#D96725] text-white"
                            : "bg-white/5 border-white/5 text-white/70 hover:bg-white/10"
                        }`}
                      >
                        <span className="text-xs font-bold">{opt.nombre}</span>
                        {opt.precio_extra > 0 && (
                          <span className="text-xs font-black text-[#F2C777]">
                            {definesPrice(product, grupo) ? "" : "+"}${opt.precio_extra.toFixed(2)}
                          </span>
                        )}
                      </button>
                    );
                  })}
                </div>
              </div>
            );
          })}

          <div className="space-y-2">
            <label className="text-xs font-black uppercase tracking-wider text-white/70">
              Notas especiales (opcional)
            </label>
            <input
              type="text"
              placeholder="Ej. Sin cebolla, salsa aparte..."
              value={notasItem}
              onChange={(e) => setNotasItem(e.target.value)}
              className="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 text-xs text-white placeholder-white/40 focus:outline-none focus:border-[#F2C777]"
            />
          </div>
        </div>

        <div className="p-3 desk:p-6 bg-[#141414] border-t border-white/5 flex items-center justify-between gap-3 desk:gap-4 flex-shrink-0">
          <div className="flex items-center gap-3">
            <button
              type="button"
              onClick={() => setQuantity(Math.max(1, quantity - 1))}
              className="w-10 h-10 bg-white/10 hover:bg-white/20 rounded-xl font-black text-white flex items-center justify-center transition-colors"
            >
              -
            </button>
            <span className="text-base font-black text-white w-6 text-center">{quantity}</span>
            <button
              type="button"
              onClick={() => setQuantity(quantity + 1)}
              className="w-10 h-10 bg-white/10 hover:bg-white/20 rounded-xl font-black text-white flex items-center justify-center transition-colors"
            >
              +
            </button>
          </div>

          <button
            type="button"
            onClick={handleConfirm}
            className="flex-grow bg-[#D96725] hover:bg-[#F2C777] hover:text-[#0D0D0D] text-white font-black uppercase tracking-widest text-xs py-4 rounded-2xl transition-all shadow-[0_4px_25px_rgba(217,103,37,0.4)] flex items-center justify-center gap-2"
          >
            <span>Agregar al Carrito</span>
            <span className="text-sm font-black">
              {priceIsPending && "Desde "}${calculateTotalPrice().toFixed(2)}
            </span>
          </button>
        </div>
      </div>
    </div>
  );
}
