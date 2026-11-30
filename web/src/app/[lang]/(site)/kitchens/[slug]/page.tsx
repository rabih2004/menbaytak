import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { KitchenMenu } from "@/components/site/kitchen-menu";
import { MapView } from "@/components/site/map";
import { Icon } from "@/components/ui/icons";
import { Badge, FoodImage, Stars } from "@/components/ui/misc";
import { isLocale, type Locale } from "@/i18n/config";
import { getDictionary } from "@/i18n";
import { ApiError, publicApi } from "@/lib/api-server";
import { usd } from "@/lib/format";
import type { Kitchen, Paginated } from "@/lib/types";

type Review = { id: number; rating: number; comment: string | null; tags: string[]; reviewer: string; reply: string | null; created_at: string };

async function load(slug: string, locale: Locale) {
  try {
    return (await publicApi<{ data: Kitchen }>(`/kitchens/${encodeURIComponent(slug)}`, { locale, revalidate: 60, tags: [`kitchen:${slug}`] })).data;
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) notFound();
    throw e;
  }
}

export async function generateMetadata({ params }: PageProps<"/[lang]/kitchens/[slug]">): Promise<Metadata> {
  const { lang, slug } = await params;
  const kitchen = await load(slug, isLocale(lang) ? lang : "ar");

  return {
    title: kitchen.name,
    description: kitchen.story?.slice(0, 160) ?? undefined,
    alternates: { canonical: `/${lang}/kitchens/${slug}`, languages: { ar: `/ar/kitchens/${slug}`, en: `/en/kitchens/${slug}` } },
    openGraph: { title: kitchen.name, description: kitchen.story ?? undefined, images: kitchen.cover ? [kitchen.cover] : undefined },
  };
}

