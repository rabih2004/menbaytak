/**
 * One Men Baytak app with three modes. Customer, kitchen and driver are screens of the same app;
 * the user switches between them (login screen, Account tab) and picks the mode it opens in.
 */
export type Mode = "customer" | "kitchen" | "driver";

export const MODES: Mode[] = ["customer", "kitchen", "driver"];

/** Laravel base URL; the API lives under /api/v1. */
export const API_URL = (process.env.EXPO_PUBLIC_API_URL ?? "http://10.0.2.2:8010").replace(/\/$/, "");

/** Token scope sent at sign-in: the mobile token opens customer, kitchen and driver endpoints. */
export const APP_SCOPE = "mobile";

/** Home screen of each mode. */
export const MODE_HOME = {
  customer: "/(customer)/(tabs)",
  kitchen: "/(kitchen)/(tabs)",
  driver: "/(driver)/(tabs)",
} as const satisfies Record<Mode, string>;
