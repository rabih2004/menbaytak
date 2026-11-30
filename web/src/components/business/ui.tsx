"use client";

import clsx from "clsx";
import { useI18n } from "../providers";
import type { Tone } from "../ui/misc";
import { Badge } from "../ui/misc";

export function Kpi({ label, value, hint, tone }: { label: string; value: string; hint?: string; tone?: "accent" | "danger" }) {
  return (
    <div className="card p-5">
      <p className="text-sm text-muted">{label}</p>
      <p className={clsx("mt-1 text-2xl font-bold tabular-nums", tone === "accent" && "text-olive-700", tone === "danger" && "text-rose-700")}>{value}</p>
      {hint && <p className="mt-0.5 text-xs text-muted">{hint}</p>}
    </div>
  );
}

const statusTone: Record<string, Tone> = {
  delivered: "olive",
  cancelled: "gray",
  rejected: "gray",
  failed: "danger",
  pending_payment: "saffron",
  scheduled: "info",
};

export function OrderStatusBadge({ status, label }: { status: string; label: string }) {
  return <Badge tone={statusTone[status] ?? "brand"}>{label}</Badge>;
}

export function InvoiceStatusBadge({ status, overdue }: { status: string; overdue: boolean }) {
  const { dict } = useI18n();
  const s = dict.business.status;

  if (overdue) return <Badge tone="danger">{s.overdue}</Badge>;
  if (status === "paid") return <Badge tone="olive">{s.paid}</Badge>;
  if (status === "void") return <Badge tone="gray">{s.void}</Badge>;
  return <Badge tone="saffron">{s.open}</Badge>;
}

export function shortDate(iso: string | null | undefined, locale: string) {
  if (!iso) return "—";
  return new Intl.DateTimeFormat(locale === "ar" ? "ar-LB" : "en-GB", { day: "numeric", month: "short", year: "numeric" }).format(new Date(iso));
}
