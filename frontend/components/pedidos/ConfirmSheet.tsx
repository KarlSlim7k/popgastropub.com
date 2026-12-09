"use client";

import { useEffect, useState } from "react";

interface ConfirmSheetProps {
  open: boolean;
  title: string;
  description?: string;
  /** Si se pasa, se muestra un campo de texto obligatorio (p. ej. motivo de cancelación). */
  reasonLabel?: string;
  confirmLabel: string;
  danger?: boolean;
  busy?: boolean;
  onConfirm: (reason: string) => void;
  onClose: () => void;
}

/** Hoja de confirmación: sube desde abajo en móvil y se centra en pantallas grandes. */
export function ConfirmSheet({
  open,
  title,
  description,
  reasonLabel,
  confirmLabel,
  danger = false,
  busy = false,
  onConfirm,
  onClose,
}: ConfirmSheetProps) {
  const [reason, setReason] = useState("");

  useEffect(() => {
    if (open) setReason("");
  }, [open]);

  if (!open) return null;

  const needsReason = !!reasonLabel;
  const canConfirm = !busy && (!needsReason || reason.trim().length > 0);

  return (
    <div
      className="fixed inset-0 z-[100] flex items-end justify-center bg-black/70 sm:items-center sm:p-4"
      role="dialog"
      aria-modal="true"
      aria-label={title}
      onClick={onClose}
    >
      <div
        className="w-full max-w-md space-y-4 rounded-t-3xl border border-white/10 bg-pop-cardGreen p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] shadow-2xl sm:rounded-3xl"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="space-y-1">
          <h2 className="text-lg font-black text-white font-epilogue uppercase">{title}</h2>
          {description && <p className="text-sm text-gray-300">{description}</p>}
        </div>

        {needsReason && (
          <label className="block space-y-1.5">
            <span className="text-xs font-black uppercase tracking-widest text-gray-400">{reasonLabel}</span>
            <textarea
              autoFocus
              rows={3}
              value={reason}
              onChange={(e) => setReason(e.target.value)}
              className="w-full rounded-xl border border-white/10 bg-pop-black p-3 text-base text-white outline-none focus:border-pop-gold"
            />
          </label>
        )}

        <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
          <button
            type="button"
            onClick={onClose}
            className="min-h-12 rounded-xl border border-white/10 bg-white/5 px-5 text-xs font-black uppercase tracking-widest text-gray-300 hover:text-white"
          >
            Volver
          </button>
          <button
            type="button"
            disabled={!canConfirm}
            onClick={() => onConfirm(reason.trim())}
            className={`min-h-12 rounded-xl px-5 text-xs font-black uppercase tracking-widest disabled:cursor-not-allowed disabled:opacity-40 ${
              danger ? "bg-red-600 text-white hover:bg-red-500" : "bg-pop-gold text-pop-black hover:bg-pop-lightGold"
            }`}
          >
            {confirmLabel}
          </button>
        </div>
      </div>
    </div>
  );
}
