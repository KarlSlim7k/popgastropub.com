import { CartItem, ActiveOrderRecord } from './order-types';

const CART_KEY = 'pop_cart_items';
const ACTIVE_ORDERS_KEY = 'pop_active_orders';

export function getCartItems(): CartItem[] {
  if (typeof window === 'undefined') return [];
  try {
    const raw = localStorage.getItem(CART_KEY);
    return raw ? JSON.parse(raw) : [];
  } catch {
    return [];
  }
}

export function saveCartItems(items: CartItem[]): void {
  if (typeof window === 'undefined') return;
  localStorage.setItem(CART_KEY, JSON.stringify(items));
  window.dispatchEvent(new Event('pop_cart_updated'));
}

export function clearCart(): void {
  if (typeof window === 'undefined') return;
  localStorage.removeItem(CART_KEY);
  window.dispatchEvent(new Event('pop_cart_updated'));
}

export function getActiveOrders(): ActiveOrderRecord[] {
  if (typeof window === 'undefined') return [];
  try {
    const raw = localStorage.getItem(ACTIVE_ORDERS_KEY);
    return raw ? JSON.parse(raw) : [];
  } catch {
    return [];
  }
}

export function saveActiveOrder(order: ActiveOrderRecord): void {
  if (typeof window === 'undefined') return;
  const current = getActiveOrders();
  // Avoid duplicates
  const filtered = current.filter(o => o.folio !== order.folio);
  const updated = [order, ...filtered].slice(0, 5); // Keep last 5 active orders
  localStorage.setItem(ACTIVE_ORDERS_KEY, JSON.stringify(updated));
}
