import "server-only";
import { cookies } from "next/headers";

/**
 * Tokens from the Laravel API live in httpOnly cookies so page scripts can never read them.
 * A device id identifies this browser for refresh-token binding and remote sign-out.
 */
export const COOKIE = {
  access: "mb_at",
  refresh: "mb_rt",
  device: "mb_did",
  signedIn: "mb_in", // readable flag for UI only, carries no secret
} as const;

const secure = process.env.SESSION_COOKIE_SECURE === "true";

export type TokenSet = { access_token: string; refresh_token: string; expires_in: number };

export const backendUrl = () => (process.env.BACKEND_URL ?? "http://127.0.0.1:8010").replace(/\/$/, "");

/**
 * The visitor's IP for the API's rate limits and OTP abuse checks. Laravel trusts it only
 * when this server's address is in the API's TRUSTED_PROXIES.
 */
export function forwardedFor(headers: Headers): Record<string, string> {
  const ip = headers.get("x-forwarded-for")?.split(",")[0]?.trim() || headers.get("x-real-ip");
  return ip ? { "X-Forwarded-For": ip } : {};
}

export async function deviceId(): Promise<string> {
  const store = await cookies();
  let id = store.get(COOKIE.device)?.value;

  if (!id) {
    id = crypto.randomUUID();
    store.set(COOKIE.device, id, { httpOnly: true, secure, sameSite: "lax", path: "/", maxAge: 60 * 60 * 24 * 365 * 2 });
  }

  return id;
}

export async function saveTokens(tokens: TokenSet) {
  const store = await cookies();
  const base = { httpOnly: true, secure, sameSite: "lax" as const, path: "/" };

  store.set(COOKIE.access, tokens.access_token, { ...base, maxAge: tokens.expires_in });
  store.set(COOKIE.refresh, tokens.refresh_token, { ...base, maxAge: 60 * 60 * 24 * 30 });
  store.set(COOKIE.signedIn, "1", { ...base, httpOnly: false, maxAge: 60 * 60 * 24 * 30 });
}

export async function clearTokens() {
  const store = await cookies();
  store.delete(COOKIE.access);
  store.delete(COOKIE.refresh);
  store.delete(COOKIE.signedIn);
}

export async function accessToken() {
  return (await cookies()).get(COOKIE.access)?.value;
}

/** Exchanges the refresh token for a new pair. Returns the new access token or null. */
export async function refreshTokens(): Promise<string | null> {
  const store = await cookies();
  const refresh = store.get(COOKIE.refresh)?.value;

  if (!refresh) {
    return null;
  }

  const res = await fetch(`${backendUrl()}/api/v1/auth/refresh`, {
    method: "POST",
    headers: { "Content-Type": "application/json", Accept: "application/json" },
    body: JSON.stringify({ refresh_token: refresh, device_id: await deviceId() }),
    cache: "no-store",
  });

  if (!res.ok) {
    await clearTokens();
    return null;
  }

  const tokens = (await res.json()) as TokenSet;
  await saveTokens(tokens);

  return tokens.access_token;
}
