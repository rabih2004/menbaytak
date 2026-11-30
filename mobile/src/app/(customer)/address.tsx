import { router } from "expo-router";
import { useEffect, useState } from "react";
import { View } from "react-native";
import { AppMap } from "@/components/map";
import { Button, Chip, ErrorText, Field, Row, Screen, Text } from "@/components/ui";
import { api, ApiError } from "@/lib/api";
import { currentPosition } from "@/lib/location-task";
import { useSession } from "@/lib/session";
import { colors, space } from "@/lib/theme";
import type { Address } from "@/lib/types";

/** New address: drag the pin to the exact door, then building, floor and a landmark. */
export default function NewAddress() {
  const { dict, spot, setSpot } = useSession();
  const [pos, setPos] = useState(spot ?? { lat: 33.8938, lng: 35.5018 });
  const [form, setForm] = useState({ label: "home", area: "", building: "", floor: "", apartment: "", landmark: "", contact_phone: "" });
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!spot) currentPosition().then((p) => p && setPos(p)).catch(() => {});
  }, [spot]);

  const set = (k: keyof typeof form) => (v: string) => setForm((f) => ({ ...f, [k]: v }));

  const save = async () => {
    setBusy(true);
    setError(null);
    try {
      const r = await api<{ data: Address }>("addresses", { body: { ...form, ...pos } });
      setSpot({ lat: r.data.lat, lng: r.data.lng, label: [r.data.label, r.data.area].filter(Boolean).join(" · "), addressId: r.data.id });
      router.back();
    } catch (e) {
      setError(e instanceof ApiError ? e.first : dict.common.error);
    } finally {
      setBusy(false);
    }
  };

  return (
    <Screen>
      <Text variant="h2">{dict.cart.addAddress}</Text>
      <AppMap draggable={pos} onMove={setPos} style={{ height: 280 }} />
      <Text variant="caption" color={colors.muted}>{dict.account.dragPin}</Text>
      <Row>
        {(["home", "work", "other"] as const).map((l) => (
          <Chip key={l} label={dict.account[l]} active={form.label === l} onPress={() => set("label")(l)} />
        ))}
      </Row>
      <View style={{ gap: space.md }}>
        <Field placeholder={dict.account.area} value={form.area} onChangeText={set("area")} />
        <Field placeholder={dict.account.building} value={form.building} onChangeText={set("building")} />
        <Row>
          <View style={{ flex: 1 }}><Field placeholder={dict.account.floor} value={form.floor} onChangeText={set("floor")} /></View>
          <View style={{ flex: 1 }}><Field placeholder={dict.account.apartment} value={form.apartment} onChangeText={set("apartment")} /></View>
        </Row>
        <Field placeholder={dict.account.landmark} value={form.landmark} onChangeText={set("landmark")} />
        <Field placeholder={dict.account.phone} value={form.contact_phone} onChangeText={set("contact_phone")} keyboardType="phone-pad" />
      </View>
      <ErrorText message={error} />
      <Button title={dict.common.save} icon="check" onPress={save} loading={busy} size="lg" />
    </Screen>
  );
}
