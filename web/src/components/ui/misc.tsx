import clsx from "clsx";
import Image from "next/image";
import type { ReactNode } from "react";
import { placeholderHue } from "@/lib/format";
import { Icon, type IconName } from "./icons";

export function Spinner({ className = "size-5" }: { className?: string }) {
  return (
    <svg className={clsx("animate-spin", className)} viewBox="0 0 24 24" fill="none" aria-hidden="true">
      <circle cx="12" cy="12" r="9" stroke="currentColor" strokeOpacity=".2" strokeWidth="3" />
      <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" strokeWidth="3" strokeLinecap="round" />
    </svg>
  );
}

const tones = {
  brand: "bg-brand-50 text-brand-700",
  olive: "bg-olive-50 text-olive-700",
  saffron: "bg-saffron-100 text-saffron-500",
  gray: "bg-sand text-muted",
  danger: "bg-rose-50 text-rose-700",
  info: "bg-sky-50 text-sky-700",
} as const;

export type Tone = keyof typeof tones;

export function Badge({ tone = "gray", icon, children, className }: { tone?: Tone; icon?: IconName; children: ReactNode; className?: string }) {
  return (
    <span className={clsx("chip", tones[tone], className)}>
      {icon && <Icon name={icon} className="size-3.5" />}
      {children}
    </span>
  );
}

export function Stars({ value, count, newLabel }: { value: number | null; count?: number; newLabel?: string }) {
  if (value === null) {
    return newLabel ? <Badge tone="saffron">{newLabel}</Badge> : null;
  }

  return (
    <span className="inline-flex items-center gap-1 text-sm font-semibold">
      <Icon name="star" className="size-4 fill-saffron-400 text-saffron-400" />
      {value.toFixed(1)}
      {count !== undefined && <span className="font-normal text-muted">({count})</span>}
    </span>
  );
}

/**
 * Photo with a warm generated placeholder for kitchens and dishes that have no photo yet,
 * so a new cook's store never looks broken.
 */
export function FoodImage({
  src,
  alt,
  seed,
  className,
  sizes = "(max-width: 768px) 100vw, 33vw",
  priority,
}: {
  src: string | null;
  alt: string;
  seed: string | number;
  className?: string;
  sizes?: string;
  priority?: boolean;
}) {
  if (src) {
    return (
      <div className={clsx("relative overflow-hidden bg-sand", className)}>
        <Image src={src} alt={alt} fill sizes={sizes} priority={priority} className="object-cover" />
      </div>
    );
  }

  const hue = placeholderHue(seed);
  const initial = alt.trim().charAt(0);

  return (
    <div
      role="img"
      aria-label={alt}
      className={clsx("relative grid place-items-center overflow-hidden", className)}
      style={{
        background: `radial-gradient(120% 90% at 20% 15%, hsl(${hue} 85% 88%) 0%, hsl(${hue} 70% 74%) 55%, hsl(${hue + 12} 60% 58%) 100%)`,
      }}
    >
      <svg className="absolute inset-0 size-full opacity-[.13]" aria-hidden="true">
        <defs>
          <pattern id={`p${hue}`} width="28" height="28" patternUnits="userSpaceOnUse">
            <circle cx="4" cy="4" r="1.6" fill="#fff" />
          </pattern>
        </defs>
        <rect width="100%" height="100%" fill={`url(#p${hue})`} />
      </svg>
      <span className="font-display text-5xl font-bold text-white/90 drop-shadow-sm">{initial}</span>
    </div>
  );
}

export function EmptyState({ icon = "bag", title, text, action }: { icon?: IconName; title: string; text?: string; action?: ReactNode }) {
  return (
    <div className="flex flex-col items-center px-6 py-16 text-center">
      <div className="mb-4 grid size-16 place-items-center rounded-full bg-brand-50 text-brand-600">
        <Icon name={icon} className="size-8" />
      </div>
      <h3 className="text-lg font-bold">{title}</h3>
      {text && <p className="mt-1 max-w-sm text-muted">{text}</p>}
      {action && <div className="mt-6">{action}</div>}
    </div>
  );
}

export function SectionTitle({ title, action }: { title: string; action?: ReactNode }) {
  return (
    <div className="mb-4 flex items-end justify-between gap-4">
      <h2 className="text-xl font-bold sm:text-2xl">{title}</h2>
      {action}
    </div>
  );
}
