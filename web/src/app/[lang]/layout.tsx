import type { Metadata, Viewport } from "next";
import { El_Messiri, IBM_Plex_Sans_Arabic } from "next/font/google";
import { notFound } from "next/navigation";
import { Providers } from "@/components/providers";
import { dir, isLocale, locales } from "@/i18n/config";
import { getDictionary } from "@/i18n";
import "../globals.css";

const body = IBM_Plex_Sans_Arabic({
  subsets: ["arabic", "latin"],
  weight: ["400", "500", "600", "700"],
  variable: "--font-body",
  display: "swap",
});

const display = El_Messiri({
  subsets: ["arabic", "latin"],
  weight: ["600", "700"],
  variable: "--font-display-face",
  display: "swap",
});

export function generateStaticParams() {
  return locales.map((lang) => ({ lang }));
}

export async function generateMetadata({ params }: LayoutProps<"/[lang]">): Promise<Metadata> {
  const { lang } = await params;
  const d = getDictionary(isLocale(lang) ? lang : "ar");
  const site = process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost:3000";

  return {
    metadataBase: new URL(site),
    title: { default: `${d.brand.name} · ${d.brand.tagline}`, template: `%s · ${d.brand.name}` },
    description: d.home.heroText,
    icons: { icon: "/favicon.svg" },
    alternates: { languages: { ar: "/ar", en: "/en" } },
    openGraph: { siteName: d.brand.name, locale: lang === "ar" ? "ar_LB" : "en_US", type: "website" },
  };
}

export const viewport: Viewport = {
  themeColor: "#c2410c",
  width: "device-width",
  initialScale: 1,
};

export default async function RootLayout({ children, params }: LayoutProps<"/[lang]">) {
  const { lang } = await params;

  if (!isLocale(lang)) notFound();

  return (
    <html lang={lang} dir={dir(lang)} className={`${body.variable} ${display.variable}`}>
      <body className="min-h-dvh antialiased">
        <Providers locale={lang} dict={getDictionary(lang)}>
          {children}
        </Providers>
      </body>
    </html>
  );
}
