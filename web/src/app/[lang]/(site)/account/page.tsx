"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { AddressForm } from "@/components/site/address-form";
import { RequireAuth } from "@/components/site/require-auth";
import { useI18n } from "@/components/providers";
import { Button } from "@/components/ui/button";
import { Icon } from "@/components/ui/icons";
import { Badge, Spinner } from "@/components/ui/misc";
import { Modal, useToast } from "@/components/ui/overlay";
import { api, auth, ClientApiError } from "@/lib/client";
import { usd } from "@/lib/format";
import type { Address, User } from "@/lib/types";

function Account() {
  const { locale, dict } = useI18n();
  const router = useRouter();
  const toast = useToast();
  const [user, setUser] = useState<User | null>(null);
  const [addresses, setAddresses] = useState<Address[]>([]);
  const [form, setForm] = useState({ name: "", email: "" });
  const [editing, setEditing] = useState<Address | "new" | null>(null);
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    api<{ data: User }>("me").then((r) => {
      setUser(r.data);
      setForm({ name: r.data.name, email: r.data.email ?? "" });
    });
    api<{ data: Address[] }>("addresses").then((r) => setAddresses(r.data));
  }, []);

  if (!user) return <div className="grid place-items-center py-24 text-brand-600"><Spinner className="size-8" /></div>;

  const save = async () => {
    setSaving(true);
    try {
      const r = await api<{ data: User }>("me", { body: { name: form.name, email: form.email || null } });
      setUser(r.data);
      toast(dict.account.saved);
    } catch (e) {
      toast(e instanceof ClientApiError ? e.first : dict.common.error, "error");
    } finally {
      setSaving(false);
    }
  };

  const signOut = async () => {
    await auth("logout");
    router.replace(`/${locale}`);
    router.refresh();
  };

  return (
    <div className="grid gap-6 lg:grid-cols-[1fr_20rem]">
      <div className="space-y-6">
        <section className="card space-y-4 p-6">
          <label className="block">
            <span className="mb-2 block text-sm font-semibold">{dict.account.name}</span>
            <input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} className="field" />
          </label>
          <label className="block">
            <span className="mb-2 block text-sm font-semibold">{dict.account.email} <span className="font-normal text-muted">({dict.common.optional})</span></span>
            <input type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} className="field" dir="ltr" />
          </label>
          <p className="text-sm text-muted" dir="ltr">{user.phone}</p>
          <Button onClick={save} loading={saving}>{dict.account.save}</Button>
        </section>

        <section className="card p-6">
          <div className="mb-4 flex items-center justify-between">
            <h2 className="font-sans text-lg font-bold">{dict.account.addresses}</h2>
            <Button size="sm" variant="secondary" onClick={() => setEditing("new")}><Icon name="plus" className="size-4" />{dict.common.add}</Button>
          </div>
          <ul className="space-y-2">
            {addresses.map((a) => (
              <li key={a.id} className="flex items-center gap-3 rounded-2xl p-3 ring-1 ring-line">
                <Icon name="pin" className="size-5 text-brand-600" />
                <div className="min-w-0 flex-1">
                  <p className="font-semibold capitalize">{a.label} {a.is_default && <Badge tone="brand">{dict.account.setDefault}</Badge>}</p>
                  <p className="truncate text-sm text-muted">{[a.area, a.building, a.landmark].filter(Boolean).join(" · ")}</p>
                </div>
                <button onClick={() => setEditing(a)} className="grid size-9 place-items-center rounded-full hover:bg-sand" aria-label={dict.common.edit}><Icon name="edit" className="size-4" /></button>
                <button
                  onClick={async () => {
                    await api(`addresses/${a.id}`, { method: "DELETE" });
                    setAddresses((all) => all.filter((x) => x.id !== a.id));
                  }}
                  className="grid size-9 place-items-center rounded-full text-rose-600 hover:bg-rose-50"
                  aria-label={dict.common.delete}
                >
                  <Icon name="trash" className="size-4" />
                </button>
              </li>
            ))}
          </ul>
        </section>
      </div>

      <aside className="space-y-4">
        <div className="card bg-gradient-to-br from-brand-600 to-brand-800 p-6 text-white">
          <p className="flex items-center gap-2 text-sm text-white/80"><Icon name="wallet" className="size-4" />{dict.account.wallet}</p>
          <p className="mt-2 text-3xl font-bold">{usd(user.wallet_balance?.amount ?? 0)}</p>
        </div>

        {user.roles.kitchen && (
          <Link href={`/${locale}/kitchen`} className="card flex items-center gap-3 p-4 font-semibold hover:text-brand-700">
            <Icon name="store" className="text-brand-600" />
            {dict.nav.dashboard}
          </Link>
        )}

        <Link href={`/${locale}/business`} className="card flex items-center gap-3 p-4 font-semibold hover:text-brand-700">
          <Icon name="building" className="text-brand-600" />
          {dict.business.portal}
        </Link>

        <Button variant="secondary" className="w-full" onClick={signOut}>{dict.nav.signOut}</Button>
        <button
          className="w-full text-center text-sm font-semibold text-rose-600 hover:underline"
          onClick={async () => {
            if (!confirm(dict.account.deleteConfirm)) return;
            try {
              await api("me", { method: "DELETE" });
              await auth("logout");
              router.replace(`/${locale}`);
            } catch (e) {
              toast(e instanceof ClientApiError ? e.first : dict.common.error, "error");
            }
          }}
        >
          {dict.account.delete}
        </button>
      </aside>

      <Modal open={editing !== null} onClose={() => setEditing(null)} title={dict.account.addresses}>
        {editing !== null && (
          <AddressForm
            initial={editing === "new" ? undefined : editing}
            onSaved={(a) => {
              setAddresses((all) => (all.some((x) => x.id === a.id) ? all.map((x) => (x.id === a.id ? a : x)) : [a, ...all]));
              setEditing(null);
              toast(dict.account.addressSaved);
            }}
          />
        )}
      </Modal>
    </div>
  );
}

export default function AccountPage() {
  const { dict } = useI18n();

  return (
    <div className="mx-auto max-w-5xl px-4 py-8">
      <h1 className="mb-6 text-3xl font-bold">{dict.account.title}</h1>
      <RequireAuth>
        <Account />
      </RequireAuth>
    </div>
  );
}
