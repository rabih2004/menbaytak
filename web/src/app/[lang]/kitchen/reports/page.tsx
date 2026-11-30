"use client";

import { useEffect, useState } from "react";
import { PageHeader } from "@/components/kitchen-dashboard/shell";
import { useI18n } from "@/components/providers";
import { Spinner } from "@/components/ui/misc";
import { api } from "@/lib/client";
import { usd } from "@/lib/format";

type Report = {
  orders: number;
  delivered: number;
  sales: number;
  average_order_value: number;
  series: { period: string; orders: number; sales: number }[];
  is_basic: boolean;
  rejection_rate?: number;
  cancellation_rate?: number;
  repeat_customer_rate?: number;
  customers?: number;
  top_dishes?: { dish_id: number; name: string; quantity: number; revenue: number }[];
  peak_hours?: Record<string, number>;
};

type Earnings = { balance: number; payouts: { id: number; number: string; amount: string; status: string; paid_at: string | null }[] };

const RANGES = [7, 30, 90];

export default function ReportsPage() {
  const { dict } = useI18n();
  const d = dict.dashboard;
  const [days, setDays] = useState(30);
  const [report, setReport] = useState<Report | null>(null);
  const [earnings, setEarnings] = useState<Earnings | null>(null);

  useEffect(() => {
    const from = new Date(Date.now() - (days - 1) * 86400000).toISOString().slice(0, 10);
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setReport(null);
    api<{ data: Report }>(`kitchen/report?from=${from}&group=${days > 31 ? "week" : "day"}`).then((r) => setReport(r.data));
  }, [days]);

  useEffect(() => {
    api<{ data: Earnings }>("kitchen/earnings").then((r) => setEarnings(r.data));
  }, []);

  const maxSales = Math.max(1, ...(report?.series.map((s) => s.sales) ?? [1]));
  const hours = Array.from({ length: 24 }, (_, h) => report?.peak_hours?.[h] ?? 0);
  const maxHour = Math.max(1, ...hours);

  return (
    <>
      <PageHeader title={d.reports}>
        {RANGES.map((r) => (
          <button key={r} onClick={() => setDays(r)} className={`chip px-3 py-1.5 ${days === r ? "bg-ink text-white" : "bg-white ring-1 ring-line"}`}>{r}d</button>
        ))}
      </PageHeader>

      {!report ? (
        <div className="grid place-items-center py-24 text-brand-600"><Spinner className="size-8" /></div>
      ) : (
        <div className="space-y-6 p-4 sm:p-8">
          <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <Kpi label={d.sales} value={usd(report.sales)} />
            <Kpi label={d.ordersCount} value={String(report.delivered)} hint={`/ ${report.orders}`} />
            <Kpi label={d.aov} value={usd(report.average_order_value)} />
            <Kpi label={d.earnings} value={earnings ? usd(earnings.balance) : "…"} accent />
          </div>

          <section className="card p-5">
            <h2 className="mb-4 font-sans font-bold">{d.sales}</h2>
            {report.series.length === 0 ? (
              <p className="py-10 text-center text-muted">—</p>
            ) : (
              <div className="flex h-48 items-end gap-1.5" dir="ltr">
                {report.series.map((s) => (
                  <div key={s.period} className="group relative flex flex-1 flex-col items-center justify-end">
                    <div className="w-full rounded-t-md bg-brand-500 transition group-hover:bg-brand-700" style={{ height: `${(s.sales / maxSales) * 100}%`, minHeight: 4 }} />
                    <span className="pointer-events-none absolute -top-8 hidden rounded-lg bg-ink px-2 py-1 text-xs whitespace-nowrap text-white group-hover:block">{s.period} · {usd(s.sales)} · {s.orders}</span>
                  </div>
                ))}
              </div>
            )}
          </section>

          {report.is_basic ? (
            <p className="rounded-2xl bg-saffron-100 p-4 text-sm font-semibold">{d.basicReport}</p>
          ) : (
            <div className="grid gap-6 lg:grid-cols-2">
              <section className="card p-5">
                <h2 className="mb-4 font-sans font-bold">{d.topDishes}</h2>
                <ol className="space-y-2 text-sm">
                  {report.top_dishes?.map((t, i) => (
                    <li key={t.dish_id} className="flex items-center gap-3">
                      <span className="grid size-7 place-items-center rounded-full bg-brand-50 text-xs font-bold text-brand-700">{i + 1}</span>
                      <span className="flex-1 truncate">{t.name}</span>
                      <span className="text-muted">{t.quantity}×</span>
                      <span className="w-20 text-end font-semibold">{usd(t.revenue)}</span>
                    </li>
                  ))}
                </ol>
              </section>

              <section className="card p-5">
                <h2 className="mb-4 font-sans font-bold">{d.peakHours}</h2>
                <div className="flex h-32 items-end gap-0.5" dir="ltr">
                  {hours.map((n, h) => (
                    <div key={h} className="flex flex-1 flex-col items-center gap-1">
                      <div className="w-full rounded-t bg-saffron-400" style={{ height: `${(n / maxHour) * 100}%`, minHeight: n ? 3 : 1 }} title={`${h}:00 · ${n}`} />
                      {h % 6 === 0 && <span className="text-[0.6rem] text-muted">{h}</span>}
                    </div>
                  ))}
                </div>
                <div className="mt-6 grid grid-cols-3 gap-3 text-center">
                  <Small label={d.rejection} value={`${report.rejection_rate ?? 0}%`} />
                  <Small label={d.cancellation} value={`${report.cancellation_rate ?? 0}%`} />
                  <Small label={d.repeat} value={`${report.repeat_customer_rate ?? 0}%`} />
                </div>
              </section>
            </div>
          )}

          {earnings && earnings.payouts.length > 0 && (
            <section className="card p-5">
              <h2 className="mb-4 font-sans font-bold">{d.payouts}</h2>
              <ul className="divide-y divide-line text-sm">
                {earnings.payouts.map((p) => (
                  <li key={p.id} className="flex justify-between py-2">
                    <span className="font-mono" dir="ltr">{p.number}</span>
                    <span className="text-muted">{p.status}</span>
                    <span className="font-bold">{usd(p.amount)}</span>
                  </li>
                ))}
              </ul>
            </section>
          )}
        </div>
      )}
    </>
  );
}

function Kpi({ label, value, hint, accent }: { label: string; value: string; hint?: string; accent?: boolean }) {
  return (
    <div className={`card p-5 ${accent ? "bg-gradient-to-br from-olive-600 to-olive-700 text-white" : ""}`}>
      <p className={`text-sm ${accent ? "text-white/80" : "text-muted"}`}>{label}</p>
      <p className="mt-1 text-2xl font-bold">{value} {hint && <span className="text-sm font-normal opacity-60">{hint}</span>}</p>
    </div>
  );
}

function Small({ label, value }: { label: string; value: string }) {
  return (
    <div className="rounded-2xl bg-sand/70 p-3">
      <p className="text-lg font-bold">{value}</p>
      <p className="text-xs text-muted">{label}</p>
    </div>
  );
}
