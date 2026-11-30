/** House-with-a-steaming-bowl mark + bilingual wordmark (same mark as the admin and favicon). */
export function Logo({ compact = false }: { compact?: boolean }) {
  return (
    <span className="flex items-center gap-2">
      <svg width="34" height="34" viewBox="0 0 64 64" aria-hidden="true">
        <path d="M32 6 6 27v29a4 4 0 0 0 4 4h44a4 4 0 0 0 4-4V27L32 6Z" fill="#C2410C" />
        <path d="M17 38h30a15 15 0 0 1-30 0Z" fill="#FFF8F1" />
        <path d="M14 38h36" stroke="#FFF8F1" strokeWidth="3" strokeLinecap="round" />
        <path d="M27 22c-2 3 2 4 0 7M33 20c-2 3 2 4 0 7M39 22c-2 3 2 4 0 7" stroke="#FCD9BD" strokeWidth="2.4" fill="none" strokeLinecap="round" />
      </svg>
      {!compact && (
        <span className="flex flex-col leading-none">
          <span className="font-display text-lg font-bold text-brand-700">من بيتك</span>
          <span className="text-[0.62rem] font-semibold tracking-[0.14em] text-muted uppercase">Men Baytak</span>
        </span>
      )}
    </span>
  );
}
