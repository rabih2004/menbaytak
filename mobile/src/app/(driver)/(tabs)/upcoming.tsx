import { useFocusEffect } from "expo-router";
import { useCallback, useState } from "react";
import { Linking, Platform, RefreshControl, ScrollView, View } from "react-native";
import { SafeAreaView } from "react-native-safe-area-context";
import { Icon } from "@/components/icon";
import { AppMap } from "@/components/map";
import { Badge, Button, Card, Loading, Row, Text } from "@/components/ui";
import { t } from "@/i18n";
import { api } from "@/lib/api";
import { time, usd } from "@/lib/format";
import { useSession } from "@/lib/session";
import { colors, space } from "@/lib/theme";

type Upcoming = {
  order_id: number;
  number: string;
  status: string;
  status_label: string;
  ready_at: string | null;
  items_count: number;
  kitchen: { name: string; area: string | null; lat: number; lng: number };
  distance_km: number;
  dropoff_area: string | null;
  dropoff_distance_km: number | null;
  fee: number;
  tip: number;
  cash_to_collect: number;
};

/**
 * Orders being prepared at kitchens near the driver that have no driver yet, so drivers can
 * head over before the offer arrives. Read-only: the job itself still comes as an offer.
 */
export default function UpcomingScreen() {
  const { dict, locale } = useSession();
  const d = dict.app.driver;
  const [rows, setRows] = useState<Upcoming[] | null>(null);
  const [online, setOnline] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [now, setNow] = useState(() => Date.now());

  const load = useCallback(async () => {
    const s = await api<{ data: { is_online?: boolean } }>("driver/onboarding");
    setOnline(s.data.is_online ?? false);
    const r = await api<{ data: Upcoming[] }>("driver/upcoming");
    setRows(r.data);
    setNow(Date.now());
  }, []);

  // Refresh on focus and every 20 s while the tab is open
  useFocusEffect(
    useCallback(() => {
      load().catch(() => setRows((r) => r ?? []));
      const poll = setInterval(() => load().catch(() => {}), 20000);
      return () => clearInterval(poll);
    }, [load]),
  );

  const navigate = (lat: number, lng: number) => {
    const google = Platform.select({ ios: `comgooglemaps://?daddr=${lat},${lng}&directionsmode=driving`, default: `google.navigation:q=${lat},${lng}` });
    Linking.openURL(google!)
      .catch(() => Linking.openURL(`https://waze.com/ul?ll=${lat},${lng}&navigate=yes`))
      .catch(() => Linking.openURL(`https://www.google.com/maps/dir/?api=1&destination=${lat},${lng}`));
  };

  if (!rows) return <Loading />;

  const readyLabel = (iso: string | null) =>
    !iso || new Date(iso).getTime() <= now ? d.readyNow : t(d.readyAt, { time: time(iso, locale) });

  return (
    <SafeAreaView edges={["top"]} style={{ flex: 1, backgroundColor: colors.cream }}>
      <ScrollView
        contentContainerStyle={{ padding: space.lg, gap: space.lg, paddingBottom: 120 }}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={async () => { setRefreshing(true); await load().catch(() => {}); setRefreshing(false); }} />}
      >
        <Text variant="title">{d.upcomingTitle}</Text>
        <Text variant="small" color={colors.muted}>{d.upcomingIntro}</Text>

        {rows.length > 0 && (
          <AppMap
            pins={rows.map((r) => ({ id: String(r.order_id), lat: Number(r.kitchen.lat), lng: Number(r.kitchen.lng), kind: "kitchen" as const, title: r.kitchen.name }))}
            style={{ height: 200 }}
          />
        )}

        {rows.length === 0 && (
          <Card>
            <Row>
              <Icon name="clock" color={colors.muted} />
              <Text variant="small" color={colors.muted} style={{ flex: 1 }}>{online ? d.upcomingEmpty : d.upcomingOffline}</Text>
            </Row>
          </Card>
        )}

        {rows.map((r) => (
          <Card key={r.order_id}>
            <Row style={{ justifyContent: "space-between" }}>
              <Text variant="h3" style={{ flex: 1 }} numberOfLines={1}>{r.kitchen.name}</Text>
              <Badge label={readyLabel(r.ready_at)} tone={r.status === "ready" ? "olive" : "saffron"} />
            </Row>
            <Text variant="small" color={colors.muted}>
              {[r.kitchen.area, t(d.away, { km: r.distance_km.toFixed(1) })].filter(Boolean).join(" · ")}
            </Text>

            <View style={{ gap: 2 }}>
              <Text variant="small">
                {d.dropoff}: {r.dropoff_area ?? "—"}{r.dropoff_distance_km != null ? ` · ${r.dropoff_distance_km} ${d.km}` : ""}
              </Text>
              <Text variant="caption" color={colors.muted}>#{r.number} · {t(d.items, { n: r.items_count })} · {r.status_label}</Text>
            </View>

            <Row style={{ justifyContent: "space-between" }}>
              <Text variant="h3" color={colors.olive700}>{usd(r.fee)}{r.tip > 0 ? ` + ${usd(r.tip)}` : ""}</Text>
              {r.cash_to_collect > 0 && <Badge label={`${d.collectCash} ${usd(r.cash_to_collect)}`} tone="saffron" />}
            </Row>

            <Button variant="secondary" icon="pin" title={d.navigate} onPress={() => navigate(Number(r.kitchen.lat), Number(r.kitchen.lng))} />
          </Card>
        ))}
      </ScrollView>
    </SafeAreaView>
  );
}
