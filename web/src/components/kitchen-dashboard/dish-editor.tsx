"use client";

import clsx from "clsx";
import Image from "next/image";
import { useState } from "react";
import { useI18n } from "../providers";
import { Button } from "../ui/button";
import { Icon } from "../ui/icons";
import { useToast } from "../ui/overlay";
import { api, ClientApiError } from "@/lib/client";
import type { Dish, Meta } from "@/lib/types";

export type EditableDish = Dish & {
  translations?: { name: Record<string, string>; description: Record<string, string> };
  edit?: {
    menu_section_id: number | null;
    category_id: number | null;
    daily_capacity: number | null;
    is_available: boolean;
    is_sold_out: boolean;
    status: string;
    allergen_ids: number[];
    dietary_tag_ids: number[];
  };
  options?: (NonNullable<Dish["options"]>[number] & {
    name_translations?: Record<string, string>;
    values: (NonNullable<Dish["options"]>[number]["values"][number] & { name_translations?: Record<string, string> })[];
  })[];
};

type OptionDraft = {
  name: { ar: string; en: string };
  type: "single" | "multiple";
  is_required: boolean;
  max_select: number;
  values: { name: { ar: string; en: string }; price: string }[];
};

const tr = (t: Record<string, string> | undefined, fallback: string) => ({ ar: t?.ar ?? fallback, en: t?.en ?? "" });

