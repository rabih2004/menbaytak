"use client";

import clsx from "clsx";
import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { Suspense, useCallback, useEffect, useMemo, useRef, useState } from "react";
import { Loading, PageHeader, useBusiness } from "@/components/business/shell";
import { useI18n } from "@/components/providers";
import { Button, LinkButton } from "@/components/ui/button";
import { Icon } from "@/components/ui/icons";
import { EmptyState, FoodImage, Spinner } from "@/components/ui/misc";
import { useToast } from "@/components/ui/overlay";
import { t } from "@/i18n";
import { api, ClientApiError } from "@/lib/client";
import { usd } from "@/lib/format";
import type { BusinessPrices, Dish, DishCard, Kitchen, KitchenCard, Order, Paginated, Quote } from "@/lib/types";

type Line = { qty: number; options: Record<number, number> }; // option id → chosen value id

/** Contract unit price for a quantity: best tier the quantity reaches, else the list price. */
function unitPrice(prices: BusinessPrices | null, dish: DishCard, qty: number): number {
  const p = prices?.prices[dish.id];
  if (!p) return dish.price.amount;
  const tier = [...p.tiers].sort((a, b) => b.min_quantity - a.min_quantity).find((x) => x.min_quantity <= Math.max(1, qty));
  return tier?.price ?? p.price;
}

