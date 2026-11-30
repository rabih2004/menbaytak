"use client";

import clsx from "clsx";
import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { PageHeader, useMyKitchen } from "@/components/kitchen-dashboard/shell";
import { useI18n } from "@/components/providers";
import { Button } from "@/components/ui/button";
import { Icon } from "@/components/ui/icons";
import { Badge, Spinner } from "@/components/ui/misc";
import { Modal, useToast } from "@/components/ui/overlay";
import { t } from "@/i18n";
import { api, ClientApiError } from "@/lib/client";
import { echo } from "@/lib/echo";
import { time, usd } from "@/lib/format";
import type { Order } from "@/lib/types";

type Board = { new: Order[]; preparing: Order[]; ready: Order[]; out: Order[] };

const PREP_CHIPS = [15, 30, 45, 60, 90];

/** Repeating two-tone chime until the cook looks at the new order (Web Audio, no file needed). */
function useAlarm() {
  const ctx = useRef<AudioContext | null>(null);
  const timer = useRef<ReturnType<typeof setInterval> | null>(null);
  const [enabled, setEnabled] = useState(false);

  const chime = useCallback(() => {
    const ac = ctx.current;
    if (!ac) return;
    [880, 1175].forEach((freq, i) => {
      const osc = ac.createOscillator();
      const gain = ac.createGain();
      osc.frequency.value = freq;
      osc.type = "sine";
      gain.gain.setValueAtTime(0.0001, ac.currentTime + i * 0.22);
      gain.gain.exponentialRampToValueAtTime(0.5, ac.currentTime + i * 0.22 + 0.02);
      gain.gain.exponentialRampToValueAtTime(0.0001, ac.currentTime + i * 0.22 + 0.35);
      osc.connect(gain).connect(ac.destination);
      osc.start(ac.currentTime + i * 0.22);
      osc.stop(ac.currentTime + i * 0.22 + 0.4);
    });
  }, []);

  useEffect(() => () => {
    if (timer.current) clearInterval(timer.current);
  }, []);

  return useMemo(
    () => ({
      enabled,
      enable: () => {
        ctx.current ??= new AudioContext();
        ctx.current.resume();
        setEnabled(true);
        chime();
      },
      start: () => {
        if (timer.current || !ctx.current) return;
        chime();
        timer.current = setInterval(chime, 2500);
      },
      stop: () => {
        if (timer.current) clearInterval(timer.current);
        timer.current = null;
      },
    }),
    [enabled, chime],
  );
}

