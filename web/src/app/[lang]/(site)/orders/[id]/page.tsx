"use client";

import clsx from "clsx";
import Link from "next/link";
import { useParams, useRouter } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { MapView, type MapMarker } from "@/components/site/map";
import { RequireAuth } from "@/components/site/require-auth";
import { useCart, useI18n } from "@/components/providers";
import { Button } from "@/components/ui/button";
import { Icon } from "@/components/ui/icons";
import { Badge, FoodImage, Spinner } from "@/components/ui/misc";
import { Modal, useToast } from "@/components/ui/overlay";
import { t } from "@/i18n";
import { api, ClientApiError } from "@/lib/client";
import { echo } from "@/lib/echo";
import { dateTime, lbp, time, usd } from "@/lib/format";
import type { Order } from "@/lib/types";

const DELIVERY_STEPS = ["placed", "preparing", "ready", "on_the_way", "delivered"] as const;
const PICKUP_STEPS = ["placed", "preparing", "ready", "delivered"] as const;
const stepIndex = (status: string) =>
  ({ scheduled: 0, placed: 0, accepted: 1, preparing: 1, ready: 2, picked_up: 3, on_the_way: 3, delivered: 4 })[status] ?? -1;

function Tracking({ id }: { id: string }) {
  const { locale, dict } = useI18n();
  const { load } = useCart();
  const router = useRouter();
  const toast = useToast();
  const [order, setOrder] = useState<Order | null>(null);
  const [driverPos, setDriverPos] = useState<{ lat: number; lng: number } | null>(null);
  const [eta, setEta] = useState<number | null>(null);
  const [modal, setModal] = useState<"cancel" | "rate" | "help" | null>(null);

  const refresh = useCallback(
    () =>
      api<{ data: Order }>(`orders/${id}`)
        // Returning from the payment page: confirm with the provider straight away
        .then((r) => (r.data.status === "pending_payment" ? api<{ data: Order }>(`orders/${id}/payment/check`, { method: "POST" }) : r))
        .then((r) => setOrder(r.data))
        .catch(() => router.replace(`/${locale}/orders`)),
    [id, locale, router],
  );

  useEffect(() => {
    refresh();
    const poll = setInterval(refresh, 20000); // fallback if WebSockets are blocked

    const channel = echo()?.private(`order.${id}`);
    channel?.listen(".order.status", () => refresh());
    channel?.listen(".driver.location", (e: { lat: number; lng: number; eta_minutes: number | null }) => {
      setDriverPos({ lat: e.lat, lng: e.lng });
      setEta(e.eta_minutes);
    });

    return () => {
      clearInterval(poll);
      echo()?.leave(`order.${id}`);
    };
  }, [id, refresh]);

  if (!order) return <div className="grid place-items-center py-24 text-brand-600"><Spinner className="size-8" /></div>;

  const steps = order.fulfilment === "pickup" ? PICKUP_STEPS : DELIVERY_STEPS;
  const current = order.fulfilment === "pickup" && order.status === "delivered" ? 3 : stepIndex(order.status);
  const failed = ["rejected", "cancelled", "failed"].includes(order.status);
  const driver = order.driver ? { ...order.driver, ...(driverPos ?? {}) } : null;

  const markers: MapMarker[] = [];
  if (order.kitchen?.lat) markers.push({ id: "k", lat: order.kitchen.lat, lng: order.kitchen.lng, kind: "kitchen", label: order.kitchen.name });
  if (order.address?.lat) markers.push({ id: "h", lat: Number(order.address.lat), lng: Number(order.address.lng), kind: "home" });
  if (driver?.lat && driver.lng) markers.push({ id: "d", lat: driver.lat, lng: driver.lng, kind: "driver", label: driver.first_name });

  const stepLabel = (s: string) =>
    ({ placed: dict.order.placedAt, preparing: dict.dashboard.preparing, ready: dict.dashboard.ready, on_the_way: dict.dashboard.out, delivered: order.fulfilment === "pickup" ? dict.cart.pickup : dict.order.title })[s] ?? s;

  const reorder = async () => {
    const r = await api<{ data: { kitchen_id: number; items: { dish_id: number; quantity: number; option_value_ids: number[]; notes: string | null }[] } }>(`orders/${order.id}/reorder`);
    const named = order.items?.filter((i) => i.dish_id) ?? [];
    load({
      kitchen: { id: order.kitchen!.id, slug: order.kitchen!.slug, name: order.kitchen!.name },
      items: r.data.items.map((i, idx) => {
        const src = named[idx];
        const options = (src?.options ?? []).map((o, j) => ({ id: i.option_value_ids[j], name: `${o.option}: ${o.value}`, price: o.price.amount }));
        return { key: `${i.dish_id}:${idx}`, dish_id: i.dish_id, name: src?.name ?? "", photo: null, unit_price: src?.unit_price.amount ?? 0, options, quantity: i.quantity, notes: i.notes ?? "" };
      }),
    });
    router.push(`/${locale}/cart`);
  };

  return (
    <div className="grid gap-6 lg:grid-cols-[1fr_22rem]">
      <div className="space-y-6">
        {/* Status */}
        <section className="card p-6">
          <div className="flex items-start justify-between gap-4">
            <div>
              <p className="text-sm text-muted">{dict.order.title} #{order.number}</p>
              <h1 className="mt-1 text-2xl font-bold sm:text-3xl">{order.status_label}</h1>
              {!failed && order.status !== "delivered" && (
                <p className="mt-1 text-muted">
                  {order.status === "on_the_way" || order.status === "picked_up"
                    ? `${dict.order.eta} ${eta ? `${eta} ${dict.common.min}` : time(order.estimated_delivery_at, locale)}`
                    : order.estimated_ready_at && `${dict.order.readyAt} ${time(order.estimated_ready_at, locale)}`}
                </p>
              )}
              {failed && order.cancel_reason && <p className="mt-1 text-rose-700">{order.cancel_reason}</p>}
            </div>
            {!failed && order.status !== "delivered" && <span className="mt-2 size-3 shrink-0 animate-pulse-ring rounded-full bg-brand-500" />}
          </div>

          {!failed && (
            <ol className="mt-6 flex items-center">
              {steps.map((s, i) => (
                <li key={s} className="flex flex-1 items-center last:flex-none">
                  <div className="flex flex-col items-center gap-1.5">
                    <span className={clsx("grid size-8 place-items-center rounded-full text-xs font-bold", i <= current ? "bg-brand-600 text-white" : "bg-sand text-muted")}>
                      {i < current || order.status === "delivered" ? <Icon name="check" className="size-4" /> : i + 1}
                    </span>
                    <span className={clsx("hidden text-[0.7rem] font-semibold sm:block", i <= current ? "text-ink" : "text-muted")}>{stepLabel(s)}</span>
                  </div>
                  {i < steps.length - 1 && <span className={clsx("mx-1 h-1 flex-1 rounded-full", i < current ? "bg-brand-600" : "bg-sand")} />}
                </li>
              ))}
            </ol>
          )}
        </section>

        {/* Back from the payment page: confirm with the provider */}
        {order.status === "pending_payment" && (
          <section className="card flex flex-wrap items-center gap-4 border-2 border-saffron-400 p-5">
            <Icon name="wallet" className="size-6 text-saffron-500" />
            <p className="flex-1 font-semibold">{order.status_label}</p>
            <Button onClick={() => refresh()}>{dict.common.retry}</Button>
          </section>
        )}

        {/* Codes */}
        {!failed && !["delivered", "pending_payment"].includes(order.status) && (
          <section className="card flex items-center gap-5 bg-ink p-6 text-white">
            <div className="flex-1">
              <p className="text-sm font-semibold text-white/70">{order.fulfilment === "pickup" ? dict.order.pickupCode : dict.order.pin}</p>
              <p className="mt-1 font-mono text-4xl font-bold tracking-[0.3em]" dir="ltr">{order.fulfilment === "pickup" ? order.pickup_code : order.delivery_pin}</p>
              <p className="mt-2 text-sm text-white/70">{order.fulfilment === "pickup" ? dict.order.pickupHint : dict.order.pinHint}</p>
            </div>
            <Icon name="shield" className="size-12 text-brand-300" />
          </section>
        )}

        {markers.length > 0 && order.fulfilment === "delivery" && !failed && order.status !== "delivered" && (
          <MapView markers={markers} route={markers.filter((m) => m.kind !== "driver").map((m) => [m.lat, m.lng] as [number, number])} className="h-80" />
        )}

        {/* Driver */}
        {driver && !failed && (
          <section className="card flex items-center gap-4 p-5">
            <FoodImage src={driver.photo} alt={driver.first_name} seed={`driver-${driver.id}`} className="size-14 shrink-0 rounded-full" sizes="56px" />
            <div className="min-w-0 flex-1">
              <p className="text-sm text-muted">{dict.order.driver}</p>
              <p className="flex items-center gap-2 font-bold">
                {driver.first_name}
                {driver.is_verified && <Badge tone="olive" icon="shield">{dict.order.verified}</Badge>}
              </p>
              {driver.vehicle && <p className="text-sm text-muted">{[driver.vehicle.color, driver.vehicle.type].filter(Boolean).join(" ")} · <span dir="ltr" className="font-mono">{driver.vehicle.plate}</span></p>}
            </div>
            {driver.rating && <span className="text-sm font-semibold">★ {driver.rating}</span>}
          </section>
        )}

        {/* Actions */}
        <div className="flex flex-wrap gap-3">
          {order.can_cancel && <Button variant="secondary" onClick={() => setModal("cancel")}>{dict.order.cancel}</Button>}
          {order.can_review && <Button onClick={() => setModal("rate")}><Icon name="star" className="size-4.5" />{dict.order.rate}</Button>}
          {["delivered", "cancelled", "rejected"].includes(order.status) && <Button variant="secondary" onClick={reorder}>{dict.order.reorder}</Button>}
          <Button variant="ghost" onClick={() => setModal("help")}><Icon name="info" className="size-4.5" />{dict.order.help}</Button>
        </div>
      </div>

      {/* Receipt */}
      <aside className="card h-fit space-y-4 p-5">
        <div className="flex items-center gap-3">
          <FoodImage src={order.kitchen?.logo ?? null} alt={order.kitchen?.name ?? ""} seed={order.kitchen?.slug ?? order.id} className="size-12 rounded-2xl" sizes="48px" />
          <div>
            <p className="font-bold">{order.kitchen?.name}</p>
            <p className="text-xs text-muted">{dateTime(order.created_at, locale)}</p>
          </div>
        </div>
        <ul className="space-y-2 border-y border-line py-4 text-sm">
          {order.items?.map((i) => (
            <li key={i.id} className="flex justify-between gap-3">
              <span><span className="font-bold">{i.quantity}×</span> {i.name}{i.options.length > 0 && <span className="block text-xs text-muted">{i.options.map((o) => o.value).join(", ")}</span>}</span>
              <span className="font-semibold">{usd(i.line_total.amount)}</span>
            </li>
          ))}
        </ul>
        <dl className="space-y-1.5 text-sm">
          <div className="flex justify-between"><dt className="text-muted">{dict.cart.subtotal}</dt><dd>{usd(order.subtotal.amount)}</dd></div>
          {order.discount.amount > 0 && <div className="flex justify-between text-olive-700"><dt>{dict.cart.discount}</dt><dd>−{usd(order.discount.amount)}</dd></div>}
          {order.fulfilment === "delivery" && <div className="flex justify-between"><dt className="text-muted">{dict.cart.deliveryFee}</dt><dd>{usd(order.delivery_fee.amount)}</dd></div>}
          {order.tip.amount > 0 && <div className="flex justify-between"><dt className="text-muted">{dict.cart.tip}</dt><dd>{usd(order.tip.amount)}</dd></div>}
          {order.tax && order.tax.amount > 0 && <div className="flex justify-between"><dt className="text-muted">{t(dict.business.tax, { rate: order.tax_rate ?? 0 })}</dt><dd>{usd(order.tax.amount)}</dd></div>}
          <div className="flex justify-between border-t border-line pt-2 text-base font-bold"><dt>{dict.cart.total}</dt><dd>{usd(order.total.amount)}</dd></div>
          {order.total_lbp && <p className="text-end text-xs text-muted">≈ {lbp(order.total_lbp, locale)}</p>}
        </dl>
        <p className="text-xs text-muted">{order.payment_method.toUpperCase()} · {order.payment_status}</p>
        {order.business && (
          <div className="space-y-1 rounded-2xl bg-sand/60 p-3 text-xs">
            <p className="font-semibold">{order.business.company} · {order.business.branch}</p>
            {order.business.po_number && <p>{dict.business.poNumber}: <span className="font-mono">{order.business.po_number}</span></p>}
            {order.business.invoice && (
              <Link href={`/${locale}/business/invoices/${order.business.invoice.id}`} className="font-semibold text-brand-700">
                {dict.business.invoice} {order.business.invoice.number}
              </Link>
            )}
          </div>
        )}
      </aside>

      <CancelModal open={modal === "cancel"} onClose={() => setModal(null)} order={order} onDone={() => { setModal(null); refresh(); }} />
      <RateModal open={modal === "rate"} onClose={() => setModal(null)} order={order} onDone={() => { setModal(null); toast(dict.order.thanks); refresh(); }} />
      <HelpModal open={modal === "help"} onClose={() => setModal(null)} order={order} onDone={() => { setModal(null); toast(dict.order.sent); }} />
    </div>
  );
}

