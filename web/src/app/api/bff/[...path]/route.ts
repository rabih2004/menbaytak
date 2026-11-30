import { NextResponse, type NextRequest } from "next/server";
import { accessToken, backendUrl, forwardedFor, refreshTokens } from "@/lib/session";

/**
 * Backend-for-frontend: browser code calls /api/bff/<path>; this handler attaches the
 * token from the httpOnly cookie, refreshes it when expired, and forwards to Laravel.
 */
async function forward(request: NextRequest, ctx: RouteContext<"/api/bff/[...path]">) {
  const { path } = await ctx.params;
  const url = `${backendUrl()}/api/v1/${path.map(encodeURIComponent).join("/")}${request.nextUrl.search}`;
  const hasBody = !["GET", "HEAD"].includes(request.method);
  const body = hasBody ? await request.arrayBuffer() : undefined;

  const call = (token?: string) => {
    const headers = new Headers({ Accept: "application/json", "X-App": "web", ...forwardedFor(request.headers) });
    const contentType = request.headers.get("content-type");
    if (contentType) headers.set("Content-Type", contentType);
    headers.set("Accept-Language", request.headers.get("accept-language") ?? "ar");
    if (token) headers.set("Authorization", `Bearer ${token}`);

    return fetch(url, { method: request.method, headers, body, cache: "no-store" });
  };

  let token = await accessToken();
  if (!token) token = (await refreshTokens()) ?? undefined;

  let res = await call(token);

  if (res.status === 401 && token) {
    const fresh = await refreshTokens();
    if (fresh) res = await call(fresh);
  }

  return new NextResponse(res.status === 204 ? null : await res.arrayBuffer(), {
    status: res.status,
    headers: { "Content-Type": res.headers.get("content-type") ?? "application/json" },
  });
}

export { forward as GET, forward as POST, forward as PUT, forward as PATCH, forward as DELETE };
