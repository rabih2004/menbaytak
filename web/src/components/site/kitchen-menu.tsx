"use client";

import clsx from "clsx";
import { useEffect, useMemo, useState } from "react";
import { api } from "@/lib/client";
import { t } from "@/i18n";
import { usd } from "@/lib/format";
import type { Dish, Kitchen } from "@/lib/types";
import { useI18n } from "../providers";
import { Icon } from "../ui/icons";
import { Badge, FoodImage, Spinner } from "../ui/misc";
import { Modal } from "../ui/overlay";
import { AddToCartForm } from "./add-to-cart";

/** Menu with sticky section tabs; tapping a dish opens its options sheet. */
export function KitchenMenu({ kitchen }: { kitchen: Kitchen }) {
  const { dict } = useI18n();
  const sections = useMemo(() => kitchen.menu ?? [], [kitchen.menu]);
  const [active, setActive] = useState(sections[0]?.id);
  const [openId, setOpenId] = useState<number | null>(null);
  const [dish, setDish] = useState<Dish | null>(null);

  useEffect(() => {
    if (!openId) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setDish(null);
    api<{ data: Dish }>(`dishes/${openId}`).then((r) => setDish(r.data)).catch(() => setOpenId(null));
  }, [openId]);

  useEffect(() => {
    const observer = new IntersectionObserver(
      (entries) => entries.forEach((e) => e.isIntersecting && setActive(Number(e.target.id.replace("sec-", "")))),
      { rootMargin: "-40% 0px -55% 0px" },
    );
    sections.forEach((s) => {
      const el = document.getElementById(`sec-${s.id}`);
      if (el) observer.observe(el);
    });
    return () => observer.disconnect();
  }, [sections]);

  const ref = { id: kitchen.id, slug: kitchen.slug, name: kitchen.name };

  return (
    <div>
      <nav className="sticky top-16 z-20 -mx-4 mb-6 border-b border-line bg-cream/90 px-4 backdrop-blur">
        <div className="scroll-row gap-1 py-2">
          {sections.map((s) => (
            <a
              key={s.id}
              href={`#sec-${s.id}`}
              className={clsx("shrink-0 rounded-full px-4 py-2 text-sm font-semibold transition", active === s.id ? "bg-ink text-white" : "hover:bg-sand")}
            >
              {s.name}
            </a>
          ))}
        </div>
      </nav>

      <div className="space-y-10">
        {sections.map((s) => (
          <section key={s.id} id={`sec-${s.id}`} className="scroll-mt-32">
            <h2 className="mb-4 text-xl font-bold">{s.name}</h2>
            <div className="grid gap-4 md:grid-cols-2">
              {s.dishes.map((d) => (
                <button
                  key={d.id}
                  onClick={() => setOpenId(d.id)}
                  disabled={d.is_sold_out}
                  className="group card flex gap-4 p-3 text-start transition hover:shadow-[var(--shadow-float)] disabled:opacity-60"
                >
                  <div className="min-w-0 flex-1 py-1">
                    <div className="flex items-center gap-2">
                      <h3 className="line-clamp-2 font-sans font-bold group-hover:text-brand-700">{d.name}</h3>
                      {d.is_main && <span className="text-xs">⭐</span>}
                    </div>
                    <p className="mt-1 text-xs text-muted">{dict.dish.serves} {d.serves}{d.portion_size ? ` · ${d.portion_size}` : ""}</p>
                    <div className="mt-2 flex flex-wrap gap-1.5">
                      {d.dietary_tags?.map((tag) => <Badge key={tag.slug} tone="olive">{tag.name}</Badge>)}
                      {d.min_notice_hours > 0 && <Badge tone="info">{t(dict.dish.notice, { h: d.min_notice_hours })}</Badge>}
                    </div>
                    <div className="mt-3 flex items-center gap-2">
                      <span className="font-bold text-brand-700">{usd(d.price.amount)}</span>
                      {d.compare_at_price && <span className="text-xs text-muted line-through">{usd(d.compare_at_price.amount)}</span>}
                      {d.is_sold_out ? <Badge tone="danger">{dict.dish.soldOut}</Badge> : d.portions_left != null && d.portions_left <= 5 && <Badge tone="saffron">{d.portions_left} {dict.dish.left}</Badge>}
                    </div>
                  </div>
                  <div className="relative shrink-0">
                    <FoodImage src={d.photo} alt={d.name} seed={d.id} className="size-28 rounded-2xl" sizes="112px" />
                    {!d.is_sold_out && (
                      <span className="absolute -bottom-1 end-2 grid size-9 place-items-center rounded-full bg-white text-brand-700 shadow-md ring-1 ring-line">
                        <Icon name="plus" className="size-5" />
                      </span>
                    )}
                  </div>
                </button>
              ))}
            </div>
          </section>
        ))}
      </div>

      <Modal open={openId !== null} onClose={() => setOpenId(null)} title={dish?.name ?? ""}>
        {!dish ? (
          <div className="grid place-items-center py-16 text-brand-600"><Spinner className="size-7" /></div>
        ) : (
          <div className="space-y-5">
            <FoodImage src={dish.photos[0]?.url ?? dish.photo} alt={dish.name} seed={dish.id} className="aspect-[16/9] w-full rounded-2xl" />
            {dish.description && <p className="text-muted">{dish.description}</p>}
            <div className="flex flex-wrap gap-1.5">
              {dish.allergens?.length ? dish.allergens.map((a) => <Badge key={a.slug} tone="saffron" icon="alert">{a.name}</Badge>) : <Badge>{dict.dish.noAllergens}</Badge>}
            </div>
            <AddToCartForm dish={dish} kitchen={ref} onDone={() => setOpenId(null)} />
          </div>
        )}
      </Modal>
    </div>
  );
}
