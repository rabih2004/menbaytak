"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { Loading, PageHeader, useBusiness } from "@/components/business/shell";
import { InvoiceStatusBadge, Kpi, shortDate } from "@/components/business/ui";
import { useI18n } from "@/components/providers";
import { EmptyState } from "@/components/ui/misc";
import { t } from "@/i18n";
import { api } from "@/lib/client";
import { usd } from "@/lib/format";
import type { Invoice } from "@/lib/types";

const FILTERS = ["", "open", "paid"] as const;

export default function BusinessInvoices() {
  const { locale, dict } = useI18n();
  const { account } = useBusiness();
  const b = dict.business;
  const [filter, setFilter] = useState<(typeof FILTERS)[number]>("");
  const [invoices, setInvoices] = useState<Invoice[] | null>(null);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setInvoices(null);
    api<{ data: Invoice[] }>(`business/${account.id}/invoices${filter ? `?status=${filter}` : ""}`).then((r) => setInvoices(r.data));
  }, [account.id, filter]);

  return (
    <>
      <PageHeader title={b.invoices}>
        {FILTERS.map((f) => (
          <button key={f || "all"} onClick={() => setFilter(f)} className={`chip px-3 py-1.5 ${filter === f ? "bg-ink text-white" : "bg-white ring-1 ring-line"}`}>
            {f ? b.status[f] : b.allStatuses}
          </button>
        ))}
      </PageHeader>

      <div className="space-y-6 p-4 sm:p-8">
        <div className="grid grid-cols-2 gap-4 lg:grid-cols-3">
          <Kpi label={b.owed} value={usd(account.credit.owed)} tone={account.credit.has_overdue ? "danger" : undefined} />
          <Kpi label={b.terms} value={t(b.days, { n: account.credit.payment_terms_days })} />
        </div>

        {!invoices ? (
          <Loading />
        ) : invoices.length === 0 ? (
          <EmptyState icon="document" title={b.noInvoices} />
        ) : (
          <div className="card overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="bg-sand/60 text-xs text-muted">
                <tr>
                  <th className="p-3 text-start font-semibold">{b.invoice}</th>
                  <th className="p-3 text-start font-semibold">{b.issued}</th>
                  <th className="p-3 text-start font-semibold">{b.due}</th>
                  <th className="p-3 text-start font-semibold" />
                  <th className="p-3 text-end font-semibold">{b.total}</th>
                  <th className="p-3 text-end font-semibold">{b.balance}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-line">
                {invoices.map((i) => (
                  <tr key={i.id} className="hover:bg-sand/40">
                    <td className="p-3"><Link href={`/${locale}/business/invoices/${i.id}`} className="font-mono font-semibold hover:text-brand-700">{i.number}</Link></td>
                    <td className="p-3">{shortDate(i.issued_at, locale)}</td>
                    <td className="p-3">{shortDate(i.due_at, locale)}</td>
                    <td className="p-3"><InvoiceStatusBadge status={i.status} overdue={i.overdue} /></td>
                    <td className="p-3 text-end tabular-nums">{usd(i.total)}</td>
                    <td className="p-3 text-end font-bold tabular-nums">{i.balance_due > 0 ? usd(i.balance_due) : "—"}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <p className="text-sm text-muted">{b.payHint}</p>
      </div>
    </>
  );
}