function CancelModal({ open, onClose, order, onDone }: { open: boolean; onClose: () => void; order: Order; onDone: () => void }) {
  const { dict } = useI18n();
  const toast = useToast();
  const [reason, setReason] = useState("");
  const [busy, setBusy] = useState(false);

  return (
    <Modal open={open} onClose={onClose} title={dict.order.cancel}>
      <label className="block">
        <span className="mb-2 block text-sm font-semibold">{dict.order.cancelReason}</span>
        <textarea value={reason} onChange={(e) => setReason(e.target.value)} rows={3} className="field" />
      </label>
      <Button
        variant="danger"
        className="mt-4 w-full"
        disabled={!reason.trim()}
        loading={busy}
        onClick={async () => {
          setBusy(true);
          try {
            await api(`orders/${order.id}/cancel`, { body: { reason } });
            onDone();
          } catch (e) {
            toast(e instanceof ClientApiError ? e.first : dict.common.error, "error");
          } finally {
            setBusy(false);
          }
        }}
      >
        {dict.order.cancelConfirm}
      </Button>
    </Modal>
  );
}

function StarInput({ label, value, onChange }: { label: string; value: number; onChange: (v: number) => void }) {
  return (
    <div className="flex items-center justify-between gap-3">
      <span className="text-sm font-semibold">{label}</span>
      <div className="flex" dir="ltr">
        {[1, 2, 3, 4, 5].map((n) => (
          <button key={n} type="button" onClick={() => onChange(n)} aria-label={`${n}`} className={clsx("px-0.5 text-2xl transition", n <= value ? "text-saffron-400" : "text-line hover:text-saffron-100")}>★</button>
        ))}
      </div>
    </div>
  );
}

