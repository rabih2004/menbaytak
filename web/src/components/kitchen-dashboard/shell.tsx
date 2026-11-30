"use client";

import clsx from "clsx";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from "react";
import { LoginForm } from "../site/login-form";
import { Logo } from "../site/logo";
import { useI18n } from "../providers";
import { Button } from "../ui/button";
import { Icon, type IconName } from "../ui/icons";
import { Badge, Spinner } from "../ui/misc";
import { useToast } from "../ui/overlay";
import { api, auth, ClientApiError, isSignedIn } from "@/lib/client";
import type { Kitchen } from "@/lib/types";

export type MyKitchen = Kitchen & {
  status?: string;
  subscription?: unknown;
};

const KitchenContext = createContext<{ kitchen: MyKitchen; reload: () => Promise<void> } | null>(null);

export function useMyKitchen() {
  const ctx = useContext(KitchenContext);
  if (!ctx) throw new Error("useMyKitchen must be used inside the kitchen dashboard");
  return ctx;
}

/** Gate + layout for the kitchen dashboard: sign-in, onboarding, then the sidebar app. */
export function KitchenShell({ children }: { children: ReactNode }) {
  const { locale, dict } = useI18n();
  const router = useRouter();
  const [state, setState] = useState<"loading" | "signed-out" | "no-kitchen" | "ready">("loading");
  const [kitchen, setKitchen] = useState<MyKitchen | null>(null);

  const reload = useCallback(async () => {
    try {
      const r = await api<{ data: MyKitchen }>("kitchen?translations=1");
      setKitchen(r.data);
      setState("ready");
    } catch (e) {
      if (e instanceof ClientApiError && e.status === 404) setState("no-kitchen");
      else if (e instanceof ClientApiError && (e.status === 401 || e.status === 403)) setState("signed-out");
      else throw e;
    }
  }, []);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    if (!isSignedIn()) setState("signed-out");
    else reload();
  }, [reload]);

  if (state === "loading") {
    return <div className="grid min-h-dvh place-items-center text-brand-600"><Spinner className="size-8" /></div>;
  }

  if (state === "signed-out") {
    return (
      <div className="grid min-h-dvh place-items-center bg-gradient-to-b from-brand-50 to-cream px-4">
        <div className="card w-full max-w-md p-8">
          <div className="mb-6 flex flex-col items-center text-center">
            <Logo />
            <h1 className="mt-4 text-2xl font-bold">{dict.dashboard.title}</h1>
            <p className="mt-1 text-sm text-muted">{dict.auth.subtitle}</p>
          </div>
          <LoginForm onSignedIn={() => { setState("loading"); reload(); }} />
        </div>
      </div>
    );
  }

  if (state === "no-kitchen") {
    return <CreateStore onCreated={reload} />;
  }

  return (
    <KitchenContext value={{ kitchen: kitchen!, reload }}>
      <div className="min-h-dvh lg:grid lg:grid-cols-[16rem_1fr]">
        <Sidebar
          kitchen={kitchen!}
          onSignOut={async () => {
            await auth("logout");
            router.replace(`/${locale}`);
          }}
        />
        <div className="min-w-0 pb-24 lg:pb-0">{children}</div>
      </div>
    </KitchenContext>
  );
}

