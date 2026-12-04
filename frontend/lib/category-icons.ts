export const CATEGORY_ICONS = [
  "restaurant", "set_meal", "rice_bowl", "ramen_dining", "local_fire_department",
  "kebab_dining", "tapas", "lunch_dining", "bakery_dining", "icecream",
  "local_drink", "local_cafe", "local_bar", "wine_bar", "sports_bar",
  "takeout_dining", "fiber_new", "star", "eco", "sports_esports",
];

// Order matters: the first match wins.
const BY_KEYWORD: [RegExp, string][] = [
  [/nuevo/, "fiber_new"],
  [/sushi.*empanizado/, "local_fire_department"],
  [/especial/, "star"],
  [/exotico/, "eco"],
  [/sushi/, "set_meal"],
  [/japon|ramen/, "ramen_dining"],
  [/onigiri/, "rice_bowl"],
  [/snack/, "tapas"],
  [/alita|boneless/, "kebab_dining"],
  [/postre/, "icecream"],
  [/crepa/, "bakery_dining"],
  [/mixolog|coctel/, "local_bar"],
  [/bar\b/, "sports_bar"],
  [/bebida/, "local_drink"],
  [/charola/, "takeout_dining"],
  [/juego/, "sports_esports"],
];

/**
 * Icon for a menu category. `stored` is the category's `emoji` column: it is used
 * when it holds a Material Symbols name; legacy emoji values fall back to the name.
 */
export function categoryIcon(stored?: string | null, name = ""): string {
  if (stored && /^[a-z0-9_]+$/.test(stored)) return stored;
  const key = name.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();
  return BY_KEYWORD.find(([pattern]) => pattern.test(key))?.[1] ?? "restaurant";
}
