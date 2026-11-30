import AsyncStorage from "@react-native-async-storage/async-storage";
import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from "react";
import { Alert, Platform } from "react-native";
import { applyDirection, getDict, initialLocale, type Dict, type Locale } from "@/i18n";
import { api, setApiLocale, setSignedOutHandler } from "./api";
import { APP_SCOPE, MODES, type Mode } from "./config";
import { disconnectEcho } from "./echo";
import { storage, type Tokens } from "./storage";
import type { User } from "./types";

// ---- Cart (customer app; one kitchen per cart) ---------------------------

export type CartItem = {
  key: string;
  dish_id: number;
  name: string;
  photo: string | null;
  unit_price: number;
  options: { id: number; name: string; price: number }[];
  quantity: number;
  notes: string;
};
export type Cart = { kitchen: { id: number; slug: string; name: string } | null; items: CartItem[] };
export type Spot = { lat: number; lng: number; label: string; addressId?: number };

type Session = {
  ready: boolean;
  locale: Locale;
  dict: Dict;
  setLocale: (l: Locale) => Promise<void>;
  user: User | null;
  signedIn: boolean;
  refreshUser: () => Promise<void>;
  requestCode: (phone: string) => Promise<{ is_new_user: boolean; resend_in: number }>;
  verifyCode: (phone: string, code: string, name?: string, mode?: Mode) => Promise<Mode>;
  signOut: () => Promise<void>;
  /** Current mode of the single app (customer, kitchen or driver). */
  mode: Mode;
  setMode: (m: Mode) => void;
  /** Mode the app opens in, saved to the account (Account tab). */
  setDefaultMode: (m: Mode) => Promise<void>;
  cart: Cart;
  addToCart: (kitchen: NonNullable<Cart["kitchen"]>, item: Omit<CartItem, "key">, replace?: boolean) => "added" | "other_kitchen";
  setQuantity: (key: string, qty: number) => void;
  clearCart: () => void;
  spot: Spot | null;
  setSpot: (s: Spot | null) => void;
};

const Ctx = createContext<Session | null>(null);

export const useSession = () => {
  const s = useContext(Ctx);
  if (!s) throw new Error("useSession must be used inside <SessionProvider>");
  return s;
};

const emptyCart: Cart = { kitchen: null, items: [] };
const keyOf = (i: Omit<CartItem, "key">) => `${i.dish_id}:${i.options.map((o) => o.id).sort().join(",")}:${i.notes.trim()}`;

export function SessionProvider({ children }: { children: ReactNode }) {
  const [ready, setReady] = useState(false);
  const [locale, setLocaleState] = useState<Locale>("ar");
  const [user, setUser] = useState<User | null>(null);
  const [cart, setCart] = useState<Cart>(emptyCart);
  const [spot, setSpotState] = useState<Spot | null>(null);
  const [mode, setModeState] = useState<Mode>("customer");

  const setMode = useCallback((m: Mode) => {
    setModeState(m);
    AsyncStorage.setItem("mb.mode", m);
  }, []);

  const refreshUser = useCallback(async (): Promise<User | null> => {
    try {
      const r = await api<{ data: User }>("me");
      setUser(r.data);
      return r.data;
    } catch {
      setUser(null);
      return null;
    }
  }, []);

  // Boot: language, tokens, saved cart and spot
  useEffect(() => {
    (async () => {
      const l = initialLocale(await storage.locale());
      setLocaleState(l);
      setApiLocale(l);
      applyDirection(l);

      const [savedCart, savedSpot] = await Promise.all([AsyncStorage.getItem("mb.cart"), AsyncStorage.getItem("mb.spot")]);
      if (savedCart) setCart(JSON.parse(savedCart));
      if (savedSpot) setSpotState(JSON.parse(savedSpot));

      // Signed in: open in the default mode from the profile; otherwise the last one used
      const savedMode = (await AsyncStorage.getItem("mb.mode")) as Mode | null;
      const me = (await storage.tokens()).access ? await refreshUser() : null;
      const start = me?.default_mode ?? savedMode;
      setModeState(me && start && MODES.includes(start) ? start : "customer");
      setReady(true);
    })();

    setSignedOutHandler(() => setUser(null));
  }, [refreshUser]);

  const setLocale = useCallback(async (l: Locale) => {
    await storage.setLocale(l);
    setLocaleState(l);
    setApiLocale(l);
    if (applyDirection(l)) {
      const d = getDict(l);
      Alert.alert(d.app.restartTitle, d.app.restartBody);
    }
  }, []);

  const saveCart = useCallback((next: Cart) => {
    setCart(next);
    AsyncStorage.setItem("mb.cart", JSON.stringify(next));
  }, []);

  const value = useMemo<Session>(
    () => ({
      ready,
      locale,
      dict: getDict(locale),
      setLocale,
      user,
      signedIn: !!user,
      refreshUser: async () => {
        await refreshUser();
      },
      requestCode: (phone) => api("auth/otp/request", { body: { phone }, auth: false }),
      verifyCode: async (phone, code, name, chosen) => {
        const res = await api<Tokens & { user: User }>("auth/otp/verify", {
          auth: false,
          body: { phone, code, name: name || undefined, app: APP_SCOPE, platform: Platform.OS, device_id: await storage.deviceId(), locale },
        });
        await storage.saveTokens(res);
        setUser(res.user);
        // The mode picked on the login screen wins; otherwise the account's default
        const next = chosen ?? res.user.default_mode ?? "customer";
        setMode(next);
        return next;
      },
      signOut: async () => {
        await api("auth/logout", { body: { device_id: await storage.deviceId() } }).catch(() => null);
        await storage.clearTokens();
        disconnectEcho();
        setUser(null);
        setMode("customer");
      },
      mode,
      setMode,
      setDefaultMode: async (m) => {
        const r = await api<{ data: User }>("me", { body: { default_mode: m } });
        setUser((u) => (u ? { ...u, default_mode: r.data.default_mode } : u));
      },
      cart,
      addToCart: (kitchen, item, replace) => {
        if (!replace && cart.kitchen && cart.kitchen.id !== kitchen.id && cart.items.length) return "other_kitchen";
        const key = keyOf(item);
        const base = replace ? [] : cart.items;
        const exists = base.find((i) => i.key === key);
        const items = exists ? base.map((i) => (i.key === key ? { ...i, quantity: Math.min(50, i.quantity + item.quantity) } : i)) : [...base, { ...item, key }];
        saveCart({ kitchen, items });
        return "added";
      },
      setQuantity: (key, qty) => {
        const items = qty <= 0 ? cart.items.filter((i) => i.key !== key) : cart.items.map((i) => (i.key === key ? { ...i, quantity: qty } : i));
        saveCart(items.length ? { ...cart, items } : emptyCart);
      },
      clearCart: () => saveCart(emptyCart),
      spot,
      setSpot: (s) => {
        setSpotState(s);
        AsyncStorage.setItem("mb.spot", JSON.stringify(s));
      },
    }),
    [ready, locale, setLocale, user, refreshUser, cart, saveCart, spot, mode, setMode],
  );

  return <Ctx value={value}>{children}</Ctx>;
}
