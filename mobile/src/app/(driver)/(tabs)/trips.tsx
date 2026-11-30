import { useFocusEffect } from "expo-router";
import { useCallback, useState } from "react";
import { View } from "react-native";
import { Badge, Card, Loading, Row, Screen, Text } from "@/components/ui";
import { api } from "@/lib/api";
import { dateTime, usd } from "@/lib/format";
import { useSession } from "@/lib/session";
import { colors, radius } from "@/lib/theme";
import type { Paginated } from "@/lib/types";

type Period = { trips: number; fees: number; tips: number; total: number; distance_km: number };
type Summary = { today: Period; week: Period; month: Period; rating: number | null; acceptance_rate: number; cash: { in_hand: number; limit: number } };
type Trip = { id: number; order_number: string; kitchen: string; status: { value: string; label: string }; fee: number; tip: number; distance_km: number | null; delivered_at: string | null; assigned_at: string | null };

/** Earnings by day, week and month, cash balance and trip history. */
export default function TripsScreen() {
  const { dict, locale } = useSession();
  const d = dict.app.driver;
  const [summary, setSummary] = useState<Summary | null>(null);
  const [trips, setTrips] = useState<Trip[]>([]);

  useFocusEffect(
    useCallback(() => {
      api<{ data: Summary }>("driver/earnings").then((r) => setSummary(r.data));
      api<Paginated<Trip>>("driver/trips").then((r) => setTrips(r.data));
    }, []),
  );

  if (!summary) return <Loading />;

  return (
    <Screen>
      <Text variant="title">{dict.app.tabs.earnings}</Text>
      <View style={{ backgroundColor: colors.olive600, borderRadius: radius.xl, padding: 20, gap: 4 }}>
        <Text variant="label" color="rgba(255,255,255,.8)">{d.week}</Text>
        <Text variant="title" color={colors.white}>{usd(summary.week.total)}</Text>
        <Text variant="small" color="rgba(255,255,255,.8)">{summary.week.trips} {d.trips} · {summary.week.distance_km} {d.km}</Text>
      </View>
      <Row>
        <Card style={{ flex: 1 }}><Text variant="caption" color={colors.muted}>{d.today}</Text><Text variant="h2">{usd(summary.today.total)}</Text></Card>
        <Card style={{ flex: 1 }}><Text variant="caption" color={colors.muted}>{d.month}</Text><Text variant="h2">{usd(summary.month.total)}</Text></Card>
      </Row>
      <Row>
        <Card style={{ flex: 1 }}><Text variant="caption" color={colors.muted}>★</Text><Text variant="h2">{summary.rating ?? "—"}</Text></Card>
        <Card style={{ flex: 1 }}><Text variant="caption" color={colors.muted}>%</Text><Text variant="h2">{summary.acceptance_rate}</Text></Card>
        <Card style={{ flex: 1 }}><Text variant="caption" color={colors.muted}>{d.cashInHand}</Text><Text variant="h2">{usd(summary.cash.in_hand)}</Text></Card>
      </Row>

      <Text variant="h2">{d.trips}</Text>
      {trips.map((tr) => (
        <Card key={tr.id}>
          <Row style={{ justifyContent: "space-between" }}>
            <Text variant="h3" style={{ flex: 1 }} numberOfLines={1}>{tr.kitchen}</Text>
            <Text variant="h3" color={colors.olive700}>{usd(tr.fee + tr.tip)}</Text>
          </Row>
          <Row style={{ justifyContent: "space-between" }}>
            <Text variant="caption" color={colors.muted}>{dateTime(tr.delivered_at ?? tr.assigned_at, locale)} · {tr.distance_km ?? "—"} {d.km}</Text>
            <Badge label={tr.status.label} tone={tr.status.value === "delivered" ? "olive" : "gray"} />
          </Row>
        </Card>
      ))}
    </Screen>
  );
}
