import ar from "./ar";
import en, { type Dictionary } from "./en";
import type { Locale } from "./config";

const dictionaries: Record<Locale, Dictionary> = { ar, en };

export const getDictionary = (locale: Locale): Dictionary => dictionaries[locale];

/** Replace {placeholders} in a dictionary string. */
export function t(text: string, vars: Record<string, string | number> = {}): string {
  return text.replace(/\{(\w+)\}/g, (_, key) => String(vars[key] ?? `{${key}}`));
}

export type { Dictionary };
