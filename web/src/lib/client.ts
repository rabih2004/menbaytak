"use client";

/** Browser-side API calls. Everything goes through the BFF so tokens never touch page scripts. */

export class ClientApiError extends Error {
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

function currentLocale(): string {
  if (typeof document === "undefined") return "ar";
  return document.documentElement.lang || "ar";
}

export async function api<T = unknown>(path: string, init: { method?: string; body?: unknown; form?: FormData } = {}): Promise<T> {
  const headers: Record<string, string> = { Accept: "application/json", "Accept-Language": currentLocale() };
  let body: BodyInit | undefined;

  if (init.form) {
    body = init.form;
  } else if (init.body !== undefined) {
    headers["Content-Type"] = "application/json";
    body = JSON.stringify(init.body);
  }

  const res = await fetch(`/api/bff/${path.replace(/^\//, "")}`, {
    method: init.method ?? (body ? "POST" : "GET"),
    headers,
    body,
  });

  if (res.status === 204) return undefined as T;

  const data = await res.json().catch(() => ({}));

  if (!res.ok) {
    throw new ClientApiError(res.status, data.message ?? res.statusText, data.errors ?? {});
  }

  return data as T;
}

export async function auth<T = unknown>(action: "request" | "verify" | "social" | "logout", body: unknown = {}): Promise<T> {
  const res = await fetch(`/api/auth/${action}`, {
    method: "POST",
    headers: { "Content-Type": "application/json", Accept: "application/json", "Accept-Language": currentLocale() },
    body: JSON.stringify(body),
  });

  const data = await res.json().catch(() => ({}));

  if (!res.ok) {
    throw new ClientApiError(res.status, data.message ?? res.statusText, data.errors ?? {});
  }

  return data as T;
}

export const isSignedIn = () => typeof document !== "undefined" && document.cookie.split("; ").some((c) => c === "mb_in=1");
