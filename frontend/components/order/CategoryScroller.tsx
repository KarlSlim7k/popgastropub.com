"use client";

import React, { useCallback, useEffect, useRef, useState } from "react";

/**
 * Fila horizontal de categorías. En móvil se desliza con el dedo; con mouse se
 * puede usar la rueda o las flechas laterales.
 */
export default function CategoryScroller({ children }: { children: React.ReactNode }) {
  const trackRef = useRef<HTMLDivElement>(null);
  const [canScroll, setCanScroll] = useState({ left: false, right: false });

  const updateArrows = useCallback(() => {
    const track = trackRef.current;
    if (!track) return;
    const left = track.scrollLeft > 1;
    const right = track.scrollLeft + track.clientWidth < track.scrollWidth - 1;
    setCanScroll((prev) => (prev.left === left && prev.right === right ? prev : { left, right }));
  }, []);

  // Las categorías llegan después del primer render.
  useEffect(updateArrows, [children, updateArrows]);

  useEffect(() => {
    const track = trackRef.current;
    if (!track) return;

    // La rueda vertical mueve la fila; al llegar a un extremo, la página sigue bajando.
    const onWheel = (e: WheelEvent) => {
      if (e.ctrlKey || Math.abs(e.deltaY) <= Math.abs(e.deltaX)) return;
      const max = track.scrollWidth - track.clientWidth;
      const atEnd = e.deltaY > 0 ? track.scrollLeft >= max - 1 : track.scrollLeft <= 0;
      if (atEnd) return;
      e.preventDefault();
      // Firefox puede reportar el desplazamiento en líneas en vez de píxeles.
      track.scrollLeft += e.deltaMode === 1 ? e.deltaY * 40 : e.deltaY;
    };

    // React registra "wheel" como pasivo, por eso se necesita el listener nativo.
    track.addEventListener("wheel", onWheel, { passive: false });
    window.addEventListener("resize", updateArrows);
    return () => {
      track.removeEventListener("wheel", onWheel);
      window.removeEventListener("resize", updateArrows);
    };
  }, [updateArrows]);

  const move = (direction: 1 | -1) => {
    const track = trackRef.current;
    track?.scrollBy({ left: direction * track.clientWidth * 0.7, behavior: "smooth" });
  };

  const arrow = (direction: 1 | -1, visible: boolean) => (
    <button
      type="button"
      onClick={() => move(direction)}
      disabled={!visible}
      aria-label={direction === 1 ? "Ver categorías siguientes" : "Ver categorías anteriores"}
      className="hidden md:flex shrink-0 w-10 h-10 items-center justify-center rounded-xl bg-[#1C1C1C] border border-white/10 text-[#F2C777] hover:bg-[#D96725] hover:text-white transition-colors disabled:opacity-30 disabled:pointer-events-none"
    >
      <span className="material-symbols-outlined">
        {direction === 1 ? "chevron_right" : "chevron_left"}
      </span>
    </button>
  );

  return (
    <div className="max-w-7xl mx-auto px-4 md:px-8 flex items-center md:gap-3">
      {arrow(-1, canScroll.left)}
      <div
        ref={trackRef}
        onScroll={updateArrows}
        className="min-w-0 flex-grow flex items-center gap-2 md:gap-3 overflow-x-auto py-2 scrollbar-none"
      >
        {children}
      </div>
      {arrow(1, canScroll.right)}
    </div>
  );
}
