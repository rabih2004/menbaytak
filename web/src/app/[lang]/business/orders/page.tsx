"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { Loading, PageHeader, useBusiness } from "@/components/business/shell";
import { OrderStatusBadge } from "@/components/business/ui";
import { useI18n } from "@/components/providers";
import { Button, LinkButton } from "@/components/ui/button";
import { Icon } from "@/components/ui/icons";
import { EmptyState } from "@/components/ui/misc";
import { api } from "@/lib/client";
import { dateTime, usd } from "@/lib/format";
import type { Order, Paginated } from "@/lib/types";

const STATUSES = ["scheduled", "placed", "preparing", "ready", "on_the_way", "delivered", "cancelled", "rejected"] as const;

export default function BusinessOrders() {
  const { locale, dict } = useI18n();
  const { account, canOrder } = useBusiness();
  const b = dict.business;
  const [branch, setBranch] = useState("");
  const [status, setStatus] = useState("");
  const [page, setPage] = useState(1);
  const [result, setResult] = useState<Paginated<Order> | null>(null);

  useEffect(() => {
    const q = new URLSearchParams({ page: String(page) });
    if (branch) q.set("branch_id", branch);
    if (status) q.set("status", status);
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setResult(null);
    api<Paginated<Order>>(`business/${account.id}/orders?${q}`).then(setResult);
  }, [account.id, branch, status, page]);

  const last = result?.meta?.last_page ?? 1;

  return (
    <>
      <PageHeader title={b.orders}>
        {account.branches.length > 1 && (
          <select className="field h-9 w-auto py-1 text-sm" value={branch} onChange={(e) => { setBranch(e.target.value); setPage(1); }} aria-label={b.branches}>
            <option value="">{b.allBranches}</option>
            {account.branches.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
          </select>
        )}
        <select className="field h-9 w-auto py-1 text-sm" value={status} onChange={(e) => { setStatus(e.target.value); setPage(1); }} aria-label={b.allStatuses}>
          <option value="">{b.allStatuses}</option>
          {STATUSES.map((s) => <option key={s} value={s}>{b.orderStatus[s]}</option>)}
        </select>
      </PageHeader>

      <div className="p-4 sm:p-8">
        {!result ? (
          <Loading />
        ) : result.data.length === 0 ? (
          <EmptyState icon="receipt" title={b.noOrders} action={canOrder ? <LinkButton href={`/${locale}/business/order`}>{b.newOrder}</LinkButton> : undefined} />
        ) : (
          <div className="card overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="bg-sand/60 text-xs text-muted">
                <tr>
                  <th className="p-3 text-start font-semibold">{b.order}</th>
                  <th className="p-3 text-start font-semibold">{b.supplier}</th>
                  <th className="p-3 text-start font-semibold">{b.branch}</th>
                  <th className="p-3 text-start font-semibold">{b.poNumber}</th>
                  <th className="p-3 text-start font-semibold" />
                  <th className="p-3 text-end font-semibold">{b.total}</th>
                  <th className="p-3" />
                </tr>
              </thead>
              <tbody className="divide-y divide-line">
                {result.data.map((o) => (
                  <tr key={o.id} className="hover:bg-sand/40">
                    <td className="p-3">
                      <Link href={`/${locale}/orders/${o.id}`} className="font-mono font-semibold hover:text-brand-700">{o.number}</Link>
                      <p className="text-xs text-muted">{dateTime(o.created_at, locale)}</p>
                    </td>
                    <td className="p-3">{o.kitchen?.name}</td>
                    <td className="p-3">{o.business?.branch ?? "—"}</td>
                    <td className="p-3 font-mono text-xs">{o.business?.po_number ?? "—"}</td>
                    <td className="p-3">
                      <OrderStatusBadge status={o.status} label={o.status_label} />
                      {o.business?.invoice && (
                        <Link href={`/${locale}/business/invoices/${o.business.invoice.id}`} className="ms-2 text-xs font-semibold text-brand-700">{o.business.invoice.number}</Link>
                      )}
                    </td>
                    <td className="p-3 text-end font-bold tabular-nums">{usd(o.total.amount)}</td>
                    <td className="p-3 text-end">
                      {canOrder && (
                        <Link href={`/${locale}/business/order?reorder=${o.id}`} className="inline-flex items-center gap-1 text-xs font-semibold whitespace-nowrap text-brand-700">
                          <Icon name="refresh" className="size-4" />
                          {b.orderAgain}
                        </Link>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        {last > 1 && (
          <div className="mt-4 flex items-center justify-center gap-3">
            <Button variant="secondary" size="sm" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}><Icon name="back" className="size-4 rtl:rotate-180" /></Button>
            <span className="text-sm text-muted">{page} / {last}</span>
            <Button variant="secondary" size="sm" disabled={page >= last} onClick={() => setPage((p) => p + 1)}><Icon name="chevron" className="size-4 rtl:rotate-180" /></Button>
          </div>
        )}
      </div>
    </>
  );
}
