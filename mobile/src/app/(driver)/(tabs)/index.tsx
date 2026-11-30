import * as Haptics from "expo-haptics";
import { Redirect, router, useFocusEffect } from "expo-router";
import { useCallback, useEffect, useState } from "react";
import { Alert, RefreshControl, ScrollView, View } from "react-native";
import { SafeAreaView } from "react-native-safe-area-context";
import { Icon } from "@/components/icon";
import { Badge, Button, Card, Loading, Row, Text } from "@/components/ui";
import { t } from "@/i18n";
import { api, ApiError, filePart } from "@/lib/api";
import { takePhoto } from "@/lib/camera";
import { echo } from "@/lib/echo";
import { usd } from "@/lib/format";
import { currentPosition, startTracking, stopTracking, watchForeground } from "@/lib/location-task";
import { useSession } from "@/lib/session";
import { colors, radius, space } from "@/lib/theme";
import type { Order } from "@/lib/types";

type Offer = {
  offer_id: number;
  expires_at: string;
  is_broadcast: boolean;
  kitchen: { name: string; area: string | null };
  dropoff_area: string | null;
  pickup_distance_km: number | null;
  dropoff_distance_km: number | null;
  fee: number;
  tip: number;
  cash_to_collect: number;
};

type Status = { registered: boolean; id?: number; status?: { value: string }; can_go_online?: boolean; is_online?: boolean };
type Earnings = { cash: { in_hand: number; limit: number; can_take_cash: boolean }; today: { trips: number; total: number } };

