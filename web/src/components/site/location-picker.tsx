"use client";

import { useEffect, useState } from "react";
import { api, isSignedIn } from "@/lib/client";
import type { Address } from "@/lib/types";
import { useI18n, useSpot, type Spot } from "../providers";
import { Button } from "../ui/button";
import { Icon } from "../ui/icons";
import { Modal } from "../ui/overlay";
import { MapView } from "./map";

const BEIRUT = { lat: 33.8938, lng: 35.5018 };

/** Choose where to deliver: saved address, GPS, or a pin dropped on the map. */
export function LocationPicker({ open, onClose }: { open: boolean; onClose: () => void }) {
  const { dict } = useI18n();
  const { spot, setSpot } = useSpot();
  const [pos, setPos] = useState(spot ?? BEIRUT);
  const [addresses, setAddresses] = useState<Address[]>([]);
  const [locating, setLocating] = useState(false);

  useEffect(() => {
    if (open && isSignedIn()) {
      api<{ data: Address[] }>("addresses").then((r) => setAddresses(r.data)).catch(() => {});
    }
  }, [open]);

  const locate = () => {
    if (!navigator.geolocation) return;
    setLocating(true);
    navigator.geolocation.getCurrentPosition(
      (p) => {
        setPos({ lat: p.coords.latitude, lng: p.coords.longitude });
        setLocating(false);
      },
      () => setLocating(false),
      { enableHighAccuracy: true, timeout: 10000 },
    );
  };

  const choose = (s: Spot) => {
    setSpot(s);
    onClose();
  };

  return (
    <Modal open={open} onClose={onClose} title={dict.home.setAddress} wide>
      {addresses.length > 0 && (
        <ul className="mb-5 space-y-2">
          {addresses.map((a) => (
            <li key={a.id}>
              <button
                onClick={() => choose({ lat: a.lat, lng: a.lng, label: [a.label, a.area].filter(Boolean).join(" · "), addressId: a.id })}
                className="flex w-full items-center gap-3 rounded-2xl p-3 text-start ring-1 ring-line hover:ring-brand-300"
              >
                <span className="grid size-10 place-items-center rounded-full bg-brand-50 text-brand-600"><Icon name="pin" /></span>
                <span className="min-w-0">
                  <span className="block font-semibold capitalize">{a.label}</span>
                  <span className="block truncate text-sm text-muted">{[a.area, a.building, a.landmark].filter(Boolean).join(" · ")}</span>
                </span>
              </button>
            </li>
          ))}
        </ul>
      )}

      <MapView draggable={pos} onMove={setPos} className="h-80" />
      <p className="mt-2 text-sm text-muted">{dict.account.dragPin}</p>

      <div className="mt-5 flex flex-col gap-3 sm:flex-row">
        <Button variant="secondary" onClick={locate} loading={locating} className="sm:flex-1">
          <Icon name="locate" className="size-4.5" />
          {dict.home.useLocation}
        </Button>
        <Button onClick={() => choose({ lat: pos.lat, lng: pos.lng, label: "" })} className="sm:flex-1">
          <Icon name="check" className="size-4.5" />
          {dict.common.save}
        </Button>
      </div>
    </Modal>
  );
}
