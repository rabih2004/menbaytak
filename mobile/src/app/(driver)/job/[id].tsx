import { router, useLocalSearchParams } from "expo-router";
import { useCallback, useEffect, useState } from "react";
import { Alert, Keyboard, Linking, Platform, Pressable, View } from "react-native";
import { Icon } from "@/components/icon";
import { AppMap } from "@/components/map";
import { Badge, Button, Card, Field, Loading, Row, Screen, Sheet, Text } from "@/components/ui";
import { api, ApiError, filePart } from "@/lib/api";
import { takePhoto } from "@/lib/camera";
import { usd } from "@/lib/format";
import { useSession } from "@/lib/session";
import { colors, space } from "@/lib/theme";
import type { Order } from "@/lib/types";

type Job = Order & { cash_to_collect?: number; delivery?: Order["delivery"] & { status: string } };

/**
 * One delivery, step by step: go to the kitchen → confirm pickup with the order code →
 * go to the customer (exact address revealed after pickup) → deliver with the PIN or a doorstep photo.
 */
export default function JobScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { dict } = useSession();
  const d = dict.app.driver;
  const [job, setJob] = useState<Job | null>(null);
  const [code, setCode] = useState("");
  const [failing, setFailing] = useState(false);
  const [reason, setReason] = useState("");
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => {
    const r = await api<{ data: Job[] }>("driver/jobs");
    const found = r.data.find((j) => String(j.id) === id);
    if (!found) {
      router.replace("/(driver)/(tabs)");
      return;
    }
    setJob(found);
  }, [id]);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- async fetch; state is set after the response
    load().catch(() => {});
    const poll = setInterval(() => load().catch(() => {}), 15000);
    return () => clearInterval(poll);
  }, [load]);

  if (!job?.delivery) return <Loading />;

  const deliveryId = job.delivery.id;
  const step = job.delivery?.status ?? "assigned";
  const pickedUp = ["picked_up", "at_customer"].includes(step) || ["picked_up", "on_the_way"].includes(job.status);
  const target = pickedUp ? { lat: Number(job.address?.lat), lng: Number(job.address?.lng) } : { lat: job.kitchen!.lat, lng: job.kitchen!.lng };

  const act = async (path: string, body?: unknown, form?: FormData) => {
    setBusy(true);
    try {
      await api(`driver/jobs/${deliveryId}/${path}`, { body, form, method: "POST" });
      setCode("");
      if (path === "deliver" || path === "fail") {
        router.replace("/(driver)/(tabs)");
        return;
      }
      await load();
    } catch (e) {
      Alert.alert(e instanceof ApiError ? e.first : dict.common.error);
    } finally {
      setBusy(false);
    }
  };

  // The number pad has no "Done" key: close it once the code is complete so the confirm button shows
  const enterCode = (value: string, length: number) => {
    const digits = value.replace(/\D/g, "");
    setCode(digits);
    if (digits.length === length) Keyboard.dismiss();
  };

  const navigate = () => {
    const { lat, lng } = target;
    const google = Platform.select({ ios: `comgooglemaps://?daddr=${lat},${lng}&directionsmode=driving`, default: `google.navigation:q=${lat},${lng}` });
    Linking.openURL(google!).catch(() => Linking.openURL(`https://waze.com/ul?ll=${lat},${lng}&navigate=yes`)).catch(() => Linking.openURL(`https://www.google.com/maps/dir/?api=1&destination=${lat},${lng}`));
  };

  const photoDelivery = async () => {
    const uri = await takePhoto();
    if (!uri) return;
    const form = new FormData();
    form.append("photo", filePart(uri, "door.jpg"));
    act("deliver", undefined, form);
  };

  return (
    <Screen>
      <Row>
        <Pressable onPress={() => router.back()} hitSlop={12}><Icon name="back" flip /></Pressable>
        <Text variant="caption" color={colors.muted}>#{job.number}</Text>
        <Badge label={job.status_label} tone="olive" />
      </Row>

      <AppMap pins={[{ id: "t", ...target, kind: pickedUp ? "home" : "kitchen" }]} style={{ height: 220 }} />
      <Button variant="secondary" icon="pin" title={d.navigate} onPress={navigate} />

      <Card>
        <Text variant="caption" color={colors.muted}>{pickedUp ? d.dropoff : d.pickup}</Text>
        {pickedUp ? (
          <>
            <Text variant="h3">{job.customer?.name}</Text>
            <Text variant="small">{[job.address?.area, job.address?.street, job.address?.building, job.address?.floor && `${dict.account.floor} ${job.address.floor}`, job.address?.apartment].filter(Boolean).join(" · ")}</Text>
            {job.address?.landmark && <Text variant="small" color={colors.brand700}>📍 {String(job.address.landmark)}</Text>}
          </>
        ) : (
          <>
            <Text variant="h3">{job.kitchen?.name}</Text>
            <Text variant="small" color={colors.muted}>{job.kitchen?.area}</Text>
          </>
        )}
        {job.notes && <Text variant="small" style={{ backgroundColor: colors.saffron100, padding: 8, borderRadius: 10 }}>{job.notes}</Text>}
      </Card>

      <Card>
        {job.items?.map((i) => <Text key={i.id} variant="small">{i.quantity}× {i.name}</Text>)}
        <Row style={{ justifyContent: "space-between", marginTop: space.sm }}>
          <Text variant="label">{d.fee}</Text>
          <Text variant="h3" color={colors.olive700}>{usd(job.delivery?.fee.amount ?? 0)}{job.tip.amount > 0 ? ` + ${usd(job.tip.amount)}` : ""}</Text>
        </Row>
        {(job.cash_to_collect ?? 0) > 0 && <Badge label={`${d.collectCash} ${usd(job.cash_to_collect)}`} tone="saffron" />}
      </Card>

      {/* Step actions */}
      {!pickedUp && step === "assigned" && <Button size="lg" title={d.arrivedKitchen} loading={busy} onPress={() => act("arrived-kitchen")} />}
      {!pickedUp && (
        <Card>
          <Field label={d.enterPickupCode} value={code} onChangeText={(v) => enterCode(v, 6)} keyboardType="number-pad" maxLength={6} style={{ fontSize: 24, textAlign: "center", letterSpacing: 8 }} />
          <Button title={d.confirmPickup} disabled={code.length !== 6} loading={busy} onPress={() => act("pickup", { code })} />
        </Card>
      )}

      {pickedUp && step !== "at_customer" && <Button size="lg" title={d.arrivedCustomer} loading={busy} onPress={() => act("arrived-customer")} />}
      {pickedUp && (
        <Card>
          <Field label={d.enterPin} value={code} onChangeText={(v) => enterCode(v, 4)} keyboardType="number-pad" maxLength={4} style={{ fontSize: 28, textAlign: "center", letterSpacing: 12 }} />
          <Button variant="olive" size="lg" title={d.confirmDelivery} disabled={code.length !== 4} loading={busy} onPress={() => act("deliver", { pin: code })} />
          {job.leave_at_door && <Button variant="secondary" icon="camera" title={d.doorPhoto} onPress={photoDelivery} />}
        </Card>
      )}

      {pickedUp && <Button variant="ghost" title={d.cantDeliver} onPress={() => setFailing(true)} />}

      <Sheet visible={failing} onClose={() => setFailing(false)} title={d.cantDeliver}>
        <Field label={d.failReason} value={reason} onChangeText={setReason} multiline />
        <Button variant="danger" title={dict.common.save} disabled={reason.trim().length < 3} onPress={() => { setFailing(false); act("fail", { reason }); }} />
      </Sheet>

      <View style={{ height: 40 }} />
    </Screen>
  );
}
