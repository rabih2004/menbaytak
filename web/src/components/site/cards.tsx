import Link from "next/link";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n";
import { t } from "@/i18n";
import type { DishCard as Dish, KitchenCard as Kitchen } from "@/lib/types";
import { usd } from "@/lib/format";
import { Icon } from "../ui/icons";
import { Badge, FoodImage, Stars } from "../ui/misc";

export function KitchenCard({ kitchen, locale, dict }: { kitchen: Kitchen; locale: Locale; dict: Dictionary }) {
  const verified = kitchen.badges?.some((b) => b.slug === "verified");

  return (
    <Link href={`/${locale}/kitchens/${kitchen.slug}`} className="group card block overflow-hidden transition hover:-translate-y-0.5 hover:shadow-[var(--shadow-float)]">
      <div className="relative">
        <FoodImage src={kitchen.cover ?? kitchen.logo} alt={kitchen.name} seed={kitchen.slug} className="aspect-[16/10] w-full" />
        {!kitchen.is_open && (
          <span className="absolute inset-0 grid place-items-center bg-ink/45 text-sm font-bold text-white">{dict.kitchen.closed}</span>
        )}
        {kitchen.is_featured && (
          <Badge tone="saffron" icon="star" className="absolute top-3 start-3 bg-white/95 shadow">{dict.home.featured}</Badge>
        )}
      </div>
      <div className="p-4">
        <div className="flex items-start justify-between gap-2">
          <h3 className="line-clamp-1 font-sans text-base font-bold group-hover:text-brand-700">{kitchen.name}</h3>
          <Stars value={kitchen.rating} count={kitchen.rating_count || undefined} newLabel={dict.kitchen.new} />
        </div>
        <p className="mt-1 line-clamp-1 text-sm text-muted">{[kitchen.cuisines?.join(" · "), kitchen.area].filter(Boolean).join(" — ")}</p>
        <div className="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs font-medium text-muted">
          <span className="inline-flex items-center gap-1"><Icon name="clock" className="size-3.5" />{kitchen.prep_minutes} {dict.common.min}</span>
          {kitchen.distance_km != null && <span className="inline-flex items-center gap-1"><Icon name="pin" className="size-3.5" />{kitchen.distance_km} {dict.kitchen.km}</span>}
          {verified && <span className="inline-flex items-center gap-1 text-olive-700"><Icon name="shield" className="size-3.5" />{dict.order.verified}</span>}
        </div>
      </div>
    </Link>
  );
}

export function DishCard({ dish, locale, dict, showKitchen = false }: { dish: Dish; locale: Locale; dict: Dictionary; showKitchen?: boolean }) {
  return (
    <Link href={`/${locale}/dishes/${dish.id}`} className="group card flex gap-4 overflow-hidden p-3 transition hover:shadow-[var(--shadow-float)]">
      <div className="min-w-0 flex-1 py-1">
        <h3 className="line-clamp-2 font-sans font-bold group-hover:text-brand-700">{dish.name}</h3>
        {showKitchen && dish.kitchen && <p className="mt-0.5 text-xs text-muted">{dish.kitchen.name}</p>}
        <div className="mt-1.5 flex flex-wrap items-center gap-1.5 text-xs text-muted">
          <span>{dict.dish.serves} {dish.serves}</span>
          {dish.dietary_tags?.slice(0, 2).map((tag) => <Badge key={tag.slug} tone="olive">{tag.name}</Badge>)}
          {dish.min_notice_hours > 0 && <Badge tone="info">{t(dict.dish.notice, { h: dish.min_notice_hours })}</Badge>}
        </div>
        <div className="mt-3 flex items-center gap-2">
          <span className="font-bold text-brand-700">{usd(dish.price.amount)}</span>
          {dish.compare_at_price && <span className="text-xs text-muted line-through">{usd(dish.compare_at_price.amount)}</span>}
          {dish.is_sold_out ? (
            <Badge tone="danger">{dict.dish.soldOut}</Badge>
          ) : (
            dish.portions_left != null && dish.portions_left <= 5 && <Badge tone="saffron">{dish.portions_left} {dict.dish.left}</Badge>
          )}
        </div>
      </div>
      <div className="relative shrink-0">
        <FoodImage src={dish.photo} alt={dish.name} seed={dish.id} className="size-28 rounded-2xl" sizes="112px" />
        {!dish.is_sold_out && (
          <span className="absolute -bottom-1 end-2 grid size-9 place-items-center rounded-full bg-white text-brand-700 shadow-md ring-1 ring-line">
            <Icon name="plus" className="size-5" />
          </span>
        )}
      </div>
    </Link>
  );
}
