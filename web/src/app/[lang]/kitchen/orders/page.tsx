"use client";

import clsx from "clsx";
import { useEffect, useState } from "react";
import { PageHeader } from "@/components/kitchen-dashboard/shell";
import { useI18n } from "@/components/providers";
import { Badge, EmptyState, Spinner } from "@/components/ui/misc";
import { api } from "@/lib/client";
import { dateTime, time, usd } from "@/lib/format";
import type { Order, Paginated } from "@/lib/types";

export default function OrderHistoryPage() {
  const { locale, dict } = useI18n();
  const [tab, setTab] = useState<"history" | "scheduled">("history");
  const [orders, setOrders] = useState<Order[] | null>(null);
  const [scheduled, setScheduled] = useState<Record<string, Order[]> | null>(null);
  const [page, setPage] = useState(1);
  const [last, setLast] = useState(1);

  useEffect(() => {
    if (tab === "history") {
      api<Paginated<Order>>(`kitchen/orders?page=${page}`).then((r) => {
        setOrders(r.data);
        setLast(r.meta?.last_page ?? 1);
      });
    } else {
      api<{ data: Record<string, Order[]> }>("kitchen/orders/scheduled").then((r) => setScheduled(Array.isArray(r.data) ? {} : r.data));
    }
  }, [tab, page]);

  const tone = (s: string) => (s === "delivered" ? "olive" : ["cancelled", "rejected", "failed"].includes(s) ? "danger" : "brand");

  return (
    <>
      <PageHeader title={dict.dashboard.history}>
        <div className="grid grid-cols-2 gap-1 rounded-full bg-sand p-1">
          {(["history", "scheduled"] as const).map((v) => (
            <button key={v} onClick={() => setTab(v)} className={clsx("rounded-full px-4 py-1.5 text-sm font-bold", tab === v ? "bg-white shadow" : "text-muted")}>
              {v === "history" ? dict.dashboard.history : dict.cart.schedule}
            </button>
          ))}
        </div>
      </PageHeader>

      <div className="p-4 sm:p-8">
        {tab === "history" && (
          !orders ? <Loading /> : orders.length === 0 ? <EmptyState icon="receipt" title={dict.order.noOrders} /> : (
            <>
              <div className="card overflow-x-auto">
                <table className="w-full text-sm">
                  <thead className="border-b border-line text-start text-xs text-muted">
                    <tr>
                      {["#", dict.order.placedAt, dict.order.items, dict.cart.fulfilment, dict.dashboard.status, dict.cart.total].map((h) => (
                        <th key={h} className="px-4 py-3 text-start font-semibold">{h}</th>
                      ))}
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-line">
                    {orders.map((o) => (
                      <tr key={o.id}>
                        <td className="px-4 py-3 font-mono" dir="ltr">{o.number}</td>
                        <td className="px-4 py-3 whitespace-nowrap">{dateTime(o.created_at, locale)}</td>
                        <td className="px-4 py-3">{o.items?.map((i) => `${i.quantity}× ${i.name}`).join("، ")}</td>
                        <td className="px-4 py-3">{o.fulfilment === "pickup" ? dict.cart.pickup : dict.cart.delivery}</td>
                        <td className="px-4 py-3"><Badge tone={tone(o.status)}>{o.status_label}</Badge></td>
                        <td className="px-4 py-3 font-bold">{usd(o.total.amount)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              {last > 1 && (
                <div className="mt-4 flex justify-center gap-2">
                  {Array.from({ length: last }, (_, i) => i + 1).slice(0, 12).map((p) => (
                    <button key={p} onClick={() => setPage(p)} className={clsx("size-9 rounded-full text-sm font-semibold", p === page ? "bg-ink text-white" : "bg-white ring-1 ring-line")}>{p}</button>
                  ))}
                </div>
              )}
            </>
          )
        )}

        {tab === "scheduled" && (
          !scheduled ? <Loading /> : Object.keys(scheduled).length === 0 ? <EmptyState icon="clock" title={dict.order.noOrders} /> : (
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
              {Object.entries(scheduled).map(([day, list]) => (
                <section key={day} className="card p-5">
                  <h2 className="mb-3 font-sans font-bold">
                    {new Intl.DateTimeFormat(locale === "ar" ? "ar-LB" : "en-GB", { weekday: "long", day: "numeric", month: "long" }).format(new Date(day))}
                  </h2>
                  <ul className="space-y-3">
                    {list.map((o) => (
                      <li key={o.id} className="rounded-2xl bg-sand/60 p-3 text-sm">
                        <div className="flex justify-between font-semibold"><span>{time(o.scheduled_for, locale)}</span><span>{usd(o.total.amount)}</span></div>
                        <p className="mt-1 text-muted">{o.items?.map((i) => `${i.quantity}× ${i.name}`).join("، ")}</p>
                      </li>
                    ))}
                  </ul>
                </section>
              ))}
            </div>
          )
        )}
      </div>
    </>
  );
}

const Loading = () => <div className="grid place-items-center py-24 text-brand-600"><Spinner className="size-8" /></div>;
