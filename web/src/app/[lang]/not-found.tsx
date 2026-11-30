"use client";

import { LinkButton } from "@/components/ui/button";
import { EmptyState } from "@/components/ui/misc";
import { useI18n } from "@/components/providers";

export default function NotFound() {
  const { locale, dict } = useI18n();

  return (
    <div className="mx-auto max-w-xl px-4 py-24">
      <EmptyState icon="search" title="404" text={dict.search.noResults} action={<LinkButton href={`/${locale}`}>{dict.nav.home}</LinkButton>} />
    </div>
  );
}