export default function BoardPage() {
  const { dict } = useI18n();
  const { kitchen, reload } = useMyKitchen();
  const toast = useToast();
  const alarm = useAlarm();
  const [board, setBoard] = useState<Board | null>(null);
  const [paused, setPaused] = useState(kitchen.is_paused);
  const [accepting, setAccepting] = useState<Order | null>(null);
  const [rejecting, setRejecting] = useState<Order | null>(null);
  const [handing, setHanding] = useState<Order | null>(null);
  const [now, setNow] = useState(() => Date.now());
  const [seen, setSeen] = useState<ReadonlySet<number>>(() => new Set());
  const markSeen = useCallback((id: number) => setSeen((s) => (s.has(id) ? s : new Set(s).add(id))), []);

  const load = useCallback(async () => {
    const r = await api<{ data: Board; is_paused: boolean }>("kitchen/orders/board");
    setBoard(r.data);
    setPaused(r.is_paused);
  }, []);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- async fetch, state is set after the response
    load();
    const poll = setInterval(load, 15000);
    const clock = setInterval(() => setNow(Date.now()), 1000);
    const channel = echo()?.private(`kitchen.${kitchen.id}`);
    channel?.listen(".order.status", () => load());

    return () => {
      clearInterval(poll);
      clearInterval(clock);
      echo()?.leave(`kitchen.${kitchen.id}`);
    };
  }, [kitchen.id, load]);

  // Ring while there are new orders the cook hasn't opened yet
  useEffect(() => {
    const unseen = board?.new.some((o) => !seen.has(o.id));
    if (unseen) alarm.start(); else alarm.stop();
    if (unseen && document.hidden) document.title = `🔔 ${dict.dashboard.newOrderAlert}`;
    else document.title = dict.dashboard.title;
  }, [board, seen, alarm, dict]);

  const act = async (fn: () => Promise<unknown>) => {
    try {
      await fn();
      await load();
    } catch (e) {
      toast(e instanceof ClientApiError ? e.first : dict.common.error, "error");
    }
  };

  const togglePause = (minutes?: number) =>
    act(async () => {
      await api("kitchen/pause", { body: { paused: !paused, minutes } });
      await reload();
    });

  const columns: { key: keyof Board; title: string; tone: string }[] = [
    { key: "new", title: dict.dashboard.newOrders, tone: "bg-brand-600" },
    { key: "preparing", title: dict.dashboard.preparing, tone: "bg-saffron-500" },
    { key: "ready", title: dict.dashboard.ready, tone: "bg-olive-600" },
    { key: "out", title: dict.dashboard.out, tone: "bg-sky-600" },
  ];

  return (
    <>
      <PageHeader title={dict.dashboard.board}>
        <button onClick={alarm.enabled ? undefined : alarm.enable} className={clsx("chip px-3 py-2", alarm.enabled ? "bg-olive-50 text-olive-700" : "animate-pulse bg-saffron-100 text-saffron-500")}>
          <Icon name="bell" className="size-4" />
          {alarm.enabled ? dict.dashboard.soundOn : dict.dashboard.soundOff}
        </button>
        <Button variant={paused ? "olive" : "secondary"} size="sm" onClick={() => togglePause()}>
          <Icon name={paused ? "play" : "pause"} className="size-4" />
          {paused ? dict.dashboard.resume : dict.dashboard.pause}
        </Button>
        <Badge tone={paused ? "danger" : "olive"}>{paused ? dict.dashboard.pausedNow : dict.dashboard.open}</Badge>
      </PageHeader>

      {!board ? (
        <div className="grid place-items-center py-24 text-brand-600"><Spinner className="size-8" /></div>
      ) : (
        <div className="grid gap-4 p-4 sm:p-6 md:grid-cols-2 xl:grid-cols-4">
          {columns.map((col) => (
            <section key={col.key} className="flex min-h-40 flex-col rounded-[var(--radius-card)] bg-sand/70 p-3">
              <h2 className="mb-3 flex items-center gap-2 px-1 font-sans text-sm font-bold">
                <span className={clsx("size-2.5 rounded-full", col.tone)} />
                {col.title}
                <span className="ms-auto rounded-full bg-white px-2 text-xs">{board[col.key].length}</span>
              </h2>
              <div className="space-y-3">
                {board[col.key].length === 0 && <p className="py-6 text-center text-sm text-muted">{dict.dashboard.emptyColumn}</p>}
                {board[col.key].map((o) => (
                  <OrderCard
                    key={o.id}
                    order={o}
                    now={now}
                    fresh={col.key === "new" && !seen.has(o.id)}
                    onOpen={() => markSeen(o.id)}
                  >
                    {col.key === "new" && (
                      <div className="flex gap-2">
                        <Button size="sm" className="flex-1" onClick={() => { markSeen(o.id); setAccepting(o); }}>{dict.dashboard.accept}</Button>
                        <Button size="sm" variant="secondary" onClick={() => { markSeen(o.id); setRejecting(o); }}>{dict.dashboard.reject}</Button>
                      </div>
                    )}
                    {col.key === "preparing" && (
                      <Button size="sm" variant="olive" className="w-full" onClick={() => act(() => api(`kitchen/orders/${o.id}/ready`, { method: "POST" }))}>
                        <Icon name="check" className="size-4" />{dict.dashboard.markReady}
                      </Button>
                    )}
                    {col.key === "ready" && (o.delivery_by === "platform" ? (
                      <div className="rounded-xl bg-white p-3 text-center">
                        <p className="text-xs text-muted">{dict.dashboard.orderCode}</p>
                        <p className="font-mono text-2xl font-bold tracking-widest" dir="ltr">{o.pickup_code}</p>
                        <p className="mt-1 text-xs font-semibold text-olive-700">{o.delivery?.status === "at_kitchen" ? dict.dashboard.driverHere : o.driver ? `${dict.dashboard.driverComing} · ${o.driver.first_name}` : ""}</p>
                      </div>
                    ) : (
                      <Button size="sm" className="w-full" onClick={() => setHanding(o)}>{dict.dashboard.handOver}</Button>
                    ))}
                  </OrderCard>
                ))}
              </div>
            </section>
          ))}
        </div>
      )}

      <Modal open={!!accepting} onClose={() => setAccepting(null)} title={`${dict.dashboard.accept} #${accepting?.number ?? ""}`}>
        <p className="mb-3 font-semibold">{dict.dashboard.prepTime}</p>
        <div className="grid grid-cols-3 gap-2 sm:grid-cols-5">
          {PREP_CHIPS.map((m) => (
            <Button
              key={m}
              variant="secondary"
              onClick={() => {
                const o = accepting!;
                setAccepting(null);
                act(() => api(`kitchen/orders/${o.id}/accept`, { body: { prep_minutes: m } }));
              }}
            >
              {t(dict.dashboard.minutes, { n: m })}
            </Button>
          ))}
        </div>
        <p className="mt-4 text-xs text-muted">{dict.dashboard.defaultPrep}: {kitchen.prep_minutes}</p>
      </Modal>

      <ReasonModal
        open={!!rejecting}
        title={`${dict.dashboard.reject} #${rejecting?.number ?? ""}`}
        label={dict.dashboard.rejectReason}
        onClose={() => setRejecting(null)}
        onSubmit={(reason) => {
          const o = rejecting!;
          setRejecting(null);
          act(() => api(`kitchen/orders/${o.id}/reject`, { body: { reason } }));
        }}
      />

      <ReasonModal
        open={!!handing}
        title={`${dict.dashboard.handOver} #${handing?.number ?? ""}`}
        label={dict.dashboard.customerCode}
        numeric
        onClose={() => setHanding(null)}
        onSubmit={(code) => {
          const o = handing!;
          setHanding(null);
          act(() => api(`kitchen/orders/${o.id}/complete`, { body: { code } }));
        }}
      />
    </>
  );
}