function Sidebar({ kitchen, onSignOut }: { kitchen: MyKitchen; onSignOut: () => void }) {
  const { locale, dict } = useI18n();
  const pathname = usePathname();
  const base = `/${locale}/kitchen`;

  const links: { href: string; icon: IconName; label: string; exact?: boolean }[] = [
    { href: base, icon: "bell", label: dict.dashboard.board, exact: true },
    { href: `${base}/orders`, icon: "receipt", label: dict.dashboard.history },
    { href: `${base}/menu`, icon: "menu", label: dict.dashboard.menu },
    { href: `${base}/store`, icon: "store", label: dict.dashboard.profile },
    { href: `${base}/reports`, icon: "chart", label: dict.dashboard.reports },
    { href: `${base}/reviews`, icon: "star", label: dict.dashboard.reviews },
    { href: `${base}/billing`, icon: "wallet", label: dict.dashboard.billing },
  ];

  const isActive = (l: (typeof links)[number]) => (l.exact ? pathname === l.href : pathname.startsWith(l.href));
  const status = (kitchen as { status?: string }).status;

  return (
    <>
      <aside className="sticky top-0 hidden h-dvh flex-col border-e border-line bg-white lg:flex">
        <div className="border-b border-line p-5">
          <Link href={`/${locale}`}><Logo /></Link>
          <p className="mt-4 truncate font-bold">{kitchen.name}</p>
          {status && status !== "approved" && <Badge tone="saffron" className="mt-1">{status}</Badge>}
        </div>
        <nav className="flex-1 space-y-1 p-3">
          {links.map((l) => (
            <Link key={l.href} href={l.href} className={clsx("flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition", isActive(l) ? "bg-brand-50 text-brand-700" : "text-muted hover:bg-sand hover:text-ink")}>
              <Icon name={l.icon} className="size-5" />
              {l.label}
            </Link>
          ))}
        </nav>
        <div className="space-y-1 border-t border-line p-3">
          <Link href={pathname.replace(/^\/(ar|en)/, `/${locale === "ar" ? "en" : "ar"}`)} className="flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold text-muted hover:bg-sand">
            <Icon name="globe" className="size-5" />
            {dict.nav.language}
          </Link>
          <button onClick={onSignOut} className="flex w-full items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold text-muted hover:bg-sand">
            <Icon name="back" className="size-5 rtl:rotate-180" />
            {dict.nav.signOut}
          </button>
        </div>
      </aside>

      <nav className="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-white pb-[env(safe-area-inset-bottom)] lg:hidden">
        <ul className="grid grid-cols-5">
          {links.slice(0, 5).map((l) => (
            <li key={l.href}>
              <Link href={l.href} className={clsx("flex flex-col items-center gap-0.5 py-2 text-[0.68rem] font-semibold", isActive(l) ? "text-brand-700" : "text-muted")}>
                <Icon name={l.icon} className="size-5" />
                {l.label}
              </Link>
            </li>
          ))}
        </ul>
      </nav>
    </>
  );
}

export function PageHeader({ title, children }: { title: string; children?: ReactNode }) {
  return (
    <div className="sticky top-0 z-20 flex flex-wrap items-center justify-between gap-3 border-b border-line bg-cream/90 px-4 py-4 backdrop-blur sm:px-8">
      <h1 className="font-sans text-xl font-bold sm:text-2xl">{title}</h1>
      <div className="flex flex-wrap items-center gap-2">{children}</div>
    </div>
  );
}

function CreateStore({ onCreated }: { onCreated: () => void }) {
  const { dict } = useI18n();
  const toast = useToast();
  const [name, setName] = useState({ ar: "", en: "" });
  const [busy, setBusy] = useState(false);

  const create = () => {
    setBusy(true);
    navigator.geolocation?.getCurrentPosition(
      (p) => submit(p.coords.latitude, p.coords.longitude),
      () => submit(33.8938, 35.5018), // Beirut centre; the cook adjusts the pin in Store settings
      { timeout: 8000 },
    );
  };

  const submit = async (lat: number, lng: number) => {
    try {
      await api("kitchen", { body: { name: { ar: name.ar, en: name.en || undefined }, lat, lng } });
      onCreated();
    } catch (e) {
      toast(e instanceof ClientApiError ? e.first : dict.common.error, "error");
      setBusy(false);
    }
  };

  return (
    <div className="grid min-h-dvh place-items-center bg-gradient-to-b from-brand-50 to-cream px-4">
      <div className="card w-full max-w-lg p-8">
        <span className="text-4xl">👩‍🍳</span>
        <h1 className="mt-3 text-3xl font-bold">{dict.dashboard.createStore}</h1>
        <p className="mt-2 text-muted">{dict.dashboard.createIntro}</p>
        <div className="mt-6 space-y-3">
          <input className="field" placeholder={`${dict.dashboard.storeName} · العربية`} value={name.ar} onChange={(e) => setName({ ...name, ar: e.target.value })} dir="rtl" />
          <input className="field" placeholder={`${dict.dashboard.storeName} · English (${dict.common.optional})`} value={name.en} onChange={(e) => setName({ ...name, en: e.target.value })} dir="ltr" />
          <Button size="lg" className="w-full" disabled={name.ar.trim().length < 2} loading={busy} onClick={create}>{dict.dashboard.createStore}</Button>
        </div>
      </div>
    </div>
  );
}
