import { getLocales } from "expo-localization";
import { I18nManager } from "react-native";
import ar from "./ar";
import en, { type Dictionary } from "./en";
import { mobileAr, mobileEn, type MobileDictionary } from "./mobile";

export type Locale = "ar" | "en";
export type Dict = Dictionary & { app: MobileDictionary };

const dictionaries: Record<Locale, Dict> = {
  ar: { ...ar, app: mobileAr },
  en: { ...en, app: mobileEn },
};

export const getDict = (l: Locale) => dictionaries[l];

/** Saved choice, else the phone's language, else Arabic. */
export function initialLocale(saved: string | null): Locale {
  if (saved === "ar" || saved === "en") return saved;
  const device = getLocales()[0]?.languageCode;
  return device === "en" ? "en" : "ar";
}

/** RN flips layout direction only after a restart; returns true when a restart is needed. */
export function applyDirection(locale: Locale): boolean {
  const rtl = locale === "ar";
  I18nManager.allowRTL(true);
  if (I18nManager.isRTL !== rtl) {
    I18nManager.forceRTL(rtl);
    return true;
  }
  return false;
}

export function t(text: string, vars: Record<string, string | number> = {}) {
  return text.replace(/\{(\w+)\}/g, (_, k) => String(vars[k] ?? `{${k}}`));
}
