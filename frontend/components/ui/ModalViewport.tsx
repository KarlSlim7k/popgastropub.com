"use client";

import { useEffect } from "react";

/**
 * Publica en --vv-height / --vv-top el área realmente visible, para que las
 * ventanas (.modal-root) quepan encima del teclado en pantalla. iOS no reduce el
 * viewport al abrirlo, así que `dvh` por sí solo no basta.
 */
export default function ModalViewport() {
  useEffect(() => {
    const viewport = window.visualViewport;
    if (!viewport) return;

    const root = document.documentElement;
    let lastHeight = viewport.height;

    const update = () => {
      // Con zoom de pellizco el área visible se encoge: no hay que seguirla.
      if (Math.abs(viewport.scale - 1) > 0.01) {
        root.style.removeProperty("--vv-height");
        root.style.removeProperty("--vv-top");
        return;
      }

      root.style.setProperty("--vv-height", `${viewport.height}px`);
      root.style.setProperty("--vv-top", `${viewport.offsetTop}px`);

      // Al aparecer el teclado, deja a la vista el campo que se está llenando.
      const field = document.activeElement;
      if (viewport.height < lastHeight && field?.matches(".modal-root :is(input, textarea, select)")) {
        requestAnimationFrame(() => field.scrollIntoView({ block: "nearest" }));
      }
      lastHeight = viewport.height;
    };

    update();
    viewport.addEventListener("resize", update);
    viewport.addEventListener("scroll", update);
    return () => {
      viewport.removeEventListener("resize", update);
      viewport.removeEventListener("scroll", update);
    };
  }, []);

  return null;
}
