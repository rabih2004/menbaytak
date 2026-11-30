import "server-only";
import type { Locale } from "@/i18n/config";
import { accessToken, backendUrl, refreshTokens } from "./session";

export class ApiError extends Error {
  constructor(
    public status: number,
    message: string,
    public errors: Record<string, string[]> = {},
  ) {
    super(message);
  }
}

type Options = {
  locale?: Locale;
  /** Seconds to cache public data; 0 = always fresh. */
  revalidate?: number;
  tags?: string[];
};

/** Public catalogue data, cached and shared across visitors (SEO pages). */
export async function publicApi<T>(path: string, { locale = "ar", revalidate = 60, tags }: Options = {}): Promise<T> {
  const res = await fetch(`${backendUrl()}/api/v1${path}`, {
    headers: { Accept: "application/json", "Accept-Language": locale },
    next: { revalidate, tags },
  });

  if (!res.ok) {
    const body = await res.json().catch(() => ({}));
    throw new ApiError(res.status, body.message ?? res.statusText, body.errors);
  }

  return res.json() as Promise<T>;
}

/** Signed-in requests from Server Components (never cached). Returns null when signed out. */
export async function userApi<T>(path: string, locale: Locale = "ar"): Promise<T | null> {
  let token = await accessToken();

  if (!token) {
    token = (await refreshTokens()) ?? undefined;
    if (!token) return null;
  }

  const call = (bearer: string) =>
    fetch(`${backendUrl()}/api/v1${path}`, {
      headers: { Accept: "application/json", "Accept-Language": locale, Authorization: `Bearer ${bearer}` },
      cache: "no-store",
    });

  let res = await call(token);

  if (res.status === 401) {
    const fresh = await refreshTokens();
    if (!fresh) return null;
    res = await call(fresh);
  }

  if (res.status === 401 || res.status === 403) return null;

  if (!res.ok) {
    const body = await res.json().catch(() => ({}));
    throw new ApiError(res.status, body.message ?? res.statusText, body.errors);
  }

  return res.json() as Promise<T>;
}