function RateModal({ open, onClose, order, onDone }: { open: boolean; onClose: () => void; order: Order; onDone: () => void }) {
  const { dict } = useI18n();
  const toast = useToast();
  const [k, setK] = useState({ rating: 5, taste: 5, portion: 5, packaging: 5, comment: "" });
  const [d, setD] = useState({ rating: 5, on_time: 5, politeness: 5 });
  const [busy, setBusy] = useState(false);

  return (
    <Modal open={open} onClose={onClose} title={dict.order.rate}>
      <div className="space-y-6">
        <section className="space-y-3">
          <h3 className="font-sans font-bold">{dict.order.rateKitchen}</h3>
          <StarInput label={order.kitchen?.name ?? ""} value={k.rating} onChange={(v) => setK({ ...k, rating: v })} />
          <StarInput label={dict.order.taste} value={k.taste} onChange={(v) => setK({ ...k, taste: v })} />
          <StarInput label={dict.order.portionSize} value={k.portion} onChange={(v) => setK({ ...k, portion: v })} />
          <StarInput label={dict.order.packaging} value={k.packaging} onChange={(v) => setK({ ...k, packaging: v })} />
          <textarea value={k.comment} onChange={(e) => setK({ ...k, comment: e.target.value })} rows={3} placeholder={dict.order.comment} className="field" />
        </section>
        {order.driver && (
          <section className="space-y-3 border-t border-line pt-5">
            <h3 className="font-sans font-bold">{dict.order.rateDriver}</h3>
            <StarInput label={order.driver.first_name} value={d.rating} onChange={(v) => setD({ ...d, rating: v })} />
            <StarInput label={dict.order.onTime} value={d.on_time} onChange={(v) => setD({ ...d, on_time: v })} />
            <StarInput label={dict.order.politeness} value={d.politeness} onChange={(v) => setD({ ...d, politeness: v })} />
          </section>
        )}
        <Button
          className="w-full"
          loading={busy}
          onClick={async () => {
            setBusy(true);
            try {
              await api(`orders/${order.id}/reviews`, { body: { kitchen: { ...k, comment: k.comment || undefined }, driver: order.driver ? d : undefined } });
              onDone();
            } catch (e) {
              toast(e instanceof ClientApiError ? e.first : dict.common.error, "error");
            } finally {
              setBusy(false);
            }
          }}
        >
          {dict.order.submit}
        </Button>
      </div>
    </Modal>
  );
}

