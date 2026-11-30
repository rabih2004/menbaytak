"use client";

import clsx from "clsx";
import { useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import type { Address } from "@/lib/types";
import { useI18n, useSpot } from "../providers";
import { Button } from "../ui/button";
import { Icon } from "../ui/icons";
import { MapView } from "./map";

/** Pin on the map + building, floor, apartment and a landmark — addresses here are landmark-based. */
export function AddressForm({ initial, onSaved }: { initial?: Address; onSaved: (a: Address) => void }) {
  const { dict } = useI18n();
  const { spot } = useSpot();
  const [pos, setPos] = useState({ lat: initial?.lat ?? spot?.lat ?? 33.8938, lng: initial?.lng ?? spot?.lng ?? 35.5018 });
  const [form, setForm] = useState({
    label: initial?.label ?? "home",
    area: initial?.area ?? "",
    street: initial?.street ?? "",
    building: initial?.building ?? "",
    floor: initial?.floor ?? "",
    apartment: initial?.apartment ?? "",
    landmark: initial?.landmark ?? "",
    contact_phone: initial?.contact_phone ?? "",
  });
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  const set = (key: keyof typeof form) => (e: React.ChangeEvent<HTMLInputElement>) => setForm((f) => ({ ...f, [key]: e.target.value }));

  const save = async () => {
    setBusy(true);
    setError("");
    try {
      const body = { ...form, ...pos };
      const res = initial
        ? await api<{ data: Address }>(`addresses/${initial.id}`, { method: "PUT", body })
        : await api<{ data: Address }>("addresses", { body });
      onSaved(res.data);
    } catch (e) {
      setError(e instanceof ClientApiError ? e.first : dict.common.error);
    } finally {
      setBusy(false);
    }
  };

  const labels = [
    ["home", dict.account.home],
    ["work", dict.account.work],
    ["other", dict.account.other],
  ] as const;

  return (
    <div className="space-y-4">
      <MapView draggable={pos} onMove={setPos} className="h-64" zoom={16} />
      <p className="text-xs text-muted">{dict.account.dragPin}</p>

      <div className="flex gap-2">
        {labels.map(([value, label]) => (
          <button key={value} type="button" onClick={() => setForm((f) => ({ ...f, label: value }))} className={clsx("chip px-4 py-2", form.label === value ? "bg-ink text-white" : "bg-sand")}>
            {label}
          </button>
        ))}
      </div>

      <div className="grid grid-cols-2 gap-3">
        <input className="field col-span-2" placeholder={dict.account.area} value={form.area} onChange={set("area")} />
        <input className="field col-span-2" placeholder={dict.account.street} value={form.street} onChange={set("street")} />
        <input className="field col-span-2" placeholder={dict.account.building} value={form.building} onChange={set("building")} />
        <input className="field" placeholder={dict.account.floor} value={form.floor} onChange={set("floor")} />
        <input className="field" placeholder={dict.account.apartment} value={form.apartment} onChange={set("apartment")} />
        <input className="field col-span-2" placeholder={dict.account.landmark} value={form.landmark} onChange={set("landmark")} />
        <input className="field col-span-2" placeholder={dict.account.phone} value={form.contact_phone} onChange={set("contact_phone")} inputMode="tel" dir="ltr" />
      </div>

      {error && <p className="text-sm text-rose-700" role="alert">{error}</p>}

      <Button className="w-full" onClick={save} loading={busy}>
        <Icon name="check" className="size-4.5" />
        {dict.common.save}
      </Button>
    </div>
  );
}
