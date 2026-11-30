"use client";

import clsx from "clsx";
import { useCallback, useEffect, useState } from "react";
import { DishEditor, type EditableDish } from "@/components/kitchen-dashboard/dish-editor";
import { PageHeader } from "@/components/kitchen-dashboard/shell";
import { useI18n } from "@/components/providers";
import { Button } from "@/components/ui/button";
import { Icon } from "@/components/ui/icons";
import { EmptyState, FoodImage, Spinner } from "@/components/ui/misc";
import { Modal, useToast } from "@/components/ui/overlay";
import { api, ClientApiError } from "@/lib/client";
import { usd } from "@/lib/format";
import type { Meta } from "@/lib/types";

type Section = { id: number; name: Record<string, string>; sort: number; is_active: boolean; dishes_count: number };

export default function MenuPage() {
  const { locale, dict } = useI18n();
  const toast = useToast();
  const d = dict.dashboard;
  const [sections, setSections] = useState<Section[] | null>(null);
  const [dishes, setDishes] = useState<EditableDish[]>([]);
  const [meta, setMeta] = useState<Meta | null>(null);
  const [editing, setEditing] = useState<EditableDish | "new" | null>(null);
  const [sectionModal, setSectionModal] = useState<Section | "new" | null>(null);

  const load = useCallback(async () => {
    const [s, dsh] = await Promise.all([
      api<{ data: Section[] }>("kitchen/sections"),
      api<{ data: EditableDish[] }>("kitchen/dishes"),
    ]);
    setSections(s.data);
    setDishes(dsh.data);
  }, []);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- async fetch, state is set after the response
    load();
    api<{ data: Meta }>("meta").then((r) => setMeta(r.data));
  }, [load]);

  const quick = async (dish: EditableDish, body: Record<string, unknown>) => {
    try {
      await api(`kitchen/dishes/${dish.id}`, { method: "PATCH", body });
      await load();
    } catch (e) {
      toast(e instanceof ClientApiError ? e.first : dict.common.error, "error");
    }
  };

  if (!sections || !meta) return <div className="grid place-items-center py-24 text-brand-600"><Spinner className="size-8" /></div>;

  const grouped = [
    ...sections.map((s) => ({ section: s, items: dishes.filter((x) => x.edit?.menu_section_id === s.id) })),
    { section: null, items: dishes.filter((x) => !sections.some((s) => s.id === x.edit?.menu_section_id)) },
  ].filter((g) => g.section || g.items.length);

  return (
    <>
      <PageHeader title={d.menu}>
        <Button size="sm" variant="secondary" onClick={() => setSectionModal("new")}><Icon name="plus" className="size-4" />{d.addSection}</Button>
        <Button size="sm" onClick={() => setEditing("new")} disabled={!sections.length}><Icon name="plus" className="size-4" />{d.addDish}</Button>
      </PageHeader>

      <div className="space-y-8 p-4 sm:p-8">
        {sections.length === 0 && (
          <EmptyState icon="menu" title={d.sections} action={<Button onClick={() => setSectionModal("new")}>{d.addSection}</Button>} />
        )}

        {grouped.map(({ section, items }) => (
          <section key={section?.id ?? "none"}>
            <div className="mb-3 flex items-center gap-2">
              <h2 className="font-sans text-lg font-bold">{section ? section.name[locale] || section.name.ar : "—"}</h2>
              {section && (
                <>
                  <button onClick={() => setSectionModal(section)} className="grid size-8 place-items-center rounded-full hover:bg-sand" aria-label={dict.common.edit}><Icon name="edit" className="size-4" /></button>
                  <button
                    onClick={async () => {
                      if (!confirm(dict.common.delete + "?")) return;
                      await api(`kitchen/sections/${section.id}`, { method: "DELETE" });
                      load();
                    }}
                    className="grid size-8 place-items-center rounded-full text-rose-600 hover:bg-rose-50"
                    aria-label={dict.common.delete}
                  >
                    <Icon name="trash" className="size-4" />
                  </button>
                </>
              )}
            </div>

            <div className="grid gap-3 lg:grid-cols-2">
              {items.map((dish) => (
                <article key={dish.id} className={clsx("card flex items-center gap-4 p-3", (!dish.edit?.is_available || dish.edit?.status !== "active") && "opacity-60")}>
                  <FoodImage src={dish.photo} alt={dish.name} seed={dish.id} className="size-20 shrink-0 rounded-2xl" sizes="80px" />
                  <div className="min-w-0 flex-1">
                    <p className="truncate font-bold">{dish.name}</p>
                    <p className="text-sm font-semibold text-brand-700">{usd(dish.price.amount)}</p>
                    <div className="mt-2 flex flex-wrap items-center gap-2 text-xs">
                      <label className="flex items-center gap-1.5 font-semibold">
                        <input type="checkbox" checked={dish.edit?.is_available ?? true} onChange={(e) => quick(dish, { is_available: e.target.checked })} className="accent-olive-600" />
                        {d.available}
                      </label>
                      <label className="flex items-center gap-1.5 font-semibold text-rose-700">
                        <input type="checkbox" checked={dish.edit?.is_sold_out ?? false} onChange={(e) => quick(dish, { is_sold_out: e.target.checked })} className="accent-rose-600" />
                        {d.soldOut}
                      </label>
                      <label className="flex items-center gap-1.5">
                        {d.portionsToday}
                        <input
                          type="number"
                          min={0}
                          defaultValue={dish.portions_left ?? ""}
                          placeholder="∞"
                          onBlur={(e) => quick(dish, { portions_today: e.target.value === "" ? null : Number(e.target.value) })}
                          className="w-16 rounded-lg border border-line px-2 py-1"
                        />
                      </label>
                    </div>
                  </div>
                  <div className="flex flex-col gap-1">
                    <button onClick={() => setEditing(dish)} className="grid size-9 place-items-center rounded-full hover:bg-sand" aria-label={dict.common.edit}><Icon name="edit" className="size-4" /></button>
                    <button
                      onClick={async () => {
                        if (!confirm(`${dict.common.delete} ${dish.name}?`)) return;
                        await api(`kitchen/dishes/${dish.id}`, { method: "DELETE" });
                        load();
                      }}
                      className="grid size-9 place-items-center rounded-full text-rose-600 hover:bg-rose-50"
                      aria-label={dict.common.delete}
                    >
                      <Icon name="trash" className="size-4" />
                    </button>
                  </div>
                </article>
              ))}
            </div>
          </section>
        ))}
      </div>

      <Modal open={editing !== null} onClose={() => setEditing(null)} title={editing === "new" ? d.addDish : d.editDish} wide>
        {editing !== null && (
          <DishEditor
            key={editing === "new" ? "new" : editing.id}
            dish={editing === "new" ? undefined : editing}
            sections={sections}
            meta={meta}
            onSaved={() => {
              setEditing(null);
              load();
            }}
          />
        )}
      </Modal>

      <SectionModal
        section={sectionModal}
        onClose={() => setSectionModal(null)}
        onSaved={() => {
          setSectionModal(null);
          load();
        }}
      />
    </>
  );
}

