import type { MetadataRoute } from "next";

// Permite instalar el tablero de pedidos en celular/tableta como app a pantalla completa.
export default function manifest(): MetadataRoute.Manifest {
  return {
    name: "POP Perote — Pedidos",
    short_name: "POP Pedidos",
    description: "Tablero de pedidos para el equipo de POP Perote",
    start_url: "/staff/pedidos",
    scope: "/",
    display: "standalone",
    background_color: "#0D0D0D",
    theme_color: "#0D0D0D",
    icons: [
      { src: "/images/logopop.png", sizes: "1665x1665", type: "image/png", purpose: "any" },
    ],
  };
}
