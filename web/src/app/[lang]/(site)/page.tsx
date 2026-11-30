import { HomeFeed } from "@/components/site/home-feed";
import { isLocale } from "@/i18n/config";
import { getDictionary } from "@/i18n";

export default async function HomePage({ params }: PageProps<"/[lang]">) {
  const { lang } = await params;
  const dict = getDictionary(isLocale(lang) ? lang : "ar");

  return (
    <>
      <section className="relative overflow-hidden bg-gradient-to-b from-brand-50 via-cream to-cream">
        <div aria-hidden className="pointer-events-none absolute -top-24 end-[-10%] size-[28rem] rounded-full bg-brand-200/40 blur-3xl" />
        <div aria-hidden className="pointer-events-none absolute top-40 start-[-8%] size-72 rounded-full bg-saffron-100/70 blur-3xl" />

        <div className="relative mx-auto grid max-w-6xl items-center gap-10 px-4 pt-12 pb-20 sm:pt-20 lg:grid-cols-[1.15fr_1fr]">
          <div>
            <span className="chip bg-white text-brand-700 shadow-sm">🏠 {dict.brand.tagline}</span>
            <h1 className="mt-5 text-4xl leading-[1.15] font-bold sm:text-5xl lg:text-6xl">{dict.home.heroTitle}</h1>
            <p className="mt-5 max-w-xl text-lg leading-relaxed text-muted">{dict.home.heroText}</p>

            <ol className="mt-8 grid max-w-xl gap-3 sm:grid-cols-3">
              {[dict.home.how1, dict.home.how2, dict.home.how3].map((step, i) => (
                <li key={i} className="flex items-start gap-2 text-sm font-medium">
                  <span className="grid size-7 shrink-0 place-items-center rounded-full bg-brand-600 text-xs font-bold text-white">{i + 1}</span>
                  {step}
                </li>
              ))}
            </ol>
          </div>

          <div className="relative hidden lg:block" aria-hidden>
            <div className="card relative mx-auto aspect-square max-w-md overflow-hidden rounded-[2.5rem] bg-[radial-gradient(120%_90%_at_20%_15%,#fde4d1_0%,#f59f6b_55%,#c2410c_100%)]">
              <svg viewBox="0 0 400 400" className="absolute inset-0 size-full">
                <ellipse cx="200" cy="250" rx="150" ry="40" fill="#7c2d12" opacity=".25" />
                <path d="M60 210h280a140 140 0 0 1-280 0Z" fill="#fff8f1" />
                <path d="M48 210h304" stroke="#fff8f1" strokeWidth="14" strokeLinecap="round" />
                <path d="M150 150c-12 18 12 24 0 42M200 135c-12 18 12 24 0 42M250 150c-12 18 12 24 0 42" stroke="#fff" strokeWidth="9" fill="none" strokeLinecap="round" opacity=".9" />
                <circle cx="150" cy="240" r="16" fill="#65a30d" />
                <circle cx="200" cy="252" r="18" fill="#d97706" />
                <circle cx="248" cy="238" r="14" fill="#dd5d1f" />
              </svg>
            </div>
            <div className="card absolute -bottom-4 start-0 flex items-center gap-3 p-4">
              <span className="grid size-10 place-items-center rounded-full bg-olive-50 text-xl">🛡️</span>
              <span className="text-sm font-bold">{dict.home.trustTitle}</span>
            </div>
          </div>
        </div>
      </section>

      <HomeFeed />
    </>
  );
}
