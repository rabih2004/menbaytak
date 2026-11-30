import type { MetadataRoute } from "next";
import { locales } from "@/i18n/config";
import { backendUrl } from "@/lib/session";

type Entry = { slug: string; updated_at: string | null; dishes: { id: number; updated_at: string | null }[] };

/** Every kitchen and dish page in both languages, so cooks' shared links rank on Google. */
export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const site = process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost:3000";
  const entries: MetadataRoute.Sitemap = locales.map((l) => ({ url: `${site}/${l}`, changeFrequency: "daily", priority: 1 }));

  try {
    const res = await fetch(`${backendUrl()}/api/v1/sitemap`, { headers: { Accept: "application/json" }, next: { revalidate: 3600 } });
    const { data }: { data: Entry[] } = await res.json();

    for (const k of data) {
      for (const l of locales) {
        entries.push({ url: `${site}/${l}/kitchens/${k.slug}`, lastModified: k.updated_at ?? undefined, changeFrequency: "daily", priority: 0.8 });
        k.dishes.forEach((d) => entries.push({ url: `${site}/${l}/dishes/${d.id}`, lastModified: d.updated_at ?? undefined, changeFrequency: "weekly", priority: 0.6 }));
      }
    }
  } catch {
    // API unreachable at build time: ship the base sitemap
  }

  return entries;
}
