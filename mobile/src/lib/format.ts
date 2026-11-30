import type { Locale } from "@/i18n";

export const usd = (n: number | string | null | undefined) => `$${Number(n ?? 0).toFixed(2)}`;

export const lbp = (n: number | null | undefined, locale: Locale) =>
  n == null ? "" : `${Math.round(n).toLocaleString(locale === "ar" ? "ar-LB" : "en-US")} ${locale === "ar" ? "ل.ل." : "LBP"}`;

export function time(iso: string | null | undefined, locale: Locale) {
  if (!iso) return "";
  return new Date(iso).toLocaleTimeString(locale === "ar" ? "ar-LB" : "en-GB", { hour: "2-digit", minute: "2-digit" });
}

export function dateTime(iso: string | null | undefined, locale: Locale) {
  if (!iso) return "";
  return new Date(iso).toLocaleString(locale === "ar" ? "ar-LB" : "en-GB", { day: "numeric", month: "short", hour: "2-digit", minute: "2-digit" });
}

const hues = [18, 28, 38, 12, 95, 160, 340];

export function placeholderColor(seed: string | number) {
  const s = String(seed);
  let h = 0;
  for (let i = 0; i < s.length; i++) h = (h * 31 + s.charCodeAt(i)) | 0;
  return `hsl(${hues[Math.abs(h) % hues.length]}, 70%, 72%)`;
}