function HelpModal({ open, onClose, order, onDone }: { open: boolean; onClose: () => void; order: Order; onDone: () => void }) {
  const { locale, dict } = useI18n();
  const toast = useToast();
  const [category, setCategory] = useState("missing_item");
  const [message, setMessage] = useState("");
  const [busy, setBusy] = useState(false);

  const categories: [string, string][] = locale === "ar"
    ? [["missing_item", "صنف ناقص"], ["wrong_order", "طلب خاطئ"], ["late", "تأخير"], ["food_safety", "مشكلة سلامة غذاء"], ["driver_behaviour", "سلوك السائق"], ["payment", "الدفع"], ["other", "أخرى"]]
    : [["missing_item", "Missing item"], ["wrong_order", "Wrong order"], ["late", "Late delivery"], ["food_safety", "Food safety issue"], ["driver_behaviour", "Driver behaviour"], ["payment", "Payment"], ["other", "Other"]];

  return (
    <Modal open={open} onClose={onClose} title={dict.order.help}>
      <div className="space-y-4">
        <label className="block">
          <span className="mb-2 block text-sm font-semibold">{dict.order.problemSubject}</span>
          <select value={category} onChange={(e) => setCategory(e.target.value)} className="field">
            {categories.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
          </select>
        </label>
        <label className="block">
          <span className="mb-2 block text-sm font-semibold">{dict.order.problemDetails}</span>
          <textarea value={message} onChange={(e) => setMessage(e.target.value)} rows={4} className="field" />
        </label>
        <Button
          className="w-full"
          disabled={message.trim().length < 3}
          loading={busy}
          onClick={async () => {
            setBusy(true);
            try {
              await api("tickets", { body: { order_id: order.id, category, subject: categories.find((c) => c[0] === category)?.[1] ?? category, message } });
              onDone();
            } catch (e) {
              toast(e instanceof ClientApiError ? e.first : dict.common.error, "error");
            } finally {
              setBusy(false);
            }
          }}
        >
          {dict.order.submit}
        </Button>
      </div>
    </Modal>
  );
}

export default function OrderPage() {
  const { id } = useParams<{ id: string }>();

  return (
    <div className="mx-auto max-w-6xl px-4 py-8">
      <RequireAuth>
        <Tracking id={id} />
      </RequireAuth>
    </div>
  );
}
