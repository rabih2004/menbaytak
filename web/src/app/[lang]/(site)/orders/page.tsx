"use client";

import clsx from "clsx";
import Link from "next/link";
import { useEffect, useState } from "react";
import { RequireAuth } from "@/components/site/require-auth";
import { useI18n } from "@/components/providers";
import { LinkButton } from "@/components/ui/button";
import { Icon } from "@/components/ui/icons";
import { EmptyState, FoodImage, Spinner } from "@/components/ui/misc";
import { api } from "@/lib/client";
import { dateTime, usd } from "@/lib/format";
import type { Order, Paginated } from "@/lib/types";

const activeStatuses = ["scheduled", "placed", "accepted", "preparing", "ready", "picked_up", "on_the_way"];

function Orders() {
  const { locale, dict } = useI18n();
  const [tab, setTab] = useState<"active" | "past">("active");
  const [orders, setOrders] = useState<Order[] | null>(null);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setOrders(null);
    api<Paginated<Order>>(`orders?state=${tab}`).then((r) => setOrders(r.data));
  }, [tab]);

  return (
    <>
      <div className="mb-6 grid w-fit grid-cols-2 gap-1 rounded-full bg-sand p-1">
        {(["active", "past"] as const).map((v) => (
          <button key={v} onClick={() => setTab(v)} className={clsx("rounded-full px-6 py-2 text-sm font-bold", tab === v ? "bg-white shadow" : "text-muted")}>
            {v === "active" ? dict.order.active : dict.order.past}
          </button>
        ))}
      </div>

      {orders === null ? (
        <div className="grid place-items-center py-20 text-brand-600"><Spinner className="size-8" /></div>
      ) : orders.length === 0 ? (
        <EmptyState icon="receipt" title={dict.order.noOrders} action={<LinkButton href={`/${locale}/kitchens`}>{dict.cart.browse}</LinkButton>} />
      ) : (
        <ul className="space-y-3">
          {orders.map((o) => (
            <li key={o.id}>
              <Link href={`/${locale}/orders/${o.id}`} className="card flex items-center gap-4 p-4 transition hover:shadow-[var(--shadow-float)]">
                <FoodImage src={o.kitchen?.logo ?? null} alt={o.kitchen?.name ?? ""} seed={o.kitchen?.slug ?? o.id} className="size-14 shrink-0 rounded-2xl" sizes="56px" />
                <div className="min-w-0 flex-1">
                  <p className="truncate font-bold">{o.kitchen?.name}</p>
                  <p className="text-sm text-muted">{dateTime(o.created_at, locale)} · {o.items?.reduce((n, i) => n + i.quantity, 0)} ×</p>
                </div>
                <div className="text-end">
                  <span className={clsx("chip", activeStatuses.includes(o.status) ? "bg-brand-50 text-brand-700" : o.status === "delivered" ? "bg-olive-50 text-olive-700" : "bg-sand text-muted")}>
                    {o.status_label}
                  </span>
                  <p className="mt-1 text-sm font-bold">{usd(o.total.amount)}</p>
                </div>
                <Icon name="chevron" className="size-5 text-muted rtl:rotate-180" />
              </Link>
            </li>
          ))}
        </ul>
      )}
    </>
  );
}

export default function OrdersPage() {
  const { dict } = useI18n();

  return (
    <div className="mx-auto max-w-3xl px-4 py-8">
      <h1 className="mb-6 text-3xl font-bold">{dict.nav.orders}</h1>
      <RequireAuth>
        <Orders />
      </RequireAuth>
    </div>
  );
}
