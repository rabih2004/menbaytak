"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { api } from "@/lib/client";
import type { HomeFeed as Feed } from "@/lib/types";
import { spotLabel, useI18n, useSpot } from "../providers";
import { Button } from "../ui/button";
import { Icon } from "../ui/icons";
import { EmptyState, FoodImage, SectionTitle, Spinner } from "../ui/misc";
import { KitchenCard } from "./cards";
import { LocationPicker } from "./location-picker";

const categoryEmoji: Record<string, string> = {
  "main-dishes": "🍲", appetizers: "🥗", desserts: "🍮", pastries: "🥐", mouneh: "🫙", healthy: "🥬", kids: "🧒", ramadan: "🌙",
};

export function HomeFeed() {
  const { locale, dict } = useI18n();
  const { spot } = useSpot();
  const [feed, setFeed] = useState<Feed | null>(null);
  const [loading, setLoading] = useState(false);
  const [picking, setPicking] = useState(false);

  useEffect(() => {
    if (!spot) return;
    let live = true;
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setLoading(true);
    api<{ data: Feed }>(`home?lat=${spot.lat}&lng=${spot.lng}`)
      .then((r) => live && setFeed(r.data))
      .finally(() => live && setLoading(false));
    return () => {
      live = false;
    };
  }, [spot]);

  return (
    <div id="address" className="mx-auto max-w-6xl px-4">
      <div className="card relative z-10 -mt-10 flex flex-col items-start gap-4 p-5 sm:flex-row sm:items-center">
        <div className="grid size-12 shrink-0 place-items-center rounded-2xl bg-brand-50 text-brand-600"><Icon name="pin" className="size-6" /></div>
        <div className="min-w-0 flex-1">
          <p className="text-sm text-muted">{dict.home.setAddress}</p>
          <p className="truncate font-bold">{spot ? spotLabel(spot, dict) : "—"}</p>
        </div>
        <Button onClick={() => setPicking(true)} variant={spot ? "secondary" : "primary"}>
          <Icon name="locate" className="size-4.5" />
          {spot ? dict.common.edit : dict.home.pickOnMap}
        </Button>
      </div>

      <LocationPicker open={picking} onClose={() => setPicking(false)} />

      {loading && !feed && (
        <div className="grid place-items-center py-20 text-brand-600"><Spinner className="size-8" /></div>
      )}

      {feed && !feed.is_serviceable && (
        <EmptyState icon="globe" title={dict.home.notServiceable} />
      )}

      {feed && feed.is_serviceable && (
        <div className="mt-10 space-y-12">
          {feed.categories.length > 0 && (
            <section>
              <SectionTitle title={dict.home.categories} />
              <div className="scroll-row">
                {feed.categories.map((c) => (
                  <Link key={c.id} href={`/${locale}/kitchens?category=${c.slug}`} className="flex w-24 shrink-0 flex-col items-center gap-2 text-center">
                    <span className="grid size-18 place-items-center rounded-3xl bg-white text-3xl shadow-[var(--shadow-card)] transition hover:-translate-y-0.5">{categoryEmoji[c.slug] ?? "🍽️"}</span>
                    <span className="text-xs font-semibold">{c.name}</span>
                  </Link>
                ))}
              </div>
            </section>
          )}

          {feed.dish_of_the_day && (
            <section>
              <Link href={`/${locale}/dishes/${feed.dish_of_the_day.id}`} className="card group grid overflow-hidden sm:grid-cols-2">
                <FoodImage src={feed.dish_of_the_day.photo} alt={feed.dish_of_the_day.name} seed={feed.dish_of_the_day.id} className="aspect-[16/10] sm:aspect-auto sm:h-full" />
                <div className="flex flex-col justify-center gap-3 p-6 sm:p-10">
                  <span className="chip w-fit bg-saffron-100 text-saffron-500">☀️ {dict.home.dishOfDay}</span>
                  <h2 className="text-2xl font-bold group-hover:text-brand-700 sm:text-3xl">{feed.dish_of_the_day.name}</h2>
                  <p className="text-muted">{feed.dish_of_the_day.kitchen?.name}</p>
                  <p className="text-xl font-bold text-brand-700">${feed.dish_of_the_day.price.amount.toFixed(2)}</p>
                </div>
              </Link>
            </section>
          )}

          {feed.featured.length > 0 && (
            <section>
              <SectionTitle title={dict.home.featured} />
              <div className="scroll-row">
                {feed.featured.map((k) => (
                  <div key={k.id} className="w-72 shrink-0"><KitchenCard kitchen={k} locale={locale} dict={dict} /></div>
                ))}
              </div>
            </section>
          )}

          {feed.top_rated.length > 0 && (
            <section>
              <SectionTitle title={dict.home.topRated} />
              <div className="scroll-row">
                {feed.top_rated.map((k) => (
                  <div key={k.id} className="w-72 shrink-0"><KitchenCard kitchen={k} locale={locale} dict={dict} /></div>
                ))}
              </div>
            </section>
          )}

          <section>
            <SectionTitle
              title={dict.home.nearby}
              action={<Link href={`/${locale}/kitchens`} className="text-sm font-semibold text-brand-700 hover:underline">{dict.common.seeAll}</Link>}
            />
            {feed.nearby.length ? (
              <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                {feed.nearby.map((k) => <KitchenCard key={k.id} kitchen={k} locale={locale} dict={dict} />)}
              </div>
            ) : (
              <EmptyState icon="store" title={dict.home.noKitchens} />
            )}
          </section>
        </div>
      )}

      {!spot && (
        <div className="mt-10 grid gap-4 sm:grid-cols-3">
          {[dict.home.trust1, dict.home.trust2, dict.home.trust3].map((text, i) => (
            <div key={i} className="card flex items-center gap-3 p-4">
              <span className="grid size-10 place-items-center rounded-full bg-olive-50 text-olive-700"><Icon name={(["shield", "leaf", "check"] as const)[i]} /></span>
              <span className="text-sm font-semibold">{text}</span>
            </div>
          ))}
        </div>
      )}
    </div>
  );
}