export default function DriverHome() {
  const { dict } = useSession();
  const d = dict.app.driver;
  const [status, setStatus] = useState<Status | null>(null);
  const [online, setOnline] = useState(false);
  const [offers, setOffers] = useState<Offer[]>([]);
  const [jobs, setJobs] = useState<Order[]>([]);
  const [earnings, setEarnings] = useState<Earnings | null>(null);
  const [busy, setBusy] = useState(false);
  const [now, setNow] = useState(() => Date.now());

  const refresh = useCallback(async () => {
    const s = await api<{ data: Status }>("driver/onboarding");
    setStatus(s.data);
    if (s.data.is_online !== undefined) setOnline(s.data.is_online);
    if (s.data.status?.value !== "approved") return;
    const [o, j, e] = await Promise.all([
      api<{ data: Offer[] }>("driver/offers"),
      api<{ data: Order[] }>("driver/jobs"),
      api<{ data: Earnings }>("driver/earnings"),
    ]);
    setOffers(o.data);
    setJobs(j.data);
    setEarnings(e.data);
  }, []);

  useFocusEffect(useCallback(() => { refresh().catch(() => {}); }, [refresh]));

  useEffect(() => {
    if (!online || !status?.id) return;
    const poll = setInterval(() => refresh().catch(() => {}), 10000);
    const clock = setInterval(() => setNow(Date.now()), 1000);
    const channel = echo()?.private(`driver.${status.id}`);
    channel?.listen(".delivery.offer", (offer: Offer) => {
      Haptics.notificationAsync(Haptics.NotificationFeedbackType.Warning);
      setOffers((all) => [offer, ...all.filter((x) => x.offer_id !== offer.offer_id)]);
    });
    channel?.listen(".order.status", () => refresh().catch(() => {}));

    // Keep the location fresh while this screen is open (background tracking is best effort)
    let gps: { remove: () => void } | null = null;
    let cancelled = false;
    watchForeground().then((sub) => {
      if (cancelled) sub?.remove();
      else gps = sub;
    }).catch(() => {});

    return () => {
      cancelled = true;
      gps?.remove();
      clearInterval(poll);
      clearInterval(clock);
      echo()?.leave(`driver.${status.id}`);
    };
  }, [online, status?.id, refresh]);

  if (!status) return <Loading />;
  if (status.status?.value !== "approved") return <Redirect href="/(driver)/onboarding" />;

  const goOnline = async (): Promise<void> => {
    setBusy(true);
    try {
      const pos = await currentPosition();
      if (!pos) {
        Alert.alert(d.locationNeeded);
        return;
      }
      const res = await api<{ data: { online: boolean; selfie_required?: boolean } }>("driver/online", { body: pos });

      // Random selfie re-check: an account cannot be lent to someone else
      if (res.data.selfie_required) {
        Alert.alert(d.selfieTitle, d.selfieBody, [{
          text: d.takeSelfie,
          onPress: async () => {
            const uri = await takePhoto(true);
            if (!uri) return;
            const form = new FormData();
            form.append("selfie", filePart(uri, "selfie.jpg"));
            await api("driver/selfie-check", { form });
            goOnline();
          },
        }]);
        return;
      }

      // Background tracking is unavailable in Expo Go on iOS; the foreground watcher still runs
      await startTracking({ title: d.trackingTitle, body: d.trackingBody }).catch(() => false);
      setOnline(true);
      refresh();
    } catch (e) {
      Alert.alert(e instanceof ApiError ? e.first : dict.common.error);
    } finally {
      setBusy(false);
    }
  };

  const goOffline = async () => {
    setBusy(true);
    try {
      await api("driver/offline", { method: "POST" });
      await stopTracking();
      setOnline(false);
      setOffers([]);
    } catch (e) {
      Alert.alert(e instanceof ApiError ? e.first : dict.common.error);
    } finally {
      setBusy(false);
    }
  };

  const respond = async (offer: Offer, accept: boolean) => {
    try {
      const r = await api<{ data: Order }>(`driver/offers/${offer.offer_id}/${accept ? "accept" : "decline"}`, { method: "POST" });
      setOffers((all) => all.filter((x) => x.offer_id !== offer.offer_id));
      if (accept && r?.data) router.push(`/(driver)/job/${r.data.id}`);
      refresh();
    } catch (e) {
      Alert.alert(e instanceof ApiError ? e.first : dict.common.error);
      refresh();
    }
  };

  const liveOffers = offers.filter((o) => new Date(o.expires_at).getTime() > now);

  return (
    <SafeAreaView edges={["top"]} style={{ flex: 1, backgroundColor: colors.cream }}>
      <ScrollView contentContainerStyle={{ padding: space.lg, gap: space.lg, paddingBottom: 100 }} refreshControl={<RefreshControl refreshing={false} onRefresh={refresh} />}>
        <View style={{ backgroundColor: online ? colors.olive600 : colors.ink, borderRadius: radius.xl, padding: space.xl, gap: space.md }}>
          <Row style={{ justifyContent: "space-between" }}>
            <Text variant="h2" color={colors.white}>{online ? d.online : d.offline}</Text>
            <View style={{ width: 14, height: 14, borderRadius: 7, backgroundColor: online ? "#BEF264" : "#78716C" }} />
          </Row>
          {earnings && <Text variant="small" color="rgba(255,255,255,.8)">{d.today}: {earnings.today.trips} · {usd(earnings.today.total)}</Text>}
          <Button variant={online ? "secondary" : "primary"} size="lg" title={online ? d.goOffline : d.goOnline} loading={busy} onPress={online ? goOffline : goOnline} />
        </View>

        {earnings && (
          <Card style={!earnings.cash.can_take_cash ? { borderWidth: 1.5, borderColor: colors.danger } : undefined}>
            <Row style={{ justifyContent: "space-between" }}>
              <Text variant="label">{d.cashInHand}</Text>
              <Text variant="h3" color={earnings.cash.can_take_cash ? colors.ink : colors.danger}>{usd(earnings.cash.in_hand)} / {usd(earnings.cash.limit)}</Text>
            </Row>
            {!earnings.cash.can_take_cash && <Text variant="small" color={colors.danger}>{d.settleCash}</Text>}
          </Card>
        )}

        {jobs.map((j) => (
          <Card key={j.id} onPress={() => router.push(`/(driver)/job/${j.id}`)} style={{ borderWidth: 2, borderColor: colors.olive600 }}>
            <Row style={{ justifyContent: "space-between" }}>
              <Text variant="h3">{d.activeJob}</Text>
              <Badge label={j.status_label} tone="olive" />
            </Row>
            <Text variant="small">{j.kitchen?.name} → {String(j.address?.area ?? "")}</Text>
          </Card>
        ))}

        {online && liveOffers.length === 0 && jobs.length === 0 && (
          <View style={{ alignItems: "center", padding: 32, gap: 8 }}>
            <Icon name="bike" size={40} color={colors.muted} />
            <Text color={colors.muted}>{d.waiting}</Text>
          </View>
        )}

        {liveOffers.map((o) => {
          const left = Math.max(0, Math.round((new Date(o.expires_at).getTime() - now) / 1000));
          return (
            <Card key={o.offer_id} style={{ borderWidth: 2, borderColor: colors.brand500 }}>
              <Row style={{ justifyContent: "space-between" }}>
                <Text variant="h2">{d.newJob}</Text>
                <Badge label={t(d.expiresIn, { s: left })} tone={left < 10 ? "danger" : "saffron"} />
              </Row>
              <Row><Icon name="store" size={18} color={colors.brand600} /><Text variant="small" style={{ flex: 1 }}>{d.pickup}: {o.kitchen.name}{o.kitchen.area ? ` · ${o.kitchen.area}` : ""} ({o.pickup_distance_km} {d.km})</Text></Row>
              <Row><Icon name="pin" size={18} color={colors.ink} /><Text variant="small" style={{ flex: 1 }}>{d.dropoff}: {o.dropoff_area ?? "—"} ({o.dropoff_distance_km} {d.km})</Text></Row>
              <Row gap={space.lg}>
                <Text variant="h3" color={colors.olive700}>{d.fee} {usd(o.fee)}</Text>
                {o.tip > 0 && <Text variant="label" color={colors.olive700}>+ {d.tip} {usd(o.tip)}</Text>}
              </Row>
              {o.cash_to_collect > 0 && <Badge label={`${d.collectCash} ${usd(o.cash_to_collect)}`} tone="saffron" />}
              <Row>
                <Button style={{ flex: 1 }} variant="olive" title={d.accept} onPress={() => respond(o, true)} />
                {!o.is_broadcast && <Button variant="secondary" title={d.decline} onPress={() => respond(o, false)} />}
              </Row>
            </Card>
          );
        })}
      </ScrollView>
    </SafeAreaView>
  );
}
