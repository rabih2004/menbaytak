"use client";

import Link from "next/link";
import { useParams } from "next/navigation";
import { useEffect, useState } from "react";
import { Loading, PageHeader, useBusiness } from "@/components/business/shell";
import { InvoiceStatusBadge, shortDate } from "@/components/business/ui";
import { useI18n } from "@/components/providers";
import { Logo } from "@/components/site/logo";
import { Button } from "@/components/ui/button";
import { Icon } from "@/components/ui/icons";
import { api } from "@/lib/client";
import { usd } from "@/lib/format";
import type { InvoiceDetail } from "@/lib/types";

/** A printable invoice: the browser's print dialog saves it as PDF. */
export default function InvoicePage() {
  const { locale, dict } = useI18n();
  const { account } = useBusiness();
  const { id } = useParams<{ id: string }>();
  const b = dict.business;
  const [invoice, setInvoice] = useState<InvoiceDetail | null>(null);
  const [missing, setMissing] = useState(false);

  useEffect(() => {
    api<{ data: InvoiceDetail }>(`business/${account.id}/invoices/${id}`)
      .then((r) => setInvoice(r.data))
      .catch(() => setMissing(true));
  }, [account.id, id]);

  if (missing) return <p className="p-10 text-center text-muted">{dict.common.error}</p>;
  if (!invoice) return <Loading />;

  return (
    <>
      <PageHeader title={`${b.invoice} ${invoice.number}`}>
        <Button variant="secondary" size="sm" onClick={() => window.print()}>
          <Icon name="printer" className="size-4" />
          {b.print}
        </Button>
      </PageHeader>

      <div className="p-4 sm:p-8 print:p-0">
        <article className="card mx-auto max-w-3xl space-y-8 p-6 sm:p-10 print:max-w-none print:shadow-none">
          <header className="flex flex-wrap items-start justify-between gap-6">
            <div>
              <Logo />
              <p className="mt-2 text-xs text-muted">{dict.brand.name}</p>
            </div>
            <div className="text-end">
              <p className="text-2xl font-bold">{b.invoice}</p>
              <p className="font-mono text-sm">{invoice.number}</p>
              <div className="mt-2"><InvoiceStatusBadge status={invoice.status} overdue={invoice.overdue} /></div>
            </div>
          </header>

          <div className="grid gap-6 sm:grid-cols-2">
            <div>
              <p className="text-xs font-semibold text-muted uppercase">{b.billTo}</p>
              <p className="mt-1 font-bold">{invoice.company.legal_name ?? invoice.company.name}</p>
              {invoice.company.legal_name && <p className="text-sm">{invoice.company.name}</p>}
              {invoice.company.tax_number && <p className="text-sm text-muted">{b.taxNumber}: <span dir="ltr">{invoice.company.tax_number}</span></p>}
            </div>
            <dl className="grid grid-cols-2 gap-y-1 text-sm sm:text-end">
              <dt className="text-muted">{b.issued}</dt><dd>{shortDate(invoice.issued_at, locale)}</dd>
              <dt className="text-muted">{b.due}</dt><dd className={invoice.overdue ? "font-bold text-rose-700" : ""}>{shortDate(invoice.due_at, locale)}</dd>
              {invoice.order_id && (
                <>
                  <dt className="text-muted">{b.order}</dt>
                  <dd><Link href={`/${locale}/orders/${invoice.order_id}`} className="text-brand-700 print:text-ink">#{invoice.order_id}</Link></dd>
                </>
              )}
            </dl>
          </div>

          <table className="w-full text-sm">
            <thead className="border-b border-line text-xs text-muted">
              <tr>
                <th className="py-2 text-start font-semibold">{b.description}</th>
                <th className="py-2 text-end font-semibold">{b.qty}</th>
                <th className="py-2 text-end font-semibold">{b.unitPrice}</th>
                <th className="py-2 text-end font-semibold">{b.total}</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-line">
              {invoice.lines.map((l, i) => (
                <tr key={i}>
                  <td className="py-2">{l.description}</td>
                  <td className="py-2 text-end tabular-nums">{l.quantity}</td>
                  <td className="py-2 text-end tabular-nums">{usd(l.unit_price)}</td>
                  <td className="py-2 text-end tabular-nums">{usd(l.total)}</td>
                </tr>
              ))}
            </tbody>
          </table>

          <dl className="ms-auto w-full max-w-xs space-y-1 text-sm">
            <Line label={b.subtotal} value={usd(invoice.subtotal)} />
            {invoice.discount > 0 && <Line label={b.discount} value={`−${usd(invoice.discount)}`} />}
            {invoice.tax > 0 && <Line label={b.taxShort} value={usd(invoice.tax)} />}
            <div className="flex justify-between border-t border-line pt-2 text-base font-bold"><dt>{b.total}</dt><dd className="tabular-nums">{usd(invoice.total)}</dd></div>
            {invoice.amount_paid > 0 && <Line label={b.amountPaid} value={`−${usd(invoice.amount_paid)}`} />}
            <div className="flex justify-between font-bold"><dt>{b.balance}</dt><dd className="tabular-nums">{usd(invoice.balance_due)}</dd></div>
          </dl>

          <p className="border-t border-line pt-4 text-xs text-muted">{b.payHint}</p>
        </article>
      </div>
    </>
  );
}

function Line({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex justify-between">
      <dt className="text-muted">{label}</dt>
      <dd className="tabular-nums">{value}</dd>
    </div>
  );
}