export function DishEditor({
  dish,
  sections,
  meta,
  onSaved,
}: {
  dish?: EditableDish;
  sections: { id: number; name: Record<string, string> }[];
  meta: Meta;
  onSaved: () => void;
}) {
  const { locale, dict } = useI18n();
  const toast = useToast();
  const d = dict.dashboard;

  const [form, setForm] = useState({
    name: tr(dish?.translations?.name, dish?.name ?? ""),
    description: tr(dish?.translations?.description, dish?.description ?? ""),
    price: dish ? String(dish.price.amount) : "",
    compare_at_price: dish?.compare_at_price ? String(dish.compare_at_price.amount) : "",
    menu_section_id: (dish?.edit?.menu_section_id ?? sections[0]?.id ?? null) as number | null,
    category_id: (dish?.edit?.category_id ?? null) as number | null,
    serves: dish?.serves ?? 1,
    portion_size: dish?.portion_size ?? "",
    prep_minutes: dish?.prep_minutes ? String(dish.prep_minutes) : "",
    daily_capacity: dish?.edit?.daily_capacity ? String(dish.edit.daily_capacity) : "",
    min_notice_hours: dish?.min_notice_hours ?? 0,
    available_days: dish?.available_days ?? null,
    is_main: dish?.is_main ?? false,
    allergen_ids: dish?.edit?.allergen_ids ?? [],
    dietary_tag_ids: dish?.edit?.dietary_tag_ids ?? [],
  });

  const [options, setOptions] = useState<OptionDraft[]>(
    (dish?.options ?? []).map((o) => ({
      name: tr(o.name_translations, o.name),
      type: o.type,
      is_required: o.is_required,
      max_select: o.max_select,
      values: o.values.map((v) => ({ name: tr(v.name_translations, v.name), price: String(v.price.amount) })),
    })),
  );

  const [photos, setPhotos] = useState(dish?.photos ?? []);
  const [busy, setBusy] = useState(false);

  const set = <K extends keyof typeof form>(key: K, value: (typeof form)[K]) => setForm((f) => ({ ...f, [key]: value }));
  const toggleId = (key: "allergen_ids" | "dietary_tag_ids", id: number) =>
    set(key, form[key].includes(id) ? form[key].filter((x) => x !== id) : [...form[key], id]);

  const save = async () => {
    setBusy(true);
    try {
      const body = {
        name: { ar: form.name.ar, en: form.name.en || null },
        description: { ar: form.description.ar || null, en: form.description.en || null },
        price: Number(form.price),
        compare_at_price: form.compare_at_price ? Number(form.compare_at_price) : null,
        menu_section_id: form.menu_section_id,
        category_id: form.category_id,
        serves: Number(form.serves),
        portion_size: form.portion_size || null,
        prep_minutes: form.prep_minutes ? Number(form.prep_minutes) : null,
        daily_capacity: form.daily_capacity ? Number(form.daily_capacity) : null,
        min_notice_hours: Number(form.min_notice_hours),
        available_days: form.available_days,
        is_main: form.is_main,
        allergen_ids: form.allergen_ids,
        dietary_tag_ids: form.dietary_tag_ids,
        options: options
          .filter((o) => o.name.ar.trim() && o.values.some((v) => v.name.ar.trim()))
          .map((o) => ({
            name: { ar: o.name.ar, en: o.name.en || null },
            type: o.type,
            is_required: o.is_required,
            max_select: o.type === "single" ? 1 : Math.max(1, o.max_select),
            values: o.values.filter((v) => v.name.ar.trim()).map((v) => ({ name: { ar: v.name.ar, en: v.name.en || null }, price: Number(v.price || 0) })),
          })),
      };

      if (dish) await api(`kitchen/dishes/${dish.id}`, { method: "PUT", body });
      else await api("kitchen/dishes", { body });

      toast(d.saved);
      onSaved();
    } catch (e) {
      toast(e instanceof ClientApiError ? e.first : dict.common.error, "error");
    } finally {
      setBusy(false);
    }
  };

  const upload = async (file: File) => {
    if (!dish) return;
    const fd = new FormData();
    fd.append("photo", file);
    try {
      const r = await api<{ data: { id: number; url: string } }>(`kitchen/dishes/${dish.id}/photos`, { form: fd });
      setPhotos((p) => [...p, r.data]);
    } catch (e) {
      toast(e instanceof ClientApiError ? e.first : dict.common.error, "error");
    }
  };

  return (
    <div className="space-y-6">
      <Bilingual label={d.dishName} value={form.name} onChange={(v) => set("name", v)} />
      <Bilingual label={d.description} value={form.description} onChange={(v) => set("description", v)} area />

      <div className="grid gap-3 sm:grid-cols-3">
        <Field label={d.price}><input type="number" min="0.1" step="0.25" value={form.price} onChange={(e) => set("price", e.target.value)} className="field" dir="ltr" /></Field>
        <Field label={d.comparePrice}><input type="number" min="0" step="0.25" value={form.compare_at_price} onChange={(e) => set("compare_at_price", e.target.value)} className="field" dir="ltr" /></Field>
        <Field label={d.serves}><input type="number" min="1" max="50" value={form.serves} onChange={(e) => set("serves", Number(e.target.value))} className="field" /></Field>
        <Field label={d.section}>
          <select value={form.menu_section_id ?? ""} onChange={(e) => set("menu_section_id", e.target.value ? Number(e.target.value) : null)} className="field">
            {sections.map((s) => <option key={s.id} value={s.id}>{s.name[locale] || s.name.ar}</option>)}
          </select>
        </Field>
        <Field label={d.category}>
          <select value={form.category_id ?? ""} onChange={(e) => set("category_id", e.target.value ? Number(e.target.value) : null)} className="field">
            <option value="">—</option>
            {meta.categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
          </select>
        </Field>
        <Field label={d.portionSize}><input value={form.portion_size} onChange={(e) => set("portion_size", e.target.value)} className="field" placeholder="500 g" /></Field>
        <Field label={d.prepMinutes}><input type="number" min="1" value={form.prep_minutes} onChange={(e) => set("prep_minutes", e.target.value)} className="field" /></Field>
        <Field label={d.dailyCapacity}><input type="number" min="1" value={form.daily_capacity} onChange={(e) => set("daily_capacity", e.target.value)} placeholder={d.unlimited} className="field" /></Field>
        <Field label={d.minNotice}><input type="number" min="0" max="168" value={form.min_notice_hours} onChange={(e) => set("min_notice_hours", Number(e.target.value))} className="field" /></Field>
      </div>

      <Field label={d.availableDays}>
        <div className="flex flex-wrap gap-2">
          <button type="button" onClick={() => set("available_days", null)} className={clsx("chip px-3 py-1.5", form.available_days === null ? "bg-ink text-white" : "bg-sand")}>{d.everyDay}</button>
          {dict.common.days.map((name, i) => {
            const on = form.available_days?.includes(i) ?? false;
            return (
              <button key={i} type="button" onClick={() => {
                const cur = form.available_days ?? [];
                const next = on ? cur.filter((x) => x !== i) : [...cur, i].sort();
                set("available_days", next.length ? next : null);
              }} className={clsx("chip px-3 py-1.5", on ? "bg-brand-600 text-white" : "bg-sand")}>
                {name.slice(0, 3)}
              </button>
            );
          })}
        </div>
      </Field>

      <label className="flex items-center gap-2 font-semibold">
        <input type="checkbox" checked={form.is_main} onChange={(e) => set("is_main", e.target.checked)} className="size-4 accent-brand-600" />
        ⭐ {d.mainDish}
      </label>

      <Field label={d.allergens}>
        <div className="flex flex-wrap gap-2">
          {meta.allergens.map((a) => (
            <button key={a.id} type="button" onClick={() => toggleId("allergen_ids", a.id)} className={clsx("chip px-3 py-1.5", form.allergen_ids.includes(a.id) ? "bg-saffron-500 text-white" : "bg-sand")}>{a.name}</button>
          ))}
        </div>
      </Field>

      <Field label={d.dietary}>
        <div className="flex flex-wrap gap-2">
          {meta.dietary_tags.map((tg) => (
            <button key={tg.id} type="button" onClick={() => toggleId("dietary_tag_ids", tg.id)} className={clsx("chip px-3 py-1.5", form.dietary_tag_ids.includes(tg.id) ? "bg-olive-600 text-white" : "bg-sand")}>{tg.name}</button>
          ))}
        </div>
      </Field>

      {/* Options builder */}
      <section className="space-y-3">
        <div className="flex items-center justify-between">
          <h3 className="font-sans font-bold">{d.options}</h3>
          <Button size="sm" variant="secondary" type="button" onClick={() => setOptions((o) => [...o, { name: { ar: "", en: "" }, type: "single", is_required: true, max_select: 1, values: [{ name: { ar: "", en: "" }, price: "0" }] }])}>
            <Icon name="plus" className="size-4" />{d.addOption}
          </Button>
        </div>
        {options.map((o, oi) => {
          const update = (patch: Partial<OptionDraft>) => setOptions((all) => all.map((x, i) => (i === oi ? { ...x, ...patch } : x)));
          return (
            <div key={oi} className="space-y-3 rounded-2xl bg-sand/60 p-4">
              <div className="grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
                <input className="field" dir="rtl" placeholder={`${d.optionName} · العربية`} value={o.name.ar} onChange={(e) => update({ name: { ...o.name, ar: e.target.value } })} />
                <input className="field" dir="ltr" placeholder={`${d.optionName} · English`} value={o.name.en} onChange={(e) => update({ name: { ...o.name, en: e.target.value } })} />
                <button type="button" onClick={() => setOptions((all) => all.filter((_, i) => i !== oi))} className="grid size-11 place-items-center rounded-full text-rose-600 hover:bg-rose-50" aria-label={dict.common.delete}><Icon name="trash" /></button>
              </div>
              <div className="flex flex-wrap items-center gap-3 text-sm">
                <select value={o.type} onChange={(e) => update({ type: e.target.value as OptionDraft["type"] })} className="field w-auto">
                  <option value="single">{d.single}</option>
                  <option value="multiple">{d.multiple}</option>
                </select>
                <label className="flex items-center gap-2"><input type="checkbox" checked={o.is_required} onChange={(e) => update({ is_required: e.target.checked })} className="accent-brand-600" />{dict.dish.required}</label>
                {o.type === "multiple" && (
                  <label className="flex items-center gap-2">max <input type="number" min={1} value={o.max_select} onChange={(e) => update({ max_select: Number(e.target.value) })} className="field w-20" /></label>
                )}
              </div>
              {o.values.map((v, vi) => {
                const updateValue = (patch: Partial<OptionDraft["values"][number]>) => update({ values: o.values.map((x, i) => (i === vi ? { ...x, ...patch } : x)) });
                return (
                  <div key={vi} className="grid gap-2 sm:grid-cols-[1fr_1fr_7rem_auto]">
                    <input className="field" dir="rtl" placeholder={`${d.choice} · العربية`} value={v.name.ar} onChange={(e) => updateValue({ name: { ...v.name, ar: e.target.value } })} />
                    <input className="field" dir="ltr" placeholder={`${d.choice} · English`} value={v.name.en} onChange={(e) => updateValue({ name: { ...v.name, en: e.target.value } })} />
                    <input className="field" dir="ltr" type="number" min="0" step="0.25" placeholder={d.extraPrice} value={v.price} onChange={(e) => updateValue({ price: e.target.value })} />
                    <button type="button" onClick={() => update({ values: o.values.filter((_, i) => i !== vi) })} className="grid size-11 place-items-center rounded-full hover:bg-white" aria-label={dict.common.delete}><Icon name="close" className="size-4" /></button>
                  </div>
                );
              })}
              <button type="button" onClick={() => update({ values: [...o.values, { name: { ar: "", en: "" }, price: "0" }] })} className="text-sm font-semibold text-brand-700">+ {d.addValue}</button>
            </div>
          );
        })}
      </section>

      {dish && (
        <section>
          <h3 className="mb-3 font-sans font-bold">{d.photos}</h3>
          <div className="flex flex-wrap gap-3">
            {photos.map((p) => (
              <div key={p.id} className="group relative size-24 overflow-hidden rounded-2xl bg-sand">
                <Image src={p.url} alt="" fill sizes="96px" className="object-cover" />
                <button
                  type="button"
                  onClick={async () => {
                    await api(`kitchen/dishes/${dish.id}/photos/${p.id}`, { method: "DELETE" });
                    setPhotos((all) => all.filter((x) => x.id !== p.id));
                  }}
                  className="absolute top-1 end-1 grid size-7 place-items-center rounded-full bg-white/90 text-rose-600 opacity-0 transition group-hover:opacity-100"
                  aria-label={dict.common.delete}
                >
                  <Icon name="trash" className="size-4" />
                </button>
              </div>
            ))}
            <label className="grid size-24 cursor-pointer place-items-center rounded-2xl border-2 border-dashed border-line text-muted hover:border-brand-300 hover:text-brand-700">
              <span className="flex flex-col items-center gap-1 text-xs font-semibold"><Icon name="camera" />{d.uploadPhoto}</span>
              <input type="file" accept="image/*" className="hidden" onChange={(e) => e.target.files?.[0] && upload(e.target.files[0])} />
            </label>
          </div>
        </section>
      )}

      <Button className="w-full" size="lg" loading={busy} disabled={!form.name.ar.trim() || !form.price} onClick={save}>{dict.common.save}</Button>
    </div>
  );
}

export function Bilingual({
  label,
  value,
  onChange,
  area,
}: {
  label: string;
  value: { ar: string; en: string };
  onChange: (v: { ar: string; en: string }) => void;
  area?: boolean;
}) {
  return (
    <div className="grid gap-3 sm:grid-cols-2">
      {(["ar", "en"] as const).map((l) => {
        const props = {
          value: value[l],
          onChange: (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => onChange({ ...value, [l]: e.target.value }),
          className: "field",
          dir: l === "ar" ? "rtl" : "ltr",
          placeholder: `${label} · ${l === "ar" ? "العربية" : "English"}`,
          "aria-label": `${label} ${l}`,
        };
        return area ? <textarea key={l} rows={3} {...props} /> : <input key={l} {...props} />;
      })}
    </div>
  );
}

function Field({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div>
      <span className="mb-1.5 block text-sm font-semibold">{label}</span>
      {children}
    </div>
  );
}
