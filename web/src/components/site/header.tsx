"use client";

import clsx from "clsx";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { isSignedIn } from "@/lib/client";
import { spotLabel, useCart, useI18n, useSpot } from "../providers";
import { Icon } from "../ui/icons";
import { Logo } from "./logo";

export function Header() {
  const { locale, dict } = useI18n();
  const { count } = useCart();
  const { spot } = useSpot();
  const pathname = usePathname();
  const router = useRouter();
  const [signedIn, setSignedIn] = useState(false);
  const [q, setQ] = useState("");

  // eslint-disable-next-line react-hooks/set-state-in-effect
  useEffect(() => setSignedIn(isSignedIn()), [pathname]);

  const other = locale === "ar" ? "en" : "ar";
  const switchHref = pathname.replace(/^\/(ar|en)/, `/${other}`);

  return (
    <header className="sticky top-0 z-30 border-b border-line/70 bg-cream/85 backdrop-blur-md">
      <div className="mx-auto flex h-16 max-w-6xl items-center gap-3 px-4">
        <Link href={`/${locale}`} className="shrink-0" aria-label={dict.brand.name}>
          <Logo />
        </Link>

        {spot && (
          <Link href={`/${locale}#address`} className="hidden max-w-48 items-center gap-1.5 truncate rounded-full bg-white px-3 py-1.5 text-sm ring-1 ring-line md:flex">
            <Icon name="pin" className="size-4 shrink-0 text-brand-600" />
            <span className="truncate">{spotLabel(spot, dict)}</span>
          </Link>
        )}

        <form
          className="relative ms-auto hidden w-full max-w-sm sm:block"
          onSubmit={(e) => {
            e.preventDefault();
            if (q.trim().length >= 2) router.push(`/${locale}/search?q=${encodeURIComponent(q.trim())}`);
          }}
        >
          <Icon name="search" className="pointer-events-none absolute start-3.5 top-1/2 size-4.5 -translate-y-1/2 text-muted" />
          <input value={q} onChange={(e) => setQ(e.target.value)} placeholder={dict.common.search} className="field h-10 rounded-full ps-10 text-sm" aria-label={dict.common.search} />
        </form>

        <nav className="ms-auto flex items-center gap-1 sm:ms-0">
          <Link href={switchHref} onClick={() => (document.cookie = `locale=${other}; path=/; max-age=31536000`)} className="rounded-full px-3 py-2 text-sm font-semibold hover:bg-sand" hrefLang={other}>
            {dict.nav.language}
          </Link>

          <Link href={`/${locale}/business`} className="hidden items-center gap-1.5 rounded-full px-3 py-2 text-sm font-semibold hover:bg-sand lg:flex">
            <Icon name="building" className="size-4.5" />
            {dict.business.navLink}
          </Link>

          <Link href={`/${locale}/${signedIn ? "orders" : "login"}`} className="hidden items-center gap-1.5 rounded-full px-3 py-2 text-sm font-semibold hover:bg-sand sm:flex">
            <Icon name={signedIn ? "receipt" : "user"} className="size-4.5" />
            {signedIn ? dict.nav.orders : dict.nav.signIn}
          </Link>

          <Link href={`/${locale}/cart`} className="relative flex items-center gap-2 rounded-full bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700" aria-label={dict.nav.cart}>
            <Icon name="cart" className="size-4.5" />
            <span className="hidden sm:inline">{dict.nav.cart}</span>
            {count > 0 && <span className="grid min-w-5 place-items-center rounded-full bg-white px-1 text-xs font-bold text-brand-700">{count}</span>}
          </Link>
        </nav>
      </div>
    </header>
  );
}

/** Thumb-reachable navigation on phones. */
export function BottomNav() {
  const { locale, dict } = useI18n();
  const pathname = usePathname();
  const { count } = useCart();

  const items = [
    { href: `/${locale}`, icon: "home" as const, label: dict.nav.home, exact: true },
    { href: `/${locale}/search`, icon: "search" as const, label: dict.search.title },
    { href: `/${locale}/cart`, icon: "cart" as const, label: dict.nav.cart, badge: count },
    { href: `/${locale}/orders`, icon: "receipt" as const, label: dict.nav.orders },
    { href: `/${locale}/account`, icon: "user" as const, label: dict.nav.account },
  ];

  return (
    <nav className="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur sm:hidden">
      <ul className="grid grid-cols-5">
        {items.map((item) => {
          const active = item.exact ? pathname === item.href : pathname.startsWith(item.href);
          return (
            <li key={item.href}>
              <Link href={item.href} className={clsx("relative flex flex-col items-center gap-0.5 py-2 text-[0.7rem] font-semibold", active ? "text-brand-700" : "text-muted")}>
                <Icon name={item.icon} className="size-5.5" />
                {item.label}
                {!!item.badge && <span className="absolute top-1 start-1/2 ms-2 grid min-w-4 place-items-center rounded-full bg-brand-600 px-1 text-[0.6rem] text-white">{item.badge}</span>}
              </Link>
            </li>
          );
        })}
      </ul>
    </nav>
  );
}
