import { Footer } from "@/components/site/footer";
import { BottomNav, Header } from "@/components/site/header";
import { isLocale } from "@/i18n/config";
import { getDictionary } from "@/i18n";

export default async function SiteLayout({ children, params }: LayoutProps<"/[lang]">) {
  const { lang } = await params;
  const locale = isLocale(lang) ? lang : "ar";

  return (
    <>
      <Header />
      <main className="min-h-[70dvh]">{children}</main>
      <Footer locale={locale} dict={getDictionary(locale)} />
      <BottomNav />
    </>
  );
}
