"use client";

import clsx from "clsx";
import { useEffect, useState } from "react";
import { PageHeader } from "@/components/kitchen-dashboard/shell";
import { useI18n } from "@/components/providers";
import { Button } from "@/components/ui/button";
import { Icon } from "@/components/ui/icons";
import { Badge, Spinner } from "@/components/ui/misc";
import { useToast } from "@/components/ui/overlay";
import { api, ClientApiError } from "@/lib/client";
import { dateTime, usd } from "@/lib/format";

type Plan = { id: number; slug: string; name: string; description: string | null; price: number; interval: string; trial_days: number; features: Record<string, unknown> };
type Billing = {
  subscription: { status: { value: string; label: string }; plan: { id: number; slug: string; name: string }; price: number; trial_ends_at: string | null; current_period_end: string | null; grace_ends_at: string | null; scheduled_plan_id: number | null } | null;
  invoices: { id: number; number: string; status: string; total: number; period_start: string | null; period_end: string | null; paid_at: string | null }[];
};

const FEATURE_KEYS = ["max_dishes", "helper_accounts", "promotions", "coupons", "scheduled_orders", "full_reports", "catering", "featured_placement", "advanced_analytics"];

export default function BillingPage() {
  const { locale, dict } = useI18n();
  const toast = useToast();
  const d = dict.dashboard;
  const [plans, setPlans] = useState<Plan[] | null>(null);
  const [billing, setBilling] = useState<Billing | null>(null);
  const [busy, setBusy] = useState<number | null>(null);

  const load = () => {
    api<{ data: Plan[] }>("plans/kitchen").then((r) => setPlans(r.data));
    api<{ data: Billing }>("billing/kitchen").then((r) => setBilling(r.data));
  };

  useEffect(load, []);

  if (!plans || !billing) return <div className="grid place-items-center py-24 text-brand-600"><Spinner className="size-8" /></div>;

  const sub = billing.subscription;
  const label = (key: string) => key.replace(/_/g, " ");

  return (
    <>
      <PageHeader title={d.billing} />
      <div className="space-y-8 p-4 sm:p-8">
        {sub && (
          <section className="card flex flex-wrap items-center gap-6 p-6">
            <div>
              <p className="text-sm text-muted">{d.plan}</p>
              <p className="text-2xl font-bold">{sub.plan.name}</p>
            </div>
            <Badge tone={sub.status.value === "active" || sub.status.value === "trialing" ? "olive" : "danger"}>{sub.status.label}</Badge>
            {sub.trial_ends_at && sub.status.value === "trialing" && <p className="text-sm">{d.trialEnds}: <b>{dateTime(sub.trial_ends_at, locale)}</b></p>}
            {sub.current_period_end && sub.status.value === "active" && <p className="text-sm">{d.renews}: <b>{dateTime(sub.current_period_end, locale)}</b></p>}
            <p className="ms-auto max-w-sm text-sm text-muted"><Icon name="info" className="me-1 inline size-4" />{d.payHint}</p>
          </section>
        )}

        <div className="grid gap-5 lg:grid-cols-3">
          {plans.map((p) => {
            const current = sub?.plan.slug === p.slug;
            return (
              <section key={p.id} className={clsx("card flex flex-col p-6", current && "ring-2 ring-brand-500", p.slug === "kitchen-pro" && "lg:-translate-y-2")}>
                {p.slug === "kitchen-pro" && <Badge tone="brand" className="mb-2 w-fit">★</Badge>}
                <h2 className="text-xl font-bold">{p.name}</h2>
                <p className="text-sm text-muted">{p.description}</p>
                <p className="my-5"><span className="text-4xl font-bold">{usd(p.price)}</span> <span className="text-muted">{d.perMonth}</span></p>
                <ul className="mb-6 flex-1 space-y-2 text-sm">
                  {FEATURE_KEYS.filter((k) => p.features?.[k] !== undefined).map((k) => {
                    const v = p.features[k];
                    const on = v === true || (typeof v === "number" && v > 0) || v === null;
                    return (
                      <li key={k} className={clsx("flex items-center gap-2", !on && "text-muted line-through")}>
                        <Icon name={on ? "check" : "close"} className={clsx("size-4", on ? "text-olive-600" : "")} />
                        <span className="capitalize">{label(k)}{typeof v === "number" ? `: ${v}` : v === null && k === "max_dishes" ? `: ${d.unlimited}` : ""}</span>
                      </li>
                    );
                  })}
                </ul>
                <Button
                  variant={current ? "secondary" : "primary"}
                  disabled={current}
                  loading={busy === p.id}
                  onClick={async () => {
                    setBusy(p.id);
                    try {
                      await api("billing/kitchen/plan", { body: { plan_id: p.id } });
                      load();
                    } catch (e) {
                      toast(e instanceof ClientApiError ? e.first : dict.common.error, "error");
                    } finally {
                      setBusy(null);
                    }
                  }}
                >
                  {current ? d.currentPlan : d.choosePlan}
                </Button>
              </section>
            );
          })}
        </div>

        <section className="card p-5">
          <h2 className="mb-4 font-sans font-bold">{d.invoices}</h2>
          {billing.invoices.length === 0 ? (
            <p className="text-sm text-muted">—</p>
          ) : (
            <ul className="divide-y divide-line text-sm">
              {billing.invoices.map((i) => (
                <li key={i.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
                  <span className="font-mono" dir="ltr">{i.number}</span>
                  <span className="text-muted">{i.period_start} → {i.period_end}</span>
                  <Badge tone={i.status === "paid" ? "olive" : i.status === "open" ? "saffron" : "gray"}>{i.status}</Badge>
                  <span className="font-bold">{usd(i.total)}</span>
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>
    </>
  );
}
