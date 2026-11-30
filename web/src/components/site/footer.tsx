import Link from "next/link";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n";
import { publicApi } from "@/lib/api-server";
import type { Meta } from "@/lib/types";
import { Logo } from "./logo";

/** Published CMS pages; links to pages switched off in the admin are left out instead of 404ing. */
async function publishedPages(locale: Locale): Promise<Set<string>> {
  try {
    return new Set((await publicApi<{ data: Meta }>("/meta", { locale, revalidate: 300 })).data.pages ?? []);
  } catch {
    return new Set();
  }
}

export async function Footer({ locale, dict }: { locale: Locale; dict: Dictionary }) {
  const pages = await publishedPages(locale);
  const pageLink = (slug: string, label: string) =>
    pages.has(slug) && (
      <li key={slug}><Link href={`/${locale}/pages/${slug}`} className="hover:text-brand-700">{label}</Link></li>
    );

  return (
    <footer className="mt-20 border-t border-line bg-sand/60 pb-24 sm:pb-0">
      <div className="mx-auto grid max-w-6xl gap-10 px-4 py-12 sm:grid-cols-[2fr_1fr_1fr]">
        <div>
          <Logo />
          <p className="mt-4 max-w-sm text-sm leading-relaxed text-muted">{dict.footer.about}</p>
        </div>
        <div>
          <h3 className="mb-3 text-sm font-bold">{dict.footer.join}</h3>
          <ul className="space-y-2 text-sm text-muted">
            <li><Link href={`/${locale}/kitchen`} className="hover:text-brand-700">{dict.footer.cooks}</Link></li>
            <li><Link href={`/${locale}/business`} className="hover:text-brand-700">{dict.business.navLink}</Link></li>
            {pageLink("drive-with-us", dict.footer.drivers)}
          </ul>
        </div>
        {(pages.has("terms-customer") || pages.has("privacy")) && (
          <div>
            <h3 className="mb-3 text-sm font-bold">{dict.footer.legal}</h3>
            <ul className="space-y-2 text-sm text-muted">
              {pageLink("terms-customer", dict.footer.terms)}
              {pageLink("privacy", dict.footer.privacy)}
            </ul>
          </div>
        )}
      </div>
      <p className="border-t border-line py-5 text-center text-xs text-muted">
        © {new Date().getFullYear()} {dict.brand.name} · {dict.footer.rights}
      </p>
    </footer>
  );
}
