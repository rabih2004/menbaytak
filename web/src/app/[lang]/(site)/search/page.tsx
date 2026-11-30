"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { Suspense, useEffect, useState } from "react";
import { DishCard, KitchenCard } from "@/components/site/cards";
import { NeedSpot } from "@/components/site/need-spot";
import { useI18n, type Spot } from "@/components/providers";
import { Icon } from "@/components/ui/icons";
import { EmptyState, SectionTitle, Spinner } from "@/components/ui/misc";
import { api } from "@/lib/client";
import type { DishCard as Dish, KitchenCard as Kitchen } from "@/lib/types";

function Results({ spot }: { spot: Spot }) {
  const { locale, dict } = useI18n();
  const router = useRouter();
  const params = useSearchParams();
  const q = params.get("q") ?? "";
  const [input, setInput] = useState(q);
  const [data, setData] = useState<{ kitchens: Kitchen[]; dishes: Dish[] } | null>(null);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    if (q.length < 2) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setLoading(true);
    api<{ data: { kitchens: Kitchen[]; dishes: Dish[] } }>(`search?q=${encodeURIComponent(q)}&lat=${spot.lat}&lng=${spot.lng}`)
      .then((r) => setData(r.data))
      .finally(() => setLoading(false));
  }, [q, spot]);

  return (
    <>
      <form
        className="relative mb-8"
        onSubmit={(e) => {
          e.preventDefault();
          if (input.trim().length >= 2) router.replace(`?q=${encodeURIComponent(input.trim())}`);
        }}
      >
        <Icon name="search" className="pointer-events-none absolute start-4 top-1/2 size-5 -translate-y-1/2 text-muted" />
        <input autoFocus value={input} onChange={(e) => setInput(e.target.value)} placeholder={dict.common.search} className="field h-14 rounded-full ps-12 text-base" />
      </form>

      {loading && <div className="grid place-items-center py-16 text-brand-600"><Spinner className="size-8" /></div>}

      {!loading && data && data.kitchens.length + data.dishes.length === 0 && <EmptyState icon="search" title={dict.search.noResults} />}

      {!loading && data && (
        <div className="space-y-10">
          {data.dishes.length > 0 && (
            <section>
              <SectionTitle title={dict.search.dishes} />
              <div className="grid gap-4 md:grid-cols-2">
                {data.dishes.map((d) => <DishCard key={d.id} dish={d} locale={locale} dict={dict} showKitchen />)}
              </div>
            </section>
          )}
          {data.kitchens.length > 0 && (
            <section>
              <SectionTitle title={dict.search.kitchens} />
              <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                {data.kitchens.map((k) => <KitchenCard key={k.id} kitchen={k} locale={locale} dict={dict} />)}
              </div>
            </section>
          )}
        </div>
      )}
    </>
  );
}

export default function SearchPage() {
  const { dict } = useI18n();

  return (
    <div className="mx-auto max-w-5xl px-4 py-8">
      <h1 className="mb-6 text-3xl font-bold">{dict.search.title}</h1>
      <Suspense>
        <NeedSpot>{(spot) => <Results spot={spot} />}</NeedSpot>
      </Suspense>
    </div>
  );
}
