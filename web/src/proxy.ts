import { NextResponse, type NextRequest } from "next/server";
import { defaultLocale, isLocale, locales } from "@/i18n/config";

/** Every page lives under /ar or /en. Picks the visitor's language on first visit. */
export function proxy(request: NextRequest) {
  const { pathname } = request.nextUrl;
  const first = pathname.split("/")[1] ?? "";

  if (isLocale(first)) {
    return NextResponse.next();
  }

  const saved = request.cookies.get("locale")?.value;
  const preferred = (request.headers.get("accept-language") ?? "")
    .split(",")
    .map((part) => part.split(";")[0].trim().slice(0, 2))
    .find((code) => (locales as readonly string[]).includes(code));

  const locale = saved && isLocale(saved) ? saved : preferred ?? defaultLocale;

  request.nextUrl.pathname = `/${locale}${pathname === "/" ? "" : pathname}`;

  return NextResponse.redirect(request.nextUrl);
}

export const config = {
  matcher: ["/((?!api|_next|favicon|.*\\..*).*)"],
};
