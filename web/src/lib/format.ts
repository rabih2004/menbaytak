import type { Locale } from "@/i18n/config";
import type { Price } from "./types";

export const usd = (amount: number | string | null | undefined) => `$${Number(amount ?? 0).toFixed(2)}`;

export const lbp = (amount: number | null | undefined, locale: Locale) =>
  amount == null ? null : `${new Intl.NumberFormat(locale === "ar" ? "ar-LB" : "en-US").format(Math.round(amount))} ${locale === "ar" ? "ل.ل." : "LBP"}`;

export const priceText = (price: Price | null | undefined) => (price ? usd(price.amount) : "");

export function time(iso: string | null | undefined, locale: Locale) {
  if (!iso) return "";
  return new Intl.DateTimeFormat(locale === "ar" ? "ar-LB" : "en-GB", { hour: "2-digit", minute: "2-digit" }).format(new Date(iso));
}

export function dateTime(iso: string | null | undefined, locale: Locale) {
  if (!iso) return "";
  return new Intl.DateTimeFormat(locale === "ar" ? "ar-LB" : "en-GB", { day: "numeric", month: "short", hour: "2-digit", minute: "2-digit" }).format(new Date(iso));
}

/** Deterministic warm colour for placeholder art when a kitchen or dish has no photo. */
export function placeholderHue(seed: string | number) {
  const s = String(seed);
  let hash = 0;
  for (let i = 0; i < s.length; i++) hash = (hash * 31 + s.charCodeAt(i)) | 0;
  const hues = [18, 28, 38, 12, 95, 160, 340];
  return hues[Math.abs(hash) % hues.length];
}