export default async function KitchenPage({ params }: PageProps<"/[lang]/kitchens/[slug]">) {
  const { lang, slug } = await params;
  const locale: Locale = isLocale(lang) ? lang : "ar";
  const dict = getDictionary(locale);
  const kitchen = await load(slug, locale);
  const reviews = await publicApi<Paginated<Review>>(`/kitchens/${encodeURIComponent(slug)}/reviews`, { locale, revalidate: 300 }).catch(() => ({ data: [] as Review[] }));

  const today = new Date().getDay();
  const jsonLd = {
    "@context": "https://schema.org",
    "@type": "Restaurant",
    name: kitchen.name,
    description: kitchen.story,
    image: kitchen.cover ?? kitchen.logo ?? undefined,
    address: { "@type": "PostalAddress", addressLocality: kitchen.area, addressCountry: "LB" },
    geo: kitchen.lat ? { "@type": "GeoCoordinates", latitude: kitchen.lat, longitude: kitchen.lng } : undefined,
    servesCuisine: kitchen.cuisines,
    aggregateRating: kitchen.rating ? { "@type": "AggregateRating", ratingValue: kitchen.rating, reviewCount: kitchen.rating_count } : undefined,
    hasMenu: kitchen.menu?.map((s) => ({
      "@type": "MenuSection",
      name: s.name,
      hasMenuItem: s.dishes.map((d) => ({ "@type": "MenuItem", name: d.name, offers: { "@type": "Offer", price: d.price.amount, priceCurrency: "USD" } })),
    })),
  };

  return (
    <div className="mx-auto max-w-6xl px-4 pb-10">
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(jsonLd).replace(/</g, "\\u003c") }} />

      <div className="relative -mx-4 sm:mx-0 sm:mt-6">
        <FoodImage src={kitchen.cover} alt={kitchen.name} seed={kitchen.slug} className="h-52 w-full sm:h-72 sm:rounded-[2rem]" priority sizes="100vw" />
        <div className="absolute -bottom-10 start-6 size-24 overflow-hidden rounded-3xl border-4 border-cream shadow-lg">
          <FoodImage src={kitchen.logo} alt={kitchen.name} seed={`${kitchen.slug}-logo`} className="size-full" sizes="96px" />
        </div>
      </div>

      <div className="mt-14 grid gap-10 lg:grid-cols-[1fr_20rem]">
        <div className="min-w-0">
          <div className="flex flex-wrap items-center gap-3">
            <h1 className="text-3xl font-bold sm:text-4xl">{kitchen.name}</h1>
            {kitchen.badges?.map((b) => (
              <Badge key={b.slug} tone={b.slug === "verified" ? "olive" : "saffron"} icon="shield">{b.name}</Badge>
            ))}
          </div>

          <div className="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-muted">
            <Stars value={kitchen.rating} count={kitchen.rating_count} newLabel={dict.kitchen.new} />
            <span className="inline-flex items-center gap-1"><Icon name="clock" className="size-4" />{kitchen.prep_minutes} {dict.kitchen.prep}</span>
            {kitchen.area && <span className="inline-flex items-center gap-1"><Icon name="pin" className="size-4" />{kitchen.area}</span>}
            <span>{dict.kitchen.minOrder} {usd(kitchen.min_order.amount)}</span>
            {kitchen.is_paused ? <Badge tone="danger">{dict.kitchen.paused}</Badge> : <Badge tone={kitchen.is_open ? "olive" : "gray"}>{kitchen.is_open ? dict.kitchen.open : dict.kitchen.closed}</Badge>}
            {kitchen.offers_pickup && <Badge tone="info">{dict.kitchen.pickup}</Badge>}
          </div>

          <div className="mt-8">
            <KitchenMenu kitchen={kitchen} />
          </div>

          <section className="mt-14">
            <h2 className="mb-4 text-xl font-bold">{dict.kitchen.reviewsTitle}</h2>
            {reviews.data.length === 0 ? (
              <p className="text-muted">{dict.kitchen.noReviews}</p>
            ) : (
              <ul className="space-y-4">
                {reviews.data.map((r) => (
                  <li key={r.id} className="card p-5">
                    <div className="flex items-center justify-between">
                      <span className="font-semibold">{r.reviewer}</span>
                      <span className="text-saffron-400">{"★".repeat(r.rating)}<span className="text-line">{"★".repeat(5 - r.rating)}</span></span>
                    </div>
                    {r.comment && <p className="mt-2 text-sm leading-relaxed">{r.comment}</p>}
                    {r.tags.length > 0 && <div className="mt-2 flex flex-wrap gap-1.5">{r.tags.map((tg) => <Badge key={tg}>{tg}</Badge>)}</div>}
                    {r.reply && (
                      <div className="mt-3 rounded-2xl bg-sand p-3 text-sm">
                        <span className="font-semibold">{dict.kitchen.replyFromCook}: </span>{r.reply}
                      </div>
                    )}
                  </li>
                ))}
              </ul>
            )}
          </section>
        </div>

        <aside className="space-y-5 lg:sticky lg:top-24 lg:self-start">
          {kitchen.story && (
            <div className="card p-5">
              <h2 className="mb-2 text-lg font-bold">{dict.kitchen.story}</h2>
              <p className="text-sm leading-relaxed text-muted">{kitchen.story}</p>
            </div>
          )}

          {kitchen.hours && (
            <div className="card p-5">
              <h2 className="mb-3 text-lg font-bold">{dict.kitchen.hours}</h2>
              <ul className="space-y-1.5 text-sm">
                {kitchen.hours.map((h) => (
                  <li key={h.day} className={`flex justify-between ${h.day === today ? "font-bold text-brand-700" : ""}`}>
                    <span>{dict.common.days[h.day]}</span>
                    <span dir="ltr">{h.is_closed ? dict.kitchen.closedDay : `${h.opens_at} – ${h.closes_at}`}</span>
                  </li>
                ))}
              </ul>
            </div>
          )}

          {kitchen.lat && kitchen.lng && (
            <MapView markers={[{ id: "k", lat: kitchen.lat, lng: kitchen.lng, kind: "kitchen", label: kitchen.name }]} className="h-48" zoom={14} />
          )}

          <Link href={`/${locale}/kitchens`} className="flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline">
            <Icon name="back" className="size-4 rtl:rotate-180" />
            {dict.nav.kitchens}
          </Link>
        </aside>
      </div>
    </div>
  );
}
