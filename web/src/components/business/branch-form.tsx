"use client";

import { MapView } from "../site/map";
import { useI18n, useSpot } from "../providers";
import type { Branch } from "@/lib/types";

export type BranchInput = Omit<Branch, "id" | "is_active"> & { is_active?: boolean };

const BEIRUT = { lat: 33.8938, lng: 35.5018 };

export function emptyBranch(at?: { lat: number; lng: number } | null): BranchInput {
  return {
    name: "",
    contact_name: "",
    contact_phone: "",
    area: "",
    street: "",
    building: "",
    floor: "",
    directions: "",
    lat: at?.lat ?? BEIRUT.lat,
    lng: at?.lng ?? BEIRUT.lng,
  };
}

/** Pin on the map plus the details a driver needs to find the branch entrance. */
export function BranchFields({ value, onChange }: { value: BranchInput; onChange: (v: BranchInput) => void }) {
  const { dict } = useI18n();
  const b = dict.business;
  const set = (key: keyof BranchInput) => (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => onChange({ ...value, [key]: e.target.value });

  return (
    <div className="space-y-3">
      <input className="field" placeholder={b.branchName} value={value.name} onChange={set("name")} required />
      <MapView draggable={{ lat: value.lat, lng: value.lng }} onMove={(p) => onChange({ ...value, ...p })} className="h-56" zoom={16} />
      <p className="text-xs text-muted">{b.dragPin}</p>
      <div className="grid gap-3 sm:grid-cols-2">
        <input className="field" placeholder={b.area} value={value.area ?? ""} onChange={set("area")} />
        <input className="field" placeholder={b.street} value={value.street ?? ""} onChange={set("street")} />
        <input className="field" placeholder={b.building} value={value.building ?? ""} onChange={set("building")} />
        <input className="field" placeholder={b.floor} value={value.floor ?? ""} onChange={set("floor")} />
        <input className="field" placeholder={b.contactName} value={value.contact_name ?? ""} onChange={set("contact_name")} />
        <input className="field" placeholder={b.contactPhone} value={value.contact_phone ?? ""} onChange={set("contact_phone")} dir="ltr" inputMode="tel" />
      </div>
      <textarea className="field resize-none" rows={2} placeholder={b.directions} value={value.directions ?? ""} onChange={set("directions")} />
    </div>
  );
}

/** Start the pin where the visitor last chose to deliver, if anywhere. */
export function useStartSpot() {
  const { spot } = useSpot();
  return spot ? { lat: spot.lat, lng: spot.lng } : null;
}
