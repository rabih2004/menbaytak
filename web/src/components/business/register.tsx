"use client";

import clsx from "clsx";
import Link from "next/link";
import { useState } from "react";
import { Logo } from "../site/logo";
import { useI18n } from "../providers";
import { Button } from "../ui/button";
import { useToast } from "../ui/overlay";
import { api, ClientApiError } from "@/lib/client";
import type { BusinessAccount } from "@/lib/types";
import { BranchFields, emptyBranch, useStartSpot, type BranchInput } from "./branch-form";

const TYPES = ["supermarket", "restaurant", "cloud_kitchen", "other"] as const;

/** First visit to the portal without an account: register the business and its first branch. */
export function RegisterBusiness({ onCreated }: { onCreated: () => void }) {
  const { locale, dict } = useI18n();
  const b = dict.business;
  const toast = useToast();
  const start = useStartSpot();
  const [form, setForm] = useState({ name: "", legal_name: "", type: "restaurant" as (typeof TYPES)[number], tax_number: "", email: "", phone: "" });
  const [branch, setBranch] = useState<BranchInput>(() => emptyBranch(start));
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  const set = (key: keyof typeof form) => (e: React.ChangeEvent<HTMLInputElement>) => setForm((f) => ({ ...f, [key]: e.target.value }));

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError("");
    try {
      const res = await api<{ data: BusinessAccount; message: string }>("business", {
        body: { ...form, legal_name: form.legal_name || undefined, tax_number: form.tax_number || undefined, email: form.email || undefined, phone: form.phone || undefined, branch },
      });
      toast(res.message);
      onCreated();
    } catch (err) {
      setError(err instanceof ClientApiError ? err.first : dict.common.error);
      setBusy(false);
    }
  };

  return (
    <div className="min-h-dvh bg-gradient-to-b from-brand-50 to-cream px-4 py-10">
      <form onSubmit={submit} className="card mx-auto w-full max-w-2xl space-y-6 p-6 sm:p-8">
        <div>
          <Link href={`/${locale}`}><Logo /></Link>
          <h1 className="mt-6 text-3xl font-bold">{b.registerTitle}</h1>
          <p className="mt-2 text-muted">{b.registerIntro}</p>
        </div>

        <fieldset className="space-y-3">
          <legend className="mb-2 font-bold">{b.type}</legend>
          <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
            {TYPES.map((t) => (
              <button type="button" key={t} onClick={() => setForm((f) => ({ ...f, type: t }))} className={clsx("rounded-2xl px-3 py-3 text-sm font-semibold ring-1", form.type === t ? "bg-brand-50 ring-brand-400" : "ring-line")}>
                {b.types[t]}
              </button>
            ))}
          </div>
          <div className="grid gap-3 sm:grid-cols-2">
            <input className="field" placeholder={b.name} value={form.name} onChange={set("name")} required minLength={2} />
            <input className="field" placeholder={`${b.legalName} (${dict.common.optional})`} value={form.legal_name} onChange={set("legal_name")} />
            <input className="field" placeholder={`${b.taxNumber} (${dict.common.optional})`} value={form.tax_number} onChange={set("tax_number")} dir="ltr" />
            <input className="field" type="email" placeholder={`${b.email} (${dict.common.optional})`} value={form.email} onChange={set("email")} dir="ltr" />
            <input className="field" placeholder={`${b.phone} (${dict.common.optional})`} value={form.phone} onChange={set("phone")} dir="ltr" inputMode="tel" />
          </div>
        </fieldset>

        <fieldset>
          <legend className="mb-3 font-bold">{b.firstBranch}</legend>
          <BranchFields value={branch} onChange={setBranch} />
        </fieldset>

        {error && <p className="rounded-2xl bg-rose-50 p-3 text-sm text-rose-700" role="alert">{error}</p>}

        <Button type="submit" size="lg" className="w-full" loading={busy} disabled={form.name.trim().length < 2 || branch.name.trim().length < 1}>
          {b.submit}
        </Button>
      </form>
    </div>
  );
}