function OrderCard({ order, now, fresh, onOpen, children }: { order: Order; now: number; fresh: boolean; onOpen: () => void; children: React.ReactNode }) {
  const { locale, dict } = useI18n();
  const deadline = order.accept_deadline_at ? Math.max(0, Math.round((new Date(order.accept_deadline_at).getTime() - now) / 1000)) : null;

  return (
    <article onMouseEnter={onOpen} onFocus={onOpen} tabIndex={0} className={clsx("rounded-2xl bg-white p-4 shadow-sm ring-1 transition", fresh ? "animate-pulse-ring ring-brand-400" : "ring-line")}>
      <header className="flex items-start justify-between gap-2">
        <div>
          <p className="font-mono text-sm font-bold" dir="ltr">#{order.number}</p>
          <p className="text-xs text-muted">{order.customer?.name} · {time(order.created_at, locale)}</p>
        </div>
        <div className="text-end">
          <p className="font-bold">{usd(order.total.amount)}</p>
          <p className="text-[0.7rem] uppercase text-muted">{order.payment_method}</p>
        </div>
      </header>

      <div className="mt-2 flex flex-wrap gap-1.5">
        <Badge tone={order.fulfilment === "pickup" ? "info" : "brand"}>{order.fulfilment === "pickup" ? dict.cart.pickup : dict.cart.delivery}</Badge>
        {order.scheduled_for && <Badge tone="saffron">{dict.dashboard.scheduledFor} {time(order.scheduled_for, locale)}</Badge>}
        {order.status === "placed" && deadline !== null && (
          <Badge tone={deadline < 60 ? "danger" : "gray"} icon="clock">{dict.dashboard.acceptBy} {Math.floor(deadline / 60)}:{String(deadline % 60).padStart(2, "0")}</Badge>
        )}
        {order.estimated_ready_at && order.status !== "placed" && <Badge tone="gray" icon="clock">{time(order.estimated_ready_at, locale)}</Badge>}
      </div>

      <ul className="my-3 space-y-1 border-y border-line py-3 text-sm">
        {order.items?.map((i) => (
          <li key={i.id}>
            <span className="font-bold">{i.quantity}×</span> {i.name}
            {i.options.length > 0 && <span className="block ps-5 text-xs text-muted">{i.options.map((op) => op.value).join(", ")}</span>}
            {i.notes && <span className="block ps-5 text-xs text-brand-700">“{i.notes}”</span>}
          </li>
        ))}
      </ul>

      {order.notes && <p className="mb-3 rounded-xl bg-saffron-100 p-2 text-xs"><b>{dict.dashboard.notes}:</b> {order.notes}</p>}

      {children}
    </article>
  );
}

function ReasonModal({ open, title, label, numeric, onClose, onSubmit }: { open: boolean; title: string; label: string; numeric?: boolean; onClose: () => void; onSubmit: (v: string) => void }) {
  const { dict } = useI18n();
  const [value, setValue] = useState("");

  return (
    <Modal open={open} onClose={() => { setValue(""); onClose(); }} title={title}>
      <label className="block">
        <span className="mb-2 block text-sm font-semibold">{label}</span>
        {numeric ? (
          <input inputMode="numeric" maxLength={6} value={value} onChange={(e) => setValue(e.target.value.replace(/\D/g, ""))} className="field text-center font-mono text-2xl tracking-[0.4em]" dir="ltr" autoFocus />
        ) : (
          <textarea value={value} onChange={(e) => setValue(e.target.value)} rows={3} className="field" autoFocus />
        )}
      </label>
      <Button className="mt-4 w-full" disabled={value.trim().length < (numeric ? 4 : 3)} onClick={() => { onSubmit(value.trim()); setValue(""); }}>
        {dict.common.save}
      </Button>
    </Modal>
  );
}
