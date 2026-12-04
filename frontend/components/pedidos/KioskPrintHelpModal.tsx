"use client";

import React from "react";

interface KioskPrintHelpModalProps {
  isOpen: boolean;
  onClose: () => void;
}

export function KioskPrintHelpModal({ isOpen, onClose }: KioskPrintHelpModalProps) {
  if (!isOpen) return null;

  return (
    <div className="modal-root modal-pad fixed inset-0 z-[90] flex items-center justify-center">
      <div className="absolute inset-0 bg-pop-black/90 backdrop-blur-xl" onClick={onClose} />
      <div className="relative bg-pop-cardGreen border border-white/10 w-full max-w-2xl flex flex-col max-h-full rounded-3xl overflow-hidden shadow-2xl animate-in fade-in duration-200">
        <header className="p-4 desk:p-6 shrink-0 gap-3 border-b border-white/5 flex justify-between items-center bg-white/[0.01]">
          <div>
            <h2 className="text-base desk:text-xl font-black uppercase font-epilogue tracking-tighter text-white flex items-center gap-3">
              <span className="material-symbols-outlined text-pop-gold text-2xl">print</span>
              Guía de Impresora POS-5890U / 80mm
            </h2>
            <p className="text-[10px] text-pop-orange font-bold uppercase tracking-widest mt-1">
              Configuración óptima para Kioscos y Terminales POS
            </p>
          </div>
          <button
            onClick={onClose}
            aria-label="Cerrar"
            className="modal-close w-10 h-10 flex items-center justify-center bg-white/5 rounded-full text-gray-400 hover:text-white"
          >
            <span className="material-symbols-outlined">close</span>
          </button>
        </header>

        <div className="p-4 desk:p-6 desk:lg:p-8 space-y-6 min-h-0 desk:max-h-[70vh] overflow-y-auto overscroll-contain text-sm text-gray-300">
          <div className="space-y-3">
            <h3 className="text-pop-gold font-bold uppercase text-xs tracking-wider flex items-center gap-2">
              <span className="material-symbols-outlined text-base">settings_suggest</span>
              1. Configuración del Controlador en Windows
            </h3>
            <p className="text-xs text-gray-400 leading-relaxed">
              Asegúrate de tener instalados los drivers oficiales POS-58 (o Zijiang / Xprinter). En Propiedades de la Impresora, configura el tamaño de papel predeterminado en <strong className="text-white">58mm x 210mm</strong> (o 80mm según tu modelo) y desactiva los encabezados y pies de página (Headers & Footers) en el navegador.
            </p>
          </div>

          <div className="space-y-3">
            <h3 className="text-pop-gold font-bold uppercase text-xs tracking-wider flex items-center gap-2">
              <span className="material-symbols-outlined text-base">bolt</span>
              2. Impresión Directa y Silenciosa (Modo Kiosco / Chrome Kiosk)
            </h3>
            <p className="text-xs text-gray-400 leading-relaxed">
              Para evitar el cuadro de diálogo de impresión en cada pedido confirmado, puedes iniciar Google Chrome con el argumento de línea de comandos:
            </p>
            <div className="bg-pop-black p-3 rounded-xl font-mono text-xs text-pop-gold border border-white/10 overflow-x-auto">
              chrome.exe --kiosk-printing --silent-print
            </div>
          </div>

          <div className="space-y-3">
            <h3 className="text-pop-gold font-bold uppercase text-xs tracking-wider flex items-center gap-2">
              <span className="material-symbols-outlined text-base">checklist</span>
              3. Checklist de Resolución de Problemas
            </h3>
            <ul className="list-disc list-inside text-xs space-y-1.5 text-gray-400">
              <li>Verifica que la impresora esté conectada por USB y encendida (luz LED verde fija).</li>
              <li>Comprueba que el rollo térmico esté colocado con la cara térmica hacia el cabezal.</li>
              <li>Si el ticket sale en blanco, gira el rollo 180 grados.</li>
              <li>Usa el botón <strong className="text-white">"Imprimir Ticket Completo"</strong> o <strong className="text-white">"Comanda Cocina"</strong> en cualquier pedido de la consola POS.</li>
            </ul>
          </div>
        </div>

        <footer className="p-3 desk:p-6 shrink-0 border-t border-white/5 flex justify-end">
          <button
            onClick={onClose}
            className="px-6 py-3 bg-pop-gold text-pop-black font-black uppercase text-xs tracking-widest rounded-xl hover:bg-pop-lightGold shadow-lg"
          >
            Entendido
          </button>
        </footer>
      </div>
    </div>
  );
}
