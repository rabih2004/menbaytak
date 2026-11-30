"use client";

import clsx from "clsx";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useMemo, useState } from "react";
import { AddressForm } from "@/components/site/address-form";
import { useCart, useI18n, useSpot } from "@/components/providers";
import { Button, LinkButton } from "@/components/ui/button";
import { Icon } from "@/components/ui/icons";
import { EmptyState, FoodImage, Spinner } from "@/components/ui/misc";
import { Modal, useToast } from "@/components/ui/overlay";
import { api, ClientApiError, isSignedIn } from "@/lib/client";
import { lbp, usd } from "@/lib/format";
import type { Address, Meta, Order, Quote } from "@/lib/types";

const TIPS = [0, 1, 2, 3];

export default function CartPage() {
  const { locale, dict } = useI18n();
  const { cart, setQuantity, subtotal, clear } = useCart();
  const { spot } = useSpot();
  const router = useRouter();
  const toast = useToast();

  const [signedIn, setSignedIn] = useState(false);
  const [addresses, setAddresses] = useState<Address[]>([]);
  const [payments, setPayments] = useState<Meta["payment_methods"]>([]);
  const [addingAddress, setAddingAddress] = useState(false);

  const [fulfilment, setFulfilment] = useState<"delivery" | "pickup">("delivery");
  const [addressId, setAddressId] = useState<number | null>(null);
  const [when, setWhen] = useState<"now" | "later">("now");
  const [scheduledFor, setScheduledFor] = useState("");
  const [payment, setPayment] = useState("cash");
  const [coupon, setCoupon] = useState("");
  const [appliedCoupon, setAppliedCoupon] = useState("");
  const [tip, setTip] = useState(0);
  const [notes, setNotes] = useState("");
  const [leaveAtDoor, setLeaveAtDoor] = useState(false);

  const [quote, setQuote] = useState<Quote | null>(null);
  const [quoteError, setQuoteError] = useState("");
  const [quoting, setQuoting] = useState(false);
  const [placing, setPlacing] = useState(false);
  // Earliest time a scheduled order can be placed for (one hour from now)
  const [minDate] = useState(() => new Date(Date.now() + 60 * 60 * 1000).toISOString().slice(0, 16));

  useEffect(() => {
    const yes = isSignedIn();
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setSignedIn(yes);
    api<{ data: Meta }>("meta").then((r) => setPayments(r.data.payment_methods));
    if (yes) {
      api<{ data: Address[] }>("addresses").then((r) => {
        setAddresses(r.data);
        const preferred = r.data.find((a) => a.id === spot?.addressId) ?? r.data.find((a) => a.is_default) ?? r.data[0];
        setAddressId(preferred?.id ?? null);
      });
    }
  }, [spot?.addressId]);

  const items = useMemo(
    () => cart.items.map((i) => ({ dish_id: i.dish_id, quantity: i.quantity, option_value_ids: i.options.map((o) => o.id), notes: i.notes || undefined })),
    [cart.items],
  );

  const payload = useMemo(() => {
    if (!cart.kitchen) return null;
    return {
      kitchen_id: cart.kitchen.id,
      fulfilment,
      address_id: fulfilment === "delivery" ? addressId : null,
      items,
      coupon: appliedCoupon || undefined,
      tip,
      scheduled_for: when === "later" && scheduledFor ? new Date(scheduledFor).toISOString() : undefined,
    };
  }, [cart.kitchen, fulfilment, addressId, items, appliedCoupon, tip, when, scheduledFor]);

  // Live server-side quote: prices, fees and every kitchen rule are checked by the API
  useEffect(() => {
    if (!signedIn || !payload || (payload.fulfilment === "delivery" && !payload.address_id)) {
      // eslint-disable-next-line react-hooks/set-state-in-effect
      setQuote(null);
      return;
    }
    let live = true;
    setQuoting(true);
    const timer = setTimeout(() => {
      api<{ data: Quote }>("orders/quote", { body: payload })
        .then((r) => live && (setQuote(r.data), setQuoteError("")))
        .catch((e) => live && (setQuote(null), setQuoteError(e instanceof ClientApiError ? e.first : dict.common.error)))
        .finally(() => live && setQuoting(false));
    }, 300);
    return () => {
      live = false;
      clearTimeout(timer);
    };
  }, [payload, signedIn, dict.common.error]);

  const place = async () => {
    if (!payload) return;
    setPlacing(true);
    try {
      const res = await api<{ data: Order; payment_url: string | null }>("orders", {
        body: { ...payload, payment_method: payment, notes: notes || undefined, leave_at_door: leaveAtDoor, return_url: `${window.location.origin}/${locale}/orders/__ID__` },
      });
      clear();
      // Online payment: continue on the provider's page, which returns to the order page
      if (res.payment_url) window.location.assign(res.payment_url);
      else router.push(`/${locale}/orders/${res.data.id}`);
    } catch (e) {
      toast(e instanceof ClientApiError ? e.first : dict.common.error, "error");
    } finally {
      setPlacing(false);
    }
  };

  if (!cart.kitchen || cart.items.length === 0) {
    return (
      <div className="mx-auto max-w-3xl px-4 py-10">
        <EmptyState icon="cart" title={dict.cart.empty} text={dict.cart.emptyHint} action={<LinkButton href={`/${locale}/kitchens`}>{dict.cart.browse}</LinkButton>} />
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-6xl px-4 py-8">
      <h1 className="mb-6 text-3xl font-bold">{dict.cart.title}</h1>

      <div className="grid gap-8 lg:grid-cols-[1fr_24rem]">
        <div className="space-y-6">
          {/* Items */}
          <section className="card p-5">
            <p className="mb-4 text-sm text-muted">
              {dict.cart.from}{" "}
              <Link href={`/${locale}/kitchens/${cart.kitchen.slug}`} className="font-bold text-ink hover:text-brand-700">{cart.kitchen.name}</Link>
            </p>
            <ul className="divide-y divide-line">
              {cart.items.map((item) => (
                <li key={item.key} className="flex items-center gap-4 py-4 first:pt-0 last:pb-0">
                  <FoodImage src={item.photo} alt={item.name} seed={item.dish_id} className="size-16 shrink-0 rounded-2xl" sizes="64px" />
                  <div className="min-w-0 flex-1">
                    <p className="font-semibold">{item.name}</p>
                    {item.options.length > 0 && <p className="text-xs text-muted">{item.options.map((o) => o.name).join(" · ")}</p>}
                    {item.notes && <p className="text-xs text-muted italic">“{item.notes}”</p>}
                    <p className="mt-1 text-sm font-bold text-brand-700">{usd((item.unit_price + item.options.reduce((s, o) => s + o.price, 0)) * item.quantity)}</p>
                  </div>
                  <div className="flex items-center rounded-full ring-1 ring-line">
                    <button onClick={() => setQuantity(item.key, item.quantity - 1)} className="grid size-9 place-items-center" aria-label={item.quantity === 1 ? dict.cart.remove : "-"}>
                      <Icon name={item.quantity === 1 ? "trash" : "minus"} className="size-4" />
                    </button>
                    <span className="w-6 text-center text-sm font-bold">{item.quantity}</span>
                    <button onClick={() => setQuantity(item.key, Math.min(50, item.quantity + 1))} className="grid size-9 place-items-center" aria-label="+">
                      <Icon name="plus" className="size-4" />
                    </button>
                  </div>
                </li>
              ))}
            </ul>
          </section>

          {!signedIn ? (
            <section className="card p-6 text-center">
              <p className="mb-4 font-semibold">{dict.cart.signInToOrder}</p>
              <LinkButton href={`/${locale}/login?next=/${locale}/cart`}>{dict.nav.signIn}</LinkButton>
            </section>
          ) : (
            <>
              {/* Fulfilment */}
              <section className="card space-y-4 p-5">
                <h2 className="font-sans text-lg font-bold">{dict.cart.fulfilment}</h2>
                <div className="grid grid-cols-2 gap-2 rounded-full bg-sand p-1">
                  {(["delivery", "pickup"] as const).map((f) => (
                    <button key={f} onClick={() => setFulfilment(f)} className={clsx("rounded-full py-2.5 text-sm font-bold transition", fulfilment === f ? "bg-white shadow" : "text-muted")}>
                      {f === "delivery" ? dict.cart.delivery : dict.cart.pickup}
                    </button>
                  ))}
                </div>

                {fulfilment === "delivery" && (
                  <div className="space-y-2">
                    <p className="text-sm font-semibold">{dict.cart.address}</p>
                    {addresses.map((a) => (
                      <label key={a.id} className={clsx("flex cursor-pointer items-center gap-3 rounded-2xl p-3 ring-1", addressId === a.id ? "bg-brand-50 ring-brand-400" : "ring-line")}>
                        <input type="radio" name="address" checked={addressId === a.id} onChange={() => setAddressId(a.id)} className="accent-brand-600" />
                        <span className="min-w-0 flex-1">
                          <span className="block font-semibold capitalize">{a.label}</span>
                          <span className="block truncate text-sm text-muted">{[a.area, a.building, a.floor && `${dict.account.floor} ${a.floor}`, a.landmark].filter(Boolean).join(" · ")}</span>
                        </span>
                        {!a.is_serviceable && <Icon name="alert" className="size-5 text-saffron-500" />}
                      </label>
                    ))}
                    <button onClick={() => setAddingAddress(true)} className="flex items-center gap-2 text-sm font-semibold text-brand-700">
                      <Icon name="plus" className="size-4" />
                      {dict.cart.addAddress}
                    </button>
                    <label className="flex items-center gap-2 pt-2 text-sm">
                      <input type="checkbox" checked={leaveAtDoor} onChange={(e) => setLeaveAtDoor(e.target.checked)} className="accent-brand-600" />
                      {dict.cart.leaveAtDoor}
                    </label>
                  </div>
                )}
              </section>

              {/* When */}
              <section className="card space-y-3 p-5">
                <h2 className="font-sans text-lg font-bold">{dict.cart.when}</h2>
                <div className="flex flex-wrap gap-2">
                  {(["now", "later"] as const).map((w) => (
                    <button key={w} onClick={() => setWhen(w)} className={clsx("chip px-4 py-2 text-sm", when === w ? "bg-ink text-white" : "bg-sand")}>
                      {w === "now" ? dict.cart.now : dict.cart.schedule}
                    </button>
                  ))}
                </div>
                {when === "later" && <input type="datetime-local" min={minDate} value={scheduledFor} onChange={(e) => setScheduledFor(e.target.value)} className="field" />}
              </section>

              {/* Payment, coupon, tip, notes */}
              <section className="card space-y-5 p-5">
                <div>
                  <h2 className="mb-3 font-sans text-lg font-bold">{dict.cart.payment}</h2>
                  <div className="grid gap-2 sm:grid-cols-3">
                    {payments.map((p) => (
                      <button key={p.value} onClick={() => setPayment(p.value)} className={clsx("rounded-2xl px-4 py-3 text-sm font-semibold ring-1", payment === p.value ? "bg-brand-50 ring-brand-400" : "ring-line")}>
                        {p.label}
                      </button>
                    ))}
                  </div>
                </div>

                <div>
                  <p className="mb-2 text-sm font-semibold">{dict.cart.coupon}</p>
                  <div className="flex gap-2">
                    <input value={coupon} onChange={(e) => setCoupon(e.target.value.toUpperCase())} className="field" dir="ltr" />
                    <Button variant="secondary" onClick={() => setAppliedCoupon(coupon.trim())}>{dict.cart.apply}</Button>
                  </div>
                </div>

                {fulfilment === "delivery" && (
                  <div>
                    <p className="mb-2 text-sm font-semibold">{dict.cart.tip}</p>
                    <div className="flex gap-2">
                      {TIPS.map((v) => (
                        <button key={v} onClick={() => setTip(v)} className={clsx("chip flex-1 justify-center py-2 text-sm", tip === v ? "bg-olive-600 text-white" : "bg-sand")}>
                          {v === 0 ? dict.cart.noTip : usd(v)}
                        </button>
                      ))}
                    </div>
                  </div>
                )}

                <label className="block">
                  <span className="mb-2 block text-sm font-semibold">{dict.cart.notes}</span>
                  <textarea value={notes} onChange={(e) => setNotes(e.target.value.slice(0, 500))} rows={2} className="field resize-none" />
                </label>
              </section>
            </>
          )}
        </div>

        {/* Summary */}
        <aside className="lg:sticky lg:top-24 lg:self-start">
          <div className="card space-y-3 p-5">
            <Row label={dict.cart.subtotal} value={usd(quote?.subtotal ?? subtotal)} />
            {quote && quote.discount > 0 && <Row label={dict.cart.discount} value={`−${usd(quote.discount)}`} accent />}
            {fulfilment === "delivery" && <Row label={dict.cart.deliveryFee} value={quote ? usd(quote.delivery_fee) : "—"} />}
            {tip > 0 && <Row label={dict.cart.tip} value={usd(tip)} />}
            <div className="border-t border-line pt-3">
              <div className="flex items-baseline justify-between">
                <span className="font-bold">{dict.cart.total}</span>
                <span className="text-2xl font-bold">{quote ? usd(quote.total) : usd(subtotal + tip)}</span>
              </div>
              {quote?.total_lbp && <p className="text-end text-sm text-muted">≈ {lbp(quote.total_lbp, locale)}</p>}
              {quote?.estimated_minutes && <p className="mt-1 flex items-center justify-end gap-1 text-xs text-muted"><Icon name="clock" className="size-3.5" />~{quote.estimated_minutes} {dict.common.min}</p>}
            </div>

            {quoting && <div className="flex justify-center text-brand-600"><Spinner /></div>}
            {quoteError && <p className="rounded-2xl bg-rose-50 p-3 text-sm text-rose-700" role="alert">{quoteError}</p>}

            <Button size="lg" className="w-full" disabled={!signedIn || !quote || quoting} loading={placing} onClick={place}>
              {dict.cart.placeOrder}
            </Button>
          </div>
        </aside>
      </div>

      <Modal open={addingAddress} onClose={() => setAddingAddress(false)} title={dict.cart.addAddress}>
        {addingAddress && (
          <AddressForm
            onSaved={(a) => {
              setAddresses((all) => [a, ...all]);
              setAddressId(a.id);
              setAddingAddress(false);
              toast(dict.account.addressSaved);
            }}
          />
        )}
      </Modal>
    </div>
  );
}

function Row({ label, value, accent }: { label: string; value: string; accent?: boolean }) {
  return (
    <div className="flex justify-between text-sm">
      <span className="text-muted">{label}</span>
      <span className={clsx("font-semibold", accent && "text-olive-700")}>{value}</span>
    </div>
  );
}