function SectionModal({ section, onClose, onSaved }: { section: Section | "new" | null; onClose: () => void; onSaved: () => void }) {
  const { dict } = useI18n();
  const toast = useToast();
  const existing = section && section !== "new" ? section : null;
  const [name, setName] = useState({ ar: "", en: "" });

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setName({ ar: existing?.name.ar ?? "", en: existing?.name.en ?? "" });
  }, [existing]);

  return (
    <Modal open={section !== null} onClose={onClose} title={dict.dashboard.sections}>
      <div className="space-y-3">
        <input className="field" dir="rtl" placeholder="العربية" value={name.ar} onChange={(e) => setName({ ...name, ar: e.target.value })} />
        <input className="field" dir="ltr" placeholder="English" value={name.en} onChange={(e) => setName({ ...name, en: e.target.value })} />
        <Button
          className="w-full"
          disabled={!name.ar.trim()}
          onClick={async () => {
            try {
              const body = { name: { ar: name.ar, en: name.en || null } };
              if (existing) await api(`kitchen/sections/${existing.id}`, { method: "PUT", body });
              else await api("kitchen/sections", { body });
              onSaved();
            } catch (e) {
              toast(e instanceof ClientApiError ? e.first : dict.common.error, "error");
            }
          }}
        >
          {dict.common.save}
        </Button>
      </div>
    </Modal>
  );
}
