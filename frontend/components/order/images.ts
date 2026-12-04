/** Devuelve la ruta de la foto del producto, o null si no tiene una propia. */
export const productImageSrc = (img?: string | null): string | null => {
  if (!img) return null;
  if (img.startsWith("http") || img.startsWith("/")) return img;
  return `/storage/${img}`;
};