function OrderDesk() {
  const { locale, dict } = useI18n();
  const { account, canOrder, reload } = useBusiness();
  const b = dict.business;
  const router = useRouter();
  const params = useSearchParams();
  const toast = useToast();

  const branches = account.branches.filter((x) => x.is_active);
  const [branchId, setBranchId] = useState<number | null>(branches[0]?.id ?? null);
  const branch = branches.find((x) => x.id === branchId) ?? null;

  const [suppliers, setSuppliers] = useState<KitchenCard[] | null>(null);
  const [slug, setSlug] = useState<string>("");
  const [kitchen, setKitchen] = useState<Kitchen | null>(null);
  const [prices, setPrices] = useState<BusinessPrices | null>(null);
  const [details, setDetails] = useState<Record<number, Dish>>({});
  const requested = useRef(new Set<number>());
  const [lines, setLines] = useState<Record<number, Line>>({});
  const [search, setSearch] = useState("");

  const [when, setWhen] = useState<"now" | "later">("now");
  const [scheduledFor, setScheduledFor] = useState("");
  const [po, setPo] = useState("");
  const [notes, setNotes] = useState("");
  const [payment, setPayment] = useState<"credit" | "cash">(account.credit.limit > 0 ? "credit" : "cash");

  const [quote, setQuote] = useState<Quote | null>(null);
  const [quoteError, setQuoteError] = useState("");
  const [quoting, setQuoting] = useState(false);
  const [placing, setPlacing] = useState(false);
  const [minDate] = useState(() => new Date(Date.now() + 60 * 60 * 1000).toISOString().slice(0, 16));

  // Suppliers that deliver to the chosen branch
  useEffect(() => {
    if (!branch) return;
    api<Paginated<KitchenCard>>(`kitchens?lat=${branch.lat}&lng=${branch.lng}&per_page=100`)
      .then((r) => setSuppliers(r.data))
      .catch(() => setSuppliers([]));
  }, [branch]);

  // "Order again": load the supplier and quantities of an earlier order
  const reorderId = params.get("reorder");
  useEffect(() => {
    if (!reorderId) return;
    Promise.all([
      api<{ data: Order }>(`orders/${reorderId}`),
      api<{ data: { kitchen_id: number; items: { dish_id: number; quantity: number; option_value_ids: number[] }[] } }>(`orders/${reorderId}/reorder`),
    ])
      .then(([o, r]) => {
        if (o.data.business?.branch_id) setBranchId(o.data.business.branch_id);
        setSlug(o.data.kitchen?.slug ?? "");
        setPo("");
        // Option values are matched to their option once the dish details load
        setLines(Object.fromEntries(r.data.items.map((i) => [i.dish_id, { qty: i.quantity, options: Object.fromEntries(i.option_value_ids.map((v) => [-v, v])) }])));
      })
      .catch(() => toast(dict.common.error, "error"));
  }, [reorderId, toast, dict.common.error]);

  // Supplier catalogue + this account's contract prices
  useEffect(() => {
    if (!slug) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setKitchen(null);
    api<{ data: Kitchen }>(`kitchens/${slug}`).then((r) => {
      setKitchen(r.data);
      api<{ data: BusinessPrices }>(`business/${account.id}/prices?kitchen_id=${r.data.id}`).then((p) => setPrices(p.data));
    });
  }, [slug, account.id]);

  const dishes = useMemo(() => (kitchen?.menu ?? []).flatMap((s) => s.dishes.map((d) => ({ ...d, section: s.name }))), [kitchen]);
  const visible = useMemo(() => {
    const q = search.trim().toLowerCase();
    return q ? dishes.filter((d) => d.name.toLowerCase().includes(q)) : dishes;
  }, [dishes, search]);

  // Dish details (options) are fetched once a quantity is entered
  const ensureDetails = useCallback(
    (id: number) => {
      if (requested.current.has(id)) return;
      requested.current.add(id);
      api<{ data: Dish }>(`dishes/${id}`).then((r) => {
        setDetails((all) => ({ ...all, [id]: r.data }));
        setLines((all) => {
          const line = all[id];
          if (!line) return all;
          const options: Record<number, number> = {};
          for (const o of r.data.options ?? []) {
            const reordered = o.values.find((v) => line.options[-v.id] === v.id);
            if (reordered) options[o.id] = reordered.id;
            else if (o.is_required && o.values[0]) options[o.id] = o.values[0].id;
          }
          return { ...all, [id]: { ...line, options } };
        });
      });
    },
    [],
  );

  useEffect(() => {
    Object.entries(lines).forEach(([id, l]) => l.qty > 0 && ensureDetails(Number(id)));
  }, [lines, ensureDetails]);

  const setQty = (id: number, qty: number) =>
    setLines((all) => {
      const next = { ...all };
      if (!qty || qty < 0) delete next[id];
      else next[id] = { qty: Math.min(10000, Math.floor(qty)), options: all[id]?.options ?? {} };
      return next;
    });

  const setOption = (dishId: number, optionId: number, valueId: number) =>
    setLines((all) => ({ ...all, [dishId]: { ...all[dishId], options: { ...all[dishId].options, [optionId]: valueId } } }));

  const items = useMemo(
    () =>
      Object.entries(lines)
        .filter(([, l]) => l.qty > 0)
        .map(([id, l]) => ({ dish_id: Number(id), quantity: l.qty, option_value_ids: Object.entries(l.options).filter(([k]) => Number(k) > 0).map(([, v]) => v) })),
    [lines],
  );
  const count = items.reduce((n, i) => n + i.quantity, 0);
  // Quote only once every line's options are known, so required choices are filled in
  const ready = items.every((i) => details[i.dish_id]);

  const payload = useMemo(() => {
    if (!kitchen || !branchId || items.length === 0 || !ready) return null;
    return {
      kitchen_id: kitchen.id,
      fulfilment: "delivery",
      branch_id: branchId,
      items,
      scheduled_for: when === "later" && scheduledFor ? new Date(scheduledFor).toISOString() : undefined,
    };
  }, [kitchen, branchId, items, ready, when, scheduledFor]);

  // Server quote: contract prices, tiers, delivery and tax are all priced by the API
  useEffect(() => {
    if (!payload) {
      // eslint-disable-next-line react-hooks/set-state-in-effect
      setQuote(null);
      setQuoteError("");
      return;
    }
    let live = true;
    setQuoting(true);
    const timer = setTimeout(() => {
      api<{ data: Quote }>("orders/quote", { body: payload })
        .then((r) => live && (setQuote(r.data), setQuoteError("")))
        .catch((e) => live && (setQuote(null), setQuoteError(e instanceof ClientApiError ? e.first : dict.common.error)))
        .finally(() => live && setQuoting(false));
    }, 400);
    return () => {
      live = false;
      clearTimeout(timer);
    };
  }, [payload, dict.common.error]);

  const place = async () => {
    if (!payload) return;
    setPlacing(true);
    try {
      const res = await api<{ data: Order }>("orders", {
        body: { ...payload, payment_method: payment, po_number: po || undefined, notes: notes || undefined },
      });
      toast(b.placed);
      reload();
      router.push(`/${locale}/orders/${res.data.id}`);
    } catch (e) {
      toast(e instanceof ClientApiError ? e.first : dict.common.error, "error");
      setPlacing(false);
    }
  };

  if (!canOrder && account.status === "active") {
    return <EmptyState icon="info" title={b.viewerOnly} />;
  }

  if (branches.length === 0) {
    return <EmptyState icon="building" title={b.noBranch} action={<LinkButton href={`/${locale}/business/branches`}>{b.addBranch}</LinkButton>} />;
  }

  const creditAfter = quote?.credit_available !== undefined ? quote.credit_available - quote.total : null;

  return (
    <div className="grid gap-6 p-4 sm:p-8 xl:grid-cols-[1fr_22rem]">
      <div className="min-w-0 space-y-6">
        {/* Where and from whom */}
        <section className="card grid gap-4 p-5 sm:grid-cols-2">
          <label className="block">
            <span className="mb-2 block text-sm font-semibold">{b.branch}</span>
            <select className="field" value={branchId ?? ""} onChange={(e) => { setBranchId(Number(e.target.value)); setSlug(""); setKitchen(null); setLines({}); }}>
              {branches.map((x) => <option key={x.id} value={x.id}>{x.name}{x.area ? ` · ${x.area}` : ""}</option>)}
            </select>
          </label>
          <label className="block">
            <span className="mb-2 block text-sm font-semibold">{b.supplier}</span>
            <select className="field" value={slug} onChange={(e) => { setSlug(e.target.value); setLines({}); setDetails({}); requested.current.clear(); }} disabled={!suppliers}>
              <option value="">{suppliers ? b.chooseSupplier : "…"}</option>
              {suppliers?.map((k) => <option key={k.id} value={k.slug}>{k.name}{k.distance_km != null ? ` · ${k.distance_km} km` : ""}</option>)}
            </select>
          </label>
        </section>

        {/* Product table */}
        {!slug ? null : !kitchen ? (
          <Loading />
        ) : (
          <section className="card overflow-hidden">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line p-4">
              <div className="relative w-full max-w-xs">
                <Icon name="search" className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
                <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={b.searchProducts} className="field h-10 ps-9 text-sm" />
              </div>
              <span className="text-sm text-muted">{b.priceList}: <b className="text-ink">{prices?.price_list ?? b.cataloguePrices}</b></span>
            </div>

            {visible.length === 0 ? (
              <p className="p-10 text-center text-muted">{b.noProducts}</p>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-sm">
                  <thead className="bg-sand/60 text-start text-xs text-muted">
                    <tr>
                      <th className="p-3 text-start font-semibold">{b.product}</th>
                      <th className="p-3 text-end font-semibold">{b.yourPrice}</th>
                      <th className="w-28 p-3 text-center font-semibold">{b.qty}</th>
                      <th className="w-24 p-3 text-end font-semibold">{b.lineTotal}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-line">
                    {visible.map((d) => {
                      const line = lines[d.id];
                      const qty = line?.qty ?? 0;
                      const unit = unitPrice(prices, d, qty);
                      const tiers = prices?.prices[d.id]?.tiers ?? [];
                      const detail = details[d.id];
                      const required = (detail?.options ?? []).filter((o) => o.is_required);

                      return (
                        <tr key={d.id} className={clsx(qty > 0 && "bg-brand-50/40", d.is_sold_out && "opacity-50")}>
                          <td className="p-3">
                            <div className="flex items-center gap-3">
                              <FoodImage src={d.photo} alt={d.name} seed={d.id} className="size-10 shrink-0 rounded-xl" sizes="40px" />
                              <div className="min-w-0">
                                <p className="font-semibold">{d.name}</p>
                                <p className="text-xs text-muted">
                                  {d.portion_size ?? d.section}
                                  {d.portions_left != null && <span className="font-semibold text-saffron-500"> · {d.portions_left} {dict.dish.left}</span>}
                                  {tiers.length > 1 && ` · ${tiers.filter((x) => x.min_quantity > 1).map((x) => t(b.tiers, { qty: x.min_quantity, price: usd(x.price) })).join(" · ")}`}
                                </p>
                                {qty > 0 && required.length > 0 && (
                                  <div className="mt-2 flex flex-wrap gap-2">
                                    {required.map((o) => (
                                      <select key={o.id} value={line.options[o.id] ?? ""} onChange={(e) => setOption(d.id, o.id, Number(e.target.value))} className="field h-8 w-auto py-0 text-xs" aria-label={o.name}>
                                        {o.values.map((v) => <option key={v.id} value={v.id}>{o.name}: {v.name}{v.price.amount > 0 ? ` (+${usd(v.price.amount)})` : ""}</option>)}
                                      </select>
                                    ))}
                                  </div>
                                )}
                              </div>
                            </div>
                          </td>
                          <td className="p-3 text-end tabular-nums">
                            <span className="font-bold">{usd(unit)}</span>
                            {unit < d.price.amount && <span className="block text-xs text-muted line-through">{usd(d.price.amount)}</span>}
                          </td>
                          <td className="p-3">
                            <input
                              type="number"
                              min={0}
                              max={10000}
                              inputMode="numeric"
                              value={qty || ""}
                              placeholder="0"
                              disabled={d.is_sold_out}
                              onChange={(e) => setQty(d.id, Number(e.target.value))}
                              className="field h-10 text-center tabular-nums"
                              aria-label={`${b.qty} ${d.name}`}
                            />
                          </td>
                          <td className="p-3 text-end font-semibold tabular-nums">{qty > 0 ? usd(unit * qty) : "—"}</td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            )}
          </section>
        )}
      </div>

      {/* Order summary */}
      <aside className="xl:sticky xl:top-24 xl:self-start">
        <div className="card space-y-4 p-5">
          <h2 className="font-sans text-lg font-bold">{b.summary}</h2>

          <div>
            <p className="mb-2 text-sm font-semibold">{b.deliveryDate}</p>
            <div className="flex gap-2">
              {(["now", "later"] as const).map((w) => (
                <button key={w} onClick={() => setWhen(w)} className={clsx("chip flex-1 justify-center py-2 text-sm", when === w ? "bg-ink text-white" : "bg-sand")}>
                  {w === "now" ? b.asap : b.scheduled}
                </button>
              ))}
            </div>
            {when === "later" && <input type="datetime-local" min={minDate} value={scheduledFor} onChange={(e) => setScheduledFor(e.target.value)} className="field mt-2" />}
          </div>

          <div>
            <p className="mb-2 text-sm font-semibold">{b.payment}</p>
            <div className="space-y-2">
              {account.credit.limit > 0 && (
                <PayOption active={payment === "credit"} onClick={() => setPayment("credit")} title={b.onAccount} hint={t(b.onAccountHint, { days: account.credit.payment_terms_days })} />
              )}
              <PayOption active={payment === "cash"} onClick={() => setPayment("cash")} title={b.cash} />
            </div>
          </div>

          <input className="field" placeholder={`${b.poNumber} (${dict.common.optional})`} value={po} onChange={(e) => setPo(e.target.value.slice(0, 50))} dir="ltr" />
          <textarea className="field resize-none" rows={2} placeholder={b.notes} value={notes} onChange={(e) => setNotes(e.target.value.slice(0, 500))} />

          <div className="space-y-2 border-t border-line pt-4 text-sm">
            {count === 0 ? (
              <p className="text-center text-muted">{b.emptyOrder}</p>
            ) : (
              <>
                <Row label={t(b.items, { n: count })} value={quote ? usd(quote.subtotal) : "…"} />
                {quote && quote.discount > 0 && <Row label={b.discount} value={`−${usd(quote.discount)}`} />}
                {quote && <Row label={dict.cart.deliveryFee} value={usd(quote.delivery_fee)} />}
                {quote && (quote.tax ?? 0) > 0 && <Row label={t(b.tax, { rate: quote.tax_rate ?? 0 })} value={usd(quote.tax ?? 0)} />}
                <div className="flex items-baseline justify-between border-t border-line pt-3">
                  <span className="font-bold">{b.total}</span>
                  <span className="text-2xl font-bold tabular-nums">{quote ? usd(quote.total) : "…"}</span>
                </div>
                {payment === "credit" && creditAfter !== null && (
                  <p className={clsx("text-end text-xs", creditAfter < 0 ? "font-semibold text-rose-700" : "text-muted")}>
                    {b.creditAfter}: {usd(creditAfter)}
                  </p>
                )}
              </>
            )}
            {quoting && <div className="flex justify-center text-brand-600"><Spinner /></div>}
            {quoteError && <p className="rounded-2xl bg-rose-50 p-3 text-rose-700" role="alert">{quoteError}</p>}
          </div>

          <Button size="lg" className="w-full" disabled={!quote || quoting || account.status !== "active"} loading={placing} onClick={place}>
            {b.place}
          </Button>
          {kitchen && (
            <Link href={`/${locale}/kitchens/${kitchen.slug}`} className="block text-center text-xs text-muted hover:text-brand-700">{kitchen.name}</Link>
          )}
        </div>
      </aside>
    </div>
  );
}

function PayOption({ active, onClick, title, hint }: { active: boolean; onClick: () => void; title: string; hint?: string }) {
  return (
    <button onClick={onClick} className={clsx("w-full rounded-2xl px-4 py-3 text-start ring-1", active ? "bg-brand-50 ring-brand-400" : "ring-line")}>
      <span className="block text-sm font-semibold">{title}</span>
      {hint && <span className="block text-xs text-muted">{hint}</span>}
    </button>
  );
}

function Row({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex justify-between">
      <span className="text-muted">{label}</span>
      <span className="font-semibold tabular-nums">{value}</span>
    </div>
  );
}

export default function NewOrderPage() {
  const { dict } = useI18n();

  return (
    <>
      <PageHeader title={dict.business.newOrder} />
      <Suspense fallback={<Loading />}>
        <OrderDesk />
      </Suspense>
    </>
  );
}
