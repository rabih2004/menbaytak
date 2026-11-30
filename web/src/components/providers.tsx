"use client";

import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from "react";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n";
import { ToastProvider } from "./ui/overlay";

// ---- Locale & dictionary ------------------------------------------------

const I18nContext = createContext<{ locale: Locale; dict: Dictionary } | null>(null);

export function useI18n() {
  const ctx = useContext(I18nContext);
  if (!ctx) throw new Error("useI18n must be used inside <Providers>");
  return ctx;
}

// ---- Cart (one kitchen per cart, persisted in this browser) -------------

export type CartOption = { id: number; name: string; price: number };

export type CartItem = {
  key: string;
  dish_id: number;
  name: string;
  photo: string | null;
  unit_price: number;
  options: CartOption[];
  quantity: number;
  notes: string;
};

export type Cart = { kitchen: { id: number; slug: string; name: string } | null; items: CartItem[] };

type CartApi = {
  cart: Cart;
  count: number;
  subtotal: number;
  add: (kitchen: NonNullable<Cart["kitchen"]>, item: Omit<CartItem, "key">) => "added" | "other_kitchen";
  replaceWith: (kitchen: NonNullable<Cart["kitchen"]>, item: Omit<CartItem, "key">) => void;
  setQuantity: (key: string, quantity: number) => void;
  clear: () => void;
  load: (cart: Cart) => void;
};

const CartContext = createContext<CartApi | null>(null);
const CART_KEY = "mb_cart";
const empty: Cart = { kitchen: null, items: [] };

const itemKey = (i: Omit<CartItem, "key">) => `${i.dish_id}:${i.options.map((o) => o.id).sort().join(",")}:${i.notes.trim()}`;

export function useCart() {
  const ctx = useContext(CartContext);
  if (!ctx) throw new Error("useCart must be used inside <Providers>");
  return ctx;
}

// ---- Delivery location ---------------------------------------------------

/** label: a saved address name; empty for a pin dropped on the map (shown via spotLabel in the page language). */
export type Spot = { lat: number; lng: number; label: string; addressId?: number };

/** Older versions stored the translated "Pick on the map" text as the label. */
const LEGACY_PIN_LABELS = ["Pick on the map", "اختر على الخريطة"];

export function spotLabel(spot: Spot, dict: Dictionary): string {
  return spot.label && !LEGACY_PIN_LABELS.includes(spot.label) ? spot.label : dict.home.pinnedLocation;
}

const LocationContext = createContext<{ spot: Spot | null; setSpot: (s: Spot | null) => void } | null>(null);
const SPOT_KEY = "mb_spot";

export function useSpot() {
  const ctx = useContext(LocationContext);
  if (!ctx) throw new Error("useSpot must be used inside <Providers>");
  return ctx;
}

function readStorage<T>(key: string, fallback: T): T {
  try {
    const raw = localStorage.getItem(key);
    return raw ? (JSON.parse(raw) as T) : fallback;
  } catch {
    return fallback;
  }
}

function writeStorage(key: string, value: unknown) {
  try {
    localStorage.setItem(key, JSON.stringify(value));
  } catch {
    /* private mode / quota: the session still works in memory */
  }
}

export function Providers({ locale, dict, children }: { locale: Locale; dict: Dictionary; children: ReactNode }) {
  const [cart, setCart] = useState<Cart>(empty);
  const [spot, setSpotState] = useState<Spot | null>(null);

  useEffect(() => {
    // Hydrate from storage after mount so server and client render the same first frame
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setCart(readStorage(CART_KEY, empty));
    setSpotState(readStorage<Spot | null>(SPOT_KEY, null));

    const sync = (e: StorageEvent) => {
      if (e.key === CART_KEY) setCart(readStorage(CART_KEY, empty));
    };
    window.addEventListener("storage", sync);
    return () => window.removeEventListener("storage", sync);
  }, []);

  const save = useCallback((next: Cart) => {
    setCart(next);
    writeStorage(CART_KEY, next);
  }, []);

  const cartApi = useMemo<CartApi>(() => {
    const add: CartApi["add"] = (kitchen, item) => {
      if (cart.kitchen && cart.kitchen.id !== kitchen.id && cart.items.length) return "other_kitchen";

      const key = itemKey(item);
      const existing = cart.items.find((i) => i.key === key);
      const items = existing
        ? cart.items.map((i) => (i.key === key ? { ...i, quantity: Math.min(50, i.quantity + item.quantity) } : i))
        : [...cart.items, { ...item, key }];

      save({ kitchen, items });
      return "added";
    };

    return {
      cart,
      count: cart.items.reduce((n, i) => n + i.quantity, 0),
      subtotal: cart.items.reduce((s, i) => s + (i.unit_price + i.options.reduce((o, v) => o + v.price, 0)) * i.quantity, 0),
      add,
      replaceWith: (kitchen, item) => save({ kitchen, items: [{ ...item, key: itemKey(item) }] }),
      setQuantity: (key, quantity) => {
        const items = quantity <= 0 ? cart.items.filter((i) => i.key !== key) : cart.items.map((i) => (i.key === key ? { ...i, quantity } : i));
        save(items.length ? { ...cart, items } : empty);
      },
      clear: () => save(empty),
      load: save,
    };
  }, [cart, save]);

  const setSpot = useCallback((s: Spot | null) => {
    setSpotState(s);
    writeStorage(SPOT_KEY, s);
  }, []);

  return (
    <I18nContext value={{ locale, dict }}>
      <LocationContext value={{ spot, setSpot }}>
        <CartContext value={cartApi}>
          <ToastProvider>{children}</ToastProvider>
        </CartContext>
      </LocationContext>
    </I18nContext>
  );
}
