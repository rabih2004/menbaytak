"use client";

import clsx from "clsx";
import { useRouter, useSearchParams } from "next/navigation";
import { Suspense, useEffect, useState } from "react";
import { KitchenCard } from "@/components/site/cards";
import { NeedSpot } from "@/components/site/need-spot";
import { useI18n, type Spot } from "@/components/providers";
import { EmptyState, Spinner } from "@/components/ui/misc";
import { api } from "@/lib/client";
import type { KitchenCard as Kitchen, Meta, Paginated } from "@/lib/types";

function Results({ spot }: { spot: Spot }) {
  const { locale, dict } = useI18n();
  const router = useRouter();
  const params = useSearchParams();
  const category = params.get("category") ?? "";
  const sort = params.get("sort") ?? "distance";
  const openNow = params.get("open_now") === "1";
  const [meta, setMeta] = useState<Meta | null>(null);
  const [kitchens, setKitchens] = useState<Kitchen[] | null>(null);

  useEffect(() => {
    api<{ data: Meta }>("meta").then((r) => setMeta(r.data));
  }, []);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setKitchens(null);
    const q = new URLSearchParams({ lat: String(spot.lat), lng: String(spot.lng), sort });
    if (category) q.set("category", category);
    if (openNow) q.set("open_now", "1");
    api<Paginated<Kitchen>>(`kitchens?${q}`).then((r) => setKitchens(r.data)).catch(() => setKitchens([]));
  }, [spot, category, sort, openNow]);

  const set = (key: string, value: string | null) => {
    const next = new URLSearchParams(params);
    if (value) next.set(key, value); else next.delete(key);
    router.replace(`?${next}`, { scroll: false });
  };

  const sorts = [
    ["distance", dict.home.nearby],
    ["rating", dict.home.topRated],
    ["prep_time", dict.kitchen.prep],
  ] as const;

  return (
    <>
      <div className="scroll-row mb-3">
        <button onClick={() => set("category", null)} className={clsx("chip shrink-0 px-4 py-2 text-sm", !category ? "bg-ink text-white" : "bg-white ring-1 ring-line")}>
          {dict.nav.kitchens}
        </button>
        {meta?.categories.map((c) => (
          <button key={c.id} onClick={() => set("category", c.slug)} className={clsx("chip shrink-0 px-4 py-2 text-sm", category === c.slug ? "bg-ink text-white" : "bg-white ring-1 ring-line")}>
            {c.name}
          </button>
        ))}
      </div>

      <div className="mb-6 flex flex-wrap items-center gap-2">
        {sorts.map(([value, label]) => (
          <button key={value} onClick={() => set("sort", value)} className={clsx("chip px-3 py-1.5", sort === value ? "bg-brand-600 text-white" : "bg-sand text-muted")}>
            {label}
          </button>
        ))}
        <label className="ms-auto inline-flex items-center gap-2 text-sm font-semibold">
          <input type="checkbox" checked={openNow} onChange={(e) => set("open_now", e.target.checked ? "1" : null)} className="size-4 accent-brand-600" />
          {dict.kitchen.open}
        </label>
      </div>

      {kitchens === null ? (
        <div className="grid place-items-center py-20 text-brand-600"><Spinner className="size-8" /></div>
      ) : kitchens.length === 0 ? (
        <EmptyState icon="store" title={dict.home.noKitchens} />
      ) : (
        <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
          {kitchens.map((k) => <KitchenCard key={k.id} kitchen={k} locale={locale} dict={dict} />)}
        </div>
      )}
    </>
  );
}

export default function KitchensPage() {
  const { dict } = useI18n();

  return (
    <div className="mx-auto max-w-6xl px-4 py-8">
      <h1 className="mb-6 text-3xl font-bold">{dict.nav.kitchens}</h1>
      <Suspense>
        <NeedSpot>{(spot) => <Results spot={spot} />}</NeedSpot>
      </Suspense>
    </div>
  );
}
