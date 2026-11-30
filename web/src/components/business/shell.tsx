"use client";

import clsx from "clsx";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from "react";
import { LoginForm } from "../site/login-form";
import { Logo } from "../site/logo";
import { useI18n } from "../providers";
import { Icon, type IconName } from "../ui/icons";
import { Badge, Spinner } from "../ui/misc";
import { api, auth, ClientApiError, isSignedIn } from "@/lib/client";
import type { BusinessAccount } from "@/lib/types";
import { RegisterBusiness } from "./register";

type Ctx = {
  account: BusinessAccount;
  accounts: BusinessAccount[];
  reload: () => Promise<void>;
  select: (id: number) => void;
  isOwner: boolean;
  canOrder: boolean;
};

const BusinessContext = createContext<Ctx | null>(null);
const SELECTED_KEY = "mb_business";

export function useBusiness() {
  const ctx = useContext(BusinessContext);
  if (!ctx) throw new Error("useBusiness must be used inside the business portal");
  return ctx;
}

function storedId(): number | null {
  try {
    return Number(localStorage.getItem(SELECTED_KEY)) || null;
  } catch {
    return null;
  }
}

/** Gate + layout for the business portal: sign-in, registration, then the sidebar app. */
export function BusinessShell({ children }: { children: ReactNode }) {
  const { locale, dict } = useI18n();
  const router = useRouter();
  const [state, setState] = useState<"loading" | "signed-out" | "none" | "ready">("loading");
  const [accounts, setAccounts] = useState<BusinessAccount[]>([]);
  const [selected, setSelected] = useState<number | null>(null);

  const reload = useCallback(async () => {
    try {
      const r = await api<{ data: BusinessAccount[] }>("business");
      setAccounts(r.data);
      setSelected((cur) => {
        const want = cur ?? storedId();
        return r.data.find((a) => a.id === want)?.id ?? r.data[0]?.id ?? null;
      });
      setState(r.data.length ? "ready" : "none");
    } catch (e) {
      if (e instanceof ClientApiError && (e.status === 401 || e.status === 403)) setState("signed-out");
      else throw e;
    }
  }, []);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    if (!isSignedIn()) setState("signed-out");
    else reload();
  }, [reload]);

  const select = useCallback((id: number) => {
    setSelected(id);
    try {
      localStorage.setItem(SELECTED_KEY, String(id));
    } catch {
      /* private mode */
    }
  }, []);

  if (state === "loading") {
    return <div className="grid min-h-dvh place-items-center text-brand-600"><Spinner className="size-8" /></div>;
  }

  if (state === "signed-out") {
    return (
      <div className="grid min-h-dvh place-items-center bg-gradient-to-b from-brand-50 to-cream px-4">
        <div className="card w-full max-w-md p-8">
          <div className="mb-6 flex flex-col items-center text-center">
            <Logo />
            <h1 className="mt-4 text-2xl font-bold">{dict.business.signInTitle}</h1>
            <p className="mt-1 text-sm text-muted">{dict.auth.subtitle}</p>
          </div>
          <LoginForm onSignedIn={() => { setState("loading"); reload(); }} />
        </div>
      </div>
    );
  }

  if (state === "none") {
    return <RegisterBusiness onCreated={reload} />;
  }

  const account = accounts.find((a) => a.id === selected) ?? accounts[0];
  const ctx: Ctx = {
    account,
    accounts,
    reload,
    select,
    isOwner: account.my_role === "owner",
    canOrder: account.can_order,
  };

  return (
    <BusinessContext value={ctx}>
      <div className="min-h-dvh lg:grid lg:grid-cols-[16rem_1fr]">
        <Sidebar
          onSignOut={async () => {
            await auth("logout");
            router.replace(`/${locale}`);
          }}
        />
        <div className="min-w-0 pb-24 lg:pb-0">
          {account.status !== "active" && (
            <div className={clsx("px-4 py-3 text-sm sm:px-8", account.status === "pending" ? "bg-saffron-100" : "bg-rose-50 text-rose-700")}>
              {account.status === "pending" ? (
                <><b>{dict.business.pendingTitle}.</b> {dict.business.pendingText}</>
              ) : (
                dict.business.suspended
              )}
            </div>
          )}
          {children}
        </div>
      </div>
    </BusinessContext>
  );
}

function Sidebar({ onSignOut }: { onSignOut: () => void }) {
  const { locale, dict } = useI18n();
  const { account, accounts, select } = useBusiness();
  const pathname = usePathname();
  const base = `/${locale}/business`;
  const b = dict.business;

  const links: { href: string; icon: IconName; label: string; exact?: boolean }[] = [
    { href: base, icon: "home", label: b.overview, exact: true },
    { href: `${base}/order`, icon: "cart", label: b.newOrder },
    { href: `${base}/orders`, icon: "receipt", label: b.orders },
    { href: `${base}/invoices`, icon: "document", label: b.invoices },
    { href: `${base}/statement`, icon: "chart", label: b.statement },
    { href: `${base}/branches`, icon: "building", label: b.branches },
    { href: `${base}/team`, icon: "users", label: b.team },
  ];

  const isActive = (l: (typeof links)[number]) => (l.exact ? pathname === l.href : pathname.startsWith(l.href));

  return (
    <>
      <aside className="sticky top-0 hidden h-dvh flex-col border-e border-line bg-white print:hidden lg:flex">
        <div className="border-b border-line p-5">
          <Link href={`/${locale}`}><Logo /></Link>
          <p className="mt-4 text-xs font-semibold tracking-wide text-muted uppercase">{b.portal}</p>
          {accounts.length > 1 ? (
            <select value={account.id} onChange={(e) => select(Number(e.target.value))} className="field mt-1 h-10 py-1 font-bold" aria-label={b.switchAccount}>
              {accounts.map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}
            </select>
          ) : (
            <p className="mt-1 truncate font-bold">{account.name}</p>
          )}
          <div className="mt-1 flex flex-wrap gap-1">
            <Badge tone="gray">{b.roles[account.my_role]}</Badge>
            {account.status !== "active" && <Badge tone={account.status === "pending" ? "saffron" : "danger"}>{account.status}</Badge>}
          </div>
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

      {/* Phones: the five most-used sections */}
      <nav className="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-white pb-[env(safe-area-inset-bottom)] print:hidden lg:hidden">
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

/** Same header style as the kitchen dashboard; adds a phone-only link row for sections not in the bottom bar. */
export function PageHeader({ title, children }: { title: string; children?: ReactNode }) {
  const { locale, dict } = useI18n();
  const b = dict.business;

  return (
    <div className="sticky top-0 z-20 border-b border-line bg-cream/90 backdrop-blur print:hidden">
      <div className="flex flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-8">
        <h1 className="font-sans text-xl font-bold sm:text-2xl">{title}</h1>
        <div className="flex flex-wrap items-center gap-2">{children}</div>
      </div>
      <div className="flex gap-4 overflow-x-auto px-4 pb-3 text-sm font-semibold text-muted lg:hidden">
        <Link href={`/${locale}/business/statement`}>{b.statement}</Link>
        <Link href={`/${locale}/business/branches`}>{b.branches}</Link>
        <Link href={`/${locale}/business/team`}>{b.team}</Link>
      </div>
    </div>
  );
}

export function Loading() {
  return <div className="grid place-items-center py-24 text-brand-600"><Spinner className="size-8" /></div>;
}
