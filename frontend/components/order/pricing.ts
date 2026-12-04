import { OptionGroup, Product } from "./order-types";

/** Lo mínimo que un grupo obligatorio suma al precio (0 si es opcional). */
export function groupMinimum(group: OptionGroup): number {
  if (!group.requerido) return 0;
  return group.opciones
    .filter((option) => option.disponible !== false)
    .map((option) => option.precio_extra || 0)
    .sort((a, b) => a - b)
    .slice(0, Math.max(1, group.min_selecciones || 1))
    .reduce((sum, price) => sum + price, 0);
}

/**
 * Grupo que define el precio: el platillo no tiene precio propio y este grupo
 * obligatorio (ingrediente o paquete) lo pone. Los demás grupos son extras.
 */
export function definesPrice(product: Product, group: OptionGroup): boolean {
  return product.precio_efectivo <= 0 && groupMinimum(group) > 0;
}

export function hasPriceFromOptions(product: Product): boolean {
  return (product.grupos_opciones ?? []).some((group) => definesPrice(product, group));
}

/** Precio más bajo con el que se puede pedir el platillo. */
export function startingPrice(product: Product): number {
  return (product.grupos_opciones ?? []).reduce(
    (sum, group) => sum + groupMinimum(group),
    product.precio_efectivo
  );
}
