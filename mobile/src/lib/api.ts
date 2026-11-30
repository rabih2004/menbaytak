import { Platform } from "react-native";
import { API_URL, APP_SCOPE } from "./config";
import { storage, type Tokens } from "./storage";

export class ApiError extends Error {
  constructor(
    public status: number,
    message: string,
    public errors: Record<string, string[]> = {},
  ) {
    super(message);
  }

  /** First validation message, or the general message. */
  get first(): string {
    return Object.values(this.errors)[0]?.[0] ?? this.message;
  }
}

let locale = "ar";
let onSignedOut: () => void = () => {};
let refreshing: Promise<string | null> | null = null;

export const setApiLocale = (l: string) => (locale = l);
export const setSignedOutHandler = (fn: () => void) => (onSignedOut = fn);

/** Single-flight refresh: concurrent 401s wait for one refresh call. */
async function refresh(): Promise<string | null> {
  refreshing ??= (async () => {
    const { refresh: token } = await storage.tokens();
    if (!token) return null;

    const res = await fetch(`${API_URL}/api/v1/auth/refresh`, {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json" },
      body: JSON.stringify({ refresh_token: token, device_id: await storage.deviceId() }),
    });

    if (!res.ok) {
      await storage.clearTokens();
      onSignedOut();
      return null;
    }

    const tokens = (await res.json()) as Tokens;
    await storage.saveTokens(tokens);
    return tokens.access_token;
  })().finally(() => {
    refreshing = null;
  });

  return refreshing;
}

type Options = { method?: string; body?: unknown; form?: FormData; auth?: boolean };

export async function api<T = unknown>(path: string, { method, body, form, auth = true }: Options = {}): Promise<T> {
  const url = `${API_URL}/api/v1/${path.replace(/^\//, "")}`;

  const call = async (token: string | null) => {
    const headers: Record<string, string> = { Accept: "application/json", "Accept-Language": locale, "X-App": APP_SCOPE };
    if (token) headers.Authorization = `Bearer ${token}`;
    if (body !== undefined && !form) headers["Content-Type"] = "application/json";

    return fetch(url, {
      method: method ?? (body !== undefined || form ? "POST" : "GET"),
      headers,
      body: form ?? (body !== undefined ? JSON.stringify(body) : undefined),
    });
  };

  let token = auth ? (await storage.tokens()).access : null;
  let res = await call(token);

  if (res.status === 401 && auth) {
    token = await refresh();
    if (token) res = await call(token);
  }

  if (res.status === 204) return undefined as T;

  const data = await res.json().catch(() => ({}));

  if (!res.ok) {
    throw new ApiError(res.status, data.message ?? `HTTP ${res.status}`, data.errors ?? {});
  }

  return data as T;
}

/** Builds a multipart file part from a local image URI (camera or library). */
export function filePart(uri: string, name = "photo.jpg"): Blob {
  const type = name.endsWith(".png") ? "image/png" : "image/jpeg";
  return { uri: Platform.OS === "ios" ? uri.replace("file://", "") : uri, name, type } as unknown as Blob;
}
