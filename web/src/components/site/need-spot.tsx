"use client";

import { useState, type ReactNode } from "react";
import { useI18n, useSpot, type Spot } from "../providers";
import { Button } from "../ui/button";
import { Icon } from "../ui/icons";
import { EmptyState } from "../ui/misc";
import { LocationPicker } from "./location-picker";

/** Renders children with the pinned delivery spot, or asks for one first. */
export function NeedSpot({ children }: { children: (spot: Spot) => ReactNode }) {
  const { dict } = useI18n();
  const { spot } = useSpot();
  const [open, setOpen] = useState(false);

  if (spot) return <>{children(spot)}</>;

  return (
    <>
      <EmptyState
        icon="pin"
        title={dict.home.setAddress}
        action={
          <Button onClick={() => setOpen(true)}>
            <Icon name="locate" className="size-4.5" />
            {dict.home.pickOnMap}
          </Button>
        }
      />
      <LocationPicker open={open} onClose={() => setOpen(false)} />
    </>
  );
}
