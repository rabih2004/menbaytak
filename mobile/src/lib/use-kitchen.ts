import { useFocusEffect } from "expo-router";
import { useCallback, useState } from "react";
import { api, ApiError } from "./api";
import type { Kitchen } from "./types";

export type MyKitchen = Kitchen & { status: string; status_label: string; pause_reason: string | null; paused_until: string | null };

/** The signed-in cook's kitchen; `missing` when they haven't created one yet. */
export function useMyKitchen() {
  const [kitchen, setKitchen] = useState<MyKitchen | null>(null);
  const [missing, setMissing] = useState(false);

  const reload = useCallback(async () => {
    try {
      setKitchen((await api<{ data: MyKitchen }>("kitchen")).data);
      setMissing(false);
    } catch (e) {
      if (e instanceof ApiError && e.status === 404) setMissing(true);
    }
  }, []);

  useFocusEffect(
    useCallback(() => {
      reload();
    }, [reload]),
  );

  return { kitchen, missing, reload };
}
