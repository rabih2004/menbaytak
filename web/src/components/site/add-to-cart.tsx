"use client";

import clsx from "clsx";
import { useMemo, useState } from "react";
import { t } from "@/i18n";
import { usd } from "@/lib/format";
import type { Dish } from "@/lib/types";
import { useCart, useI18n } from "../providers";
import { Button } from "../ui/button";
import { Icon } from "../ui/icons";
import { Badge } from "../ui/misc";
import { useToast } from "../ui/overlay";

/** Options, quantity and notes for one dish, then adds it to the single-kitchen cart. */
export function AddToCartForm({ dish, kitchen, onDone }: { dish: Dish; kitchen: { id: number; slug: string; name: string }; onDone?: () => void }) {
  const { dict } = useI18n();
  const { add, replaceWith } = useCart();
  const toast = useToast();
  const [picked, setPicked] = useState<Record<number, number[]>>(() =>
    Object.fromEntries((dish.options ?? []).filter((o) => o.type === "single" && o.is_required && o.values[0]).map((o) => [o.id, [o.values[0].id]])),
  );
  const [qty, setQty] = useState(1);
  const [notes, setNotes] = useState("");
  const [conflict, setConflict] = useState(false);

  const options = useMemo(() => dish.options ?? [], [dish.options]);
  const chosen = useMemo(
    () => options.flatMap((o) => o.values.filter((v) => picked[o.id]?.includes(v.id)).map((v) => ({ id: v.id, name: `${o.name}: ${v.name}`, price: v.price.amount }))),
    [options, picked],
  );
  const missing = options.some((o) => o.is_required && (picked[o.id]?.length ?? 0) < Math.max(1, o.min_select));
  const unit = dish.price.amount + chosen.reduce((s, o) => s + o.price, 0);
  const maxQty = Math.min(50, dish.portions_left ?? 50);

  const toggle = (optionId: number, valueId: number, single: boolean, max: number) =>
    setPicked((p) => {
      const cur = p[optionId] ?? [];
      if (single) return { ...p, [optionId]: [valueId] };
      if (cur.includes(valueId)) return { ...p, [optionId]: cur.filter((v) => v !== valueId) };
      return cur.length >= max ? p : { ...p, [optionId]: [...cur, valueId] };
    });

  const item = { dish_id: dish.id, name: dish.name, photo: dish.photo, unit_price: dish.price.amount, options: chosen, quantity: qty, notes };

  const submit = () => {
    if (add(kitchen, item) === "other_kitchen") {
      setConflict(true);
      return;
    }
    toast(dict.dish.added);
    onDone?.();
  };

  if (dish.is_sold_out) {
    return <Badge tone="danger" className="text-sm">{dict.dish.soldOut}</Badge>;
  }

  return (
    <div className="space-y-6">
      {options.map((o) => (
        <fieldset key={o.id}>
          <legend className="mb-2 flex w-full items-center justify-between font-bold">
            {o.name}
            <span className="text-xs font-semibold text-muted">
              {o.is_required ? dict.dish.required : o.type === "multiple" ? t(dict.dish.chooseUpTo, { n: o.max_select }) : ""}
            </span>
          </legend>
          <div className="space-y-2">
            {o.values.map((v) => {
              const on = picked[o.id]?.includes(v.id) ?? false;
              return (
                <label key={v.id} className={clsx("flex cursor-pointer items-center gap-3 rounded-2xl px-4 py-3 ring-1 transition", on ? "bg-brand-50 ring-brand-400" : "ring-line hover:ring-brand-200")}>
                  <input
                    type={o.type === "single" ? "radio" : "checkbox"}
                    name={`opt-${o.id}`}
                    checked={on}
                    onChange={() => toggle(o.id, v.id, o.type === "single", o.max_select)}
                    className="size-4 accent-brand-600"
                  />
                  <span className="flex-1">{v.name}</span>
                  {v.price.amount > 0 && <span className="text-sm font-semibold text-muted">+{usd(v.price.amount)}</span>}
                </label>
              );
            })}
          </div>
        </fieldset>
      ))}

      <label className="block">
        <span className="mb-2 block font-bold">{dict.dish.notes} <span className="text-xs font-normal text-muted">({dict.common.optional})</span></span>
        <textarea value={notes} onChange={(e) => setNotes(e.target.value.slice(0, 255))} rows={2} placeholder={dict.dish.notesPlaceholder} className="field resize-none" />
      </label>

      {conflict ? (
        <div className="rounded-2xl bg-saffron-100 p-4">
          <p className="text-sm font-semibold">{dict.dish.otherKitchen}</p>
          <div className="mt-3 flex gap-2">
            <Button size="sm" onClick={() => { replaceWith(kitchen, item); toast(dict.dish.added); onDone?.(); }}>{dict.dish.newCart}</Button>
            <Button size="sm" variant="secondary" onClick={() => setConflict(false)}>{dict.common.cancel}</Button>
          </div>
        </div>
      ) : (
        <div className="flex items-center gap-3">
          <div className="flex items-center rounded-full ring-1 ring-line">
            <button onClick={() => setQty((q) => Math.max(1, q - 1))} className="grid size-11 place-items-center" aria-label="-"><Icon name="minus" className="size-4" /></button>
            <span className="w-8 text-center font-bold" aria-label={dict.dish.quantity}>{qty}</span>
            <button onClick={() => setQty((q) => Math.min(maxQty, q + 1))} className="grid size-11 place-items-center" aria-label="+"><Icon name="plus" className="size-4" /></button>
          </div>
          <Button className="flex-1" size="lg" disabled={missing} onClick={submit}>
            {dict.dish.add} · {usd(unit * qty)}
          </Button>
        </div>
      )}
    </div>
  );
}
