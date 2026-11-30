"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { Loading, PageHeader, useBusiness } from "@/components/business/shell";
import { Kpi, OrderStatusBadge } from "@/components/business/ui";
import { useI18n } from "@/components/providers";
import { LinkButton } from "@/components/ui/button";
import { Icon } from "@/components/ui/icons";
import { Badge, EmptyState } from "@/components/ui/misc";
import { t } from "@/i18n";
import { api } from "@/lib/client";
import { dateTime, usd } from "@/lib/format";
import type { Order, Paginated } from "@/lib/types";

export default function BusinessOverview() {
  const { locale, dict } = useI18n();
  const { account, canOrder } = useBusiness();
  const b = dict.business;
  const c = account.credit;
  const [orders, setOrders] = useState<Order[] | null>(null);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setOrders(null);
    api<Paginated<Order>>(`business/${account.id}/orders`).then((r) => setOrders(r.data.slice(0, 6)));
  }, [account.id]);

  const used = c.limit > 0 ? Math.min(100, ((c.owed + c.pending_orders) / c.limit) * 100) : 0;

  return (
    <>
      <PageHeader title={account.name}>
        {canOrder && <LinkButton href={`/${locale}/business/order`} size="sm"><Icon name="plus" className="size-4" />{b.newOrder}</LinkButton>}
      </PageHeader>

      <div className="space-y-6 p-4 sm:p-8">
        {c.has_overdue && (
          <div className="flex items-start gap-3 rounded-2xl bg-rose-50 p-4 text-sm text-rose-700" role="alert">
            <Icon name="alert" className="mt-0.5 size-5 shrink-0" />
            <span>{b.overdueWarning} <Link href={`/${locale}/business/invoices`} className="font-bold underline">{b.invoices}</Link></span>
          </div>
        )}

        {c.limit > 0 ? (
          <>
            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
              <Kpi label={b.available} value={usd(c.available)} tone="accent" />
              <Kpi label={b.owed} value={usd(c.owed)} tone={c.has_overdue ? "danger" : undefined} />
              <Kpi label={b.onOpenOrders} value={usd(c.pending_orders)} />
              <Kpi label={b.creditLimit} value={usd(c.limit)} hint={`${b.terms}: ${t(b.days, { n: c.payment_terms_days })}`} />
            </div>
            <div className="card p-5">
              <div className="h-3 overflow-hidden rounded-full bg-sand" role="meter" aria-valuenow={Math.round(used)} aria-valuemin={0} aria-valuemax={100} aria-label={b.creditLimit}>
                <div className={used > 85 ? "h-full bg-rose-500" : "h-full bg-olive-600"} style={{ width: `${used}%` }} />
              </div>
              <p className="mt-2 text-xs text-muted" dir="ltr">{usd(c.owed + c.pending_orders)} / {usd(c.limit)}</p>
            </div>
          </>
        ) : (
          <div className="card flex items-center gap-3 p-5 text-sm">
            <Icon name="wallet" className="size-5 text-muted" />
            {b.noCredit}
          </div>
        )}

        <div className="flex flex-wrap gap-2">
          <Badge tone="info" icon="receipt">{b.priceList}: {account.price_list ?? b.cataloguePrices}</Badge>
          {account.tax_exempt && <Badge tone="olive">{b.taxExempt}</Badge>}
          <Badge tone="gray" icon="building">{account.branches.length} · {b.branches}</Badge>
        </div>

        <section className="card p-5">
          <div className="mb-3 flex items-center justify-between">
            <h2 className="font-sans text-lg font-bold">{b.recentOrders}</h2>
            <Link href={`/${locale}/business/orders`} className="text-sm font-semibold text-brand-700">{b.viewAll}</Link>
          </div>
          {orders === null ? (
            <Loading />
          ) : orders.length === 0 ? (
            <EmptyState icon="receipt" title={b.noOrders} action={canOrder ? <LinkButton href={`/${locale}/business/order`}>{b.newOrder}</LinkButton> : undefined} />
          ) : (
            <ul className="divide-y divide-line">
              {orders.map((o) => (
                <li key={o.id}>
                  <Link href={`/${locale}/orders/${o.id}`} className="flex items-center gap-3 py-3 hover:text-brand-700">
                    <div className="min-w-0 flex-1">
                      <p className="truncate font-semibold">{o.kitchen?.name} <span className="font-normal text-muted">· {o.business?.branch}</span></p>
                      <p className="text-xs text-muted">{o.number} · {dateTime(o.created_at, locale)}{o.business?.po_number ? ` · ${b.by} ${o.business.po_number}` : ""}</p>
                    </div>
                    <OrderStatusBadge status={o.status} label={o.status_label} />
                    <span className="w-20 text-end font-bold tabular-nums">{usd(o.total.amount)}</span>
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>
    </>
  );
}
