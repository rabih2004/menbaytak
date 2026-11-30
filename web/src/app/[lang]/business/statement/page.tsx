"use client";

import { useCallback, useEffect, useState } from "react";
import { Loading, PageHeader, useBusiness } from "@/components/business/shell";
import { Kpi, shortDate } from "@/components/business/ui";
import { useI18n } from "@/components/providers";
import { Button } from "@/components/ui/button";
import { Icon } from "@/components/ui/icons";
import { Badge } from "@/components/ui/misc";
import { api } from "@/lib/client";
import { usd } from "@/lib/format";
import type { Statement } from "@/lib/types";

const iso = (d: Date) => d.toISOString().slice(0, 10);

/** Account statement: opening balance, every charge and payment, closing balance. Printable. */
export default function StatementPage() {
  const { locale, dict } = useI18n();
  const { account } = useBusiness();
  const b = dict.business;
  const [from, setFrom] = useState(() => iso(new Date(new Date().getFullYear(), new Date().getMonth(), 1)));
  const [to, setTo] = useState(() => iso(new Date()));
  const [statement, setStatement] = useState<Statement | null>(null);

  const load = useCallback(() => {
    setStatement(null);
    api<{ data: Statement }>(`business/${account.id}/statement?from=${from}&to=${to}`).then((r) => setStatement(r.data));
  }, [account.id, from, to]);

  // eslint-disable-next-line react-hooks/set-state-in-effect, react-hooks/exhaustive-deps
  useEffect(() => load(), [account.id]);

  return (
    <>
      <PageHeader title={b.statement}>
        <label className="flex items-center gap-1 text-sm">
          {b.from}
          <input type="date" value={from} max={to} onChange={(e) => setFrom(e.target.value)} className="field h-9 w-auto py-1 text-sm" />
        </label>
        <label className="flex items-center gap-1 text-sm">
          {b.to}
          <input type="date" value={to} min={from} onChange={(e) => setTo(e.target.value)} className="field h-9 w-auto py-1 text-sm" />
        </label>
        <Button size="sm" onClick={load}>{b.show}</Button>
        <Button size="sm" variant="secondary" onClick={() => window.print()} aria-label={b.print}><Icon name="printer" className="size-4" /></Button>
      </PageHeader>

      {!statement ? (
        <Loading />
      ) : (
        <div className="space-y-6 p-4 sm:p-8 print:p-0">
          <div className="hidden print:block">
            <p className="text-xl font-bold">{statement.company} · {b.statement}</p>
            <p className="text-sm">{shortDate(statement.from, locale)} – {shortDate(statement.to, locale)}</p>
          </div>

          <div className="grid grid-cols-2 gap-4">
            <Kpi label={b.opening} value={usd(statement.opening_balance)} />
            <Kpi label={b.closing} value={usd(statement.closing_balance)} tone={statement.closing_balance > 0 ? "danger" : "accent"} />
          </div>

          <div className="card overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="bg-sand/60 text-xs text-muted">
                <tr>
                  <th className="p-3 text-start font-semibold">{b.date}</th>
                  <th className="p-3 text-start font-semibold">{b.description}</th>
                  <th className="p-3 text-end font-semibold">{b.charged}</th>
                  <th className="p-3 text-end font-semibold">{b.paidCol}</th>
                  <th className="p-3 text-end font-semibold">{b.balanceCol}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-line">
                <tr className="bg-sand/30">
                  <td className="p-3" colSpan={4}>{b.opening}</td>
                  <td className="p-3 text-end font-semibold tabular-nums">{usd(statement.opening_balance)}</td>
                </tr>
                {statement.entries.length === 0 ? (
                  <tr><td colSpan={5} className="p-8 text-center text-muted">{b.noMovements}</td></tr>
                ) : (
                  statement.entries.map((e, i) => (
                    <tr key={i}>
                      <td className="p-3 whitespace-nowrap">{shortDate(e.date, locale)}</td>
                      <td className="p-3">{e.description}</td>
                      <td className="p-3 text-end tabular-nums">{e.debit ? usd(e.debit) : ""}</td>
                      <td className="p-3 text-end text-olive-700 tabular-nums">{e.credit ? usd(e.credit) : ""}</td>
                      <td className="p-3 text-end font-semibold tabular-nums">{usd(e.balance)}</td>
                    </tr>
                  ))
                )}
                <tr className="bg-sand/30 font-bold">
                  <td className="p-3" colSpan={4}>{b.closing}</td>
                  <td className="p-3 text-end tabular-nums">{usd(statement.closing_balance)}</td>
                </tr>
              </tbody>
            </table>
          </div>

          {statement.open_invoices.length > 0 && (
            <section className="card p-5">
              <h2 className="mb-3 font-sans font-bold">{b.openInvoices}</h2>
              <ul className="divide-y divide-line text-sm">
                {statement.open_invoices.map((i) => (
                  <li key={i.number} className="flex items-center gap-3 py-2">
                    <span className="flex-1 font-mono">{i.number}</span>
                    <span className="text-muted">{b.due} {shortDate(i.due_at, locale)}</span>
                    {i.overdue && <Badge tone="danger">{b.status.overdue}</Badge>}
                    <span className="w-24 text-end font-bold tabular-nums">{usd(i.balance_due)}</span>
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
