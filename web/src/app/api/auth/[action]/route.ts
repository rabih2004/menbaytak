import { NextResponse, type NextRequest } from "next/server";
import { accessToken, backendUrl, clearTokens, deviceId, forwardedFor, saveTokens, type TokenSet } from "@/lib/session";

/**
 * Sign-in for the website and kitchen dashboard.
 *   POST /api/auth/request { phone }
 *   POST /api/auth/verify  { phone, code, name? }       → sets httpOnly token cookies
 *   POST /api/auth/social  { provider, id_token, name? } → same, plus needs_phone
 *   POST /api/auth/logout
 */
export async function POST(request: NextRequest, ctx: RouteContext<"/api/auth/[action]">) {
  const { action } = await ctx.params;
  const input = await request.json().catch(() => ({}));
  const locale = request.headers.get("accept-language") ?? "ar";
  const headers = { "Content-Type": "application/json", Accept: "application/json", "Accept-Language": locale, ...forwardedFor(request.headers) };

  const device = async () => ({
    app: "web",
    platform: "web",
    device_id: await deviceId(),
    device_name: (request.headers.get("user-agent") ?? "Browser").slice(0, 100),
  });

  /** Signs in, keeps the tokens in cookies and returns everything except them. */
  const signIn = async (path: string, payload: Record<string, unknown>) => {
    const res = await fetch(`${backendUrl()}/api/v1/auth/${path}`, { method: "POST", headers, body: JSON.stringify(payload) });
    const body = await res.json();

    if (!res.ok) {
      return NextResponse.json(body, { status: res.status });
    }

    await saveTokens(body as TokenSet);

    return NextResponse.json({ user: body.user, is_new_user: body.is_new_user, needs_phone: body.needs_phone ?? false });
  };

  if (action === "request") {
    const res = await fetch(`${backendUrl()}/api/v1/auth/otp/request`, {
      method: "POST",
      headers,
      body: JSON.stringify({ phone: input.phone }),
    });

    return NextResponse.json(await res.json(), { status: res.status });
  }

  if (action === "verify") {
    return signIn("otp/verify", {
      phone: input.phone,
      code: input.code,
      name: input.name || undefined,
      locale: locale.startsWith("en") ? "en" : "ar",
      ...(await device()),
    });
  }

  if (action === "social") {
    return signIn("social", {
      provider: input.provider,
      id_token: input.id_token,
      name: input.name || undefined,
      ...(await device()),
    });
  }

  if (action === "logout") {
    const token = await accessToken();

    if (token) {
      await fetch(`${backendUrl()}/api/v1/auth/logout`, {
        method: "POST",
        headers: { ...headers, Authorization: `Bearer ${token}` },
        body: JSON.stringify({ device_id: await deviceId() }),
      }).catch(() => null);
    }

    await clearTokens();

    return NextResponse.json({ ok: true });
  }

  return NextResponse.json({ message: "Not found" }, { status: 404 });
}
