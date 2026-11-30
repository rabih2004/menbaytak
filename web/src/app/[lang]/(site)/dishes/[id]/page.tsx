import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { AddToCartForm } from "@/components/site/add-to-cart";
import { Icon } from "@/components/ui/icons";
import { Badge, FoodImage } from "@/components/ui/misc";
import { isLocale, type Locale } from "@/i18n/config";
import { getDictionary, t } from "@/i18n";
import { ApiError, publicApi } from "@/lib/api-server";
import { usd } from "@/lib/format";
import type { Dish } from "@/lib/types";

async function load(id: string, locale: Locale) {
  if (!/^\d+$/.test(id)) notFound();
  try {
    return (await publicApi<{ data: Dish }>(`/dishes/${id}`, { locale, revalidate: 60, tags: [`dish:${id}`] })).data;
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) notFound();
    throw e;
  }
}

export async function generateMetadata({ params }: PageProps<"/[lang]/dishes/[id]">): Promise<Metadata> {
  const { lang, id } = await params;
  const dish = await load(id, isLocale(lang) ? lang : "ar");

  return {
    title: `${dish.name} · ${dish.kitchen?.name ?? ""}`,
    description: dish.description?.slice(0, 160) ?? undefined,
    alternates: { canonical: `/${lang}/dishes/${id}`, languages: { ar: `/ar/dishes/${id}`, en: `/en/dishes/${id}` } },
    openGraph: { images: dish.photos[0]?.url ? [dish.photos[0].url] : undefined },
  };
}

export default async function DishPage({ params }: PageProps<"/[lang]/dishes/[id]">) {
  const { lang, id } = await params;
  const locale: Locale = isLocale(lang) ? lang : "ar";
  const dict = getDictionary(locale);
  const dish = await load(id, locale);
  const kitchen = dish.kitchen!;

  const jsonLd = {
    "@context": "https://schema.org",
    "@type": "MenuItem",
    name: dish.name,
    description: dish.description,
    image: dish.photos.map((p) => p.url),
    offers: { "@type": "Offer", price: dish.price.amount, priceCurrency: "USD", availability: dish.is_sold_out ? "https://schema.org/SoldOut" : "https://schema.org/InStock" },
  };

  return (
    <div className="mx-auto max-w-5xl px-4 py-6 sm:py-10">
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(jsonLd).replace(/</g, "\\u003c") }} />

      <Link href={`/${locale}/kitchens/${kitchen.slug}`} className="mb-5 inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline">
        <Icon name="back" className="size-4 rtl:rotate-180" />
        {kitchen.name}
      </Link>

      <div className="grid gap-8 md:grid-cols-2">
        <div className="space-y-3">
          <FoodImage src={dish.photos[0]?.url ?? dish.photo} alt={dish.name} seed={dish.id} className="aspect-square w-full rounded-[2rem]" priority sizes="(max-width: 768px) 100vw, 50vw" />
          {dish.photos.length > 1 && (
            <div className="grid grid-cols-4 gap-3">
              {dish.photos.slice(1, 5).map((p) => <FoodImage key={p.id} src={p.url} alt={dish.name} seed={p.id} className="aspect-square rounded-2xl" sizes="120px" />)}
            </div>
          )}
        </div>

        <div>
          {dish.category && <Badge tone="brand">{dish.category.name}</Badge>}
          <h1 className="mt-3 text-3xl font-bold sm:text-4xl">{dish.name}</h1>
          <div className="mt-3 flex items-baseline gap-3">
            <span className="text-2xl font-bold text-brand-700">{usd(dish.price.amount)}</span>
            {dish.compare_at_price && <span className="text-muted line-through">{usd(dish.compare_at_price.amount)}</span>}
            {dish.price.lbp && <span className="text-sm text-muted">≈ {dish.price.lbp.toLocaleString(locale === "ar" ? "ar-LB" : "en-US")} {dict.common.lbp}</span>}
          </div>

          {dish.description && <p className="mt-4 leading-relaxed text-muted">{dish.description}</p>}

          <dl className="mt-6 grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
            <div className="card p-3"><dt className="text-muted">{dict.dish.serves}</dt><dd className="font-bold">{dish.serves}</dd></div>
            {dish.portion_size && <div className="card p-3"><dt className="text-muted">{dict.dish.portion}</dt><dd className="font-bold">{dish.portion_size}</dd></div>}
            {dish.prep_minutes && <div className="card p-3"><dt className="text-muted"><Icon name="clock" className="inline size-4" /></dt><dd className="font-bold">{dish.prep_minutes} {dict.common.min}</dd></div>}
          </dl>

          <div className="mt-5">
            <h2 className="mb-2 text-sm font-bold">{dict.dish.allergens}</h2>
            <div className="flex flex-wrap gap-1.5">
              {dish.allergens?.length ? dish.allergens.map((a) => <Badge key={a.slug} tone="saffron" icon="alert">{a.name}</Badge>) : <Badge>{dict.dish.noAllergens}</Badge>}
              {dish.dietary_tags?.map((tag) => <Badge key={tag.slug} tone="olive">{tag.name}</Badge>)}
            </div>
          </div>

          {dish.min_notice_hours > 0 && (
            <p className="mt-4 rounded-2xl bg-sky-50 p-3 text-sm text-sky-800">{t(dict.dish.notice, { h: dish.min_notice_hours })}</p>
          )}

          <div className="card mt-6 p-5">
            <AddToCartForm dish={dish} kitchen={{ id: kitchen.id, slug: kitchen.slug, name: kitchen.name }} />
          </div>
        </div>
      </div>
    </div>
  );
}
