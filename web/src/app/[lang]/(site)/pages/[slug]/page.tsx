import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { isLocale, type Locale } from "@/i18n/config";
import { ApiError, publicApi } from "@/lib/api-server";

type Page = { slug: string; title: string; body: string };

async function load(slug: string, locale: Locale) {
  try {
    return (await publicApi<{ data: Page }>(`/pages/${encodeURIComponent(slug)}`, { locale, revalidate: 3600 })).data;
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) notFound();
    throw e;
  }
}

export async function generateMetadata({ params }: PageProps<"/[lang]/pages/[slug]">): Promise<Metadata> {
  const { lang, slug } = await params;
  return { title: (await load(slug, isLocale(lang) ? lang : "ar")).title };
}

/** Legal pages managed in the admin CMS (HTML from the rich editor, written by staff). */
export default async function LegalPage({ params }: PageProps<"/[lang]/pages/[slug]">) {
  const { lang, slug } = await params;
  const page = await load(slug, isLocale(lang) ? lang : "ar");

  return (
    <article className="mx-auto max-w-3xl px-4 py-12">
      <h1 className="mb-8 text-3xl font-bold sm:text-4xl">{page.title}</h1>
      <div className="space-y-4 leading-relaxed text-ink/90 [&_a]:text-brand-700 [&_h2]:mt-8 [&_h2]:text-xl [&_h2]:font-bold [&_li]:ms-5 [&_ul]:list-disc" dangerouslySetInnerHTML={{ __html: page.body }} />
    </article>
  );
}
