import { useFocusEffect } from "expo-router";
import { useCallback, useState } from "react";
import { View } from "react-native";
import { Card, Chip, Loading, Row, Screen, Text } from "@/components/ui";
import { api } from "@/lib/api";
import { usd } from "@/lib/format";
import { useSession } from "@/lib/session";
import { colors, radius } from "@/lib/theme";

type Report = { orders: number; delivered: number; sales: number; average_order_value: number; series: { period: string; sales: number; orders: number }[]; top_dishes?: { dish_id: number; name: string; quantity: number }[] };

export default function EarningsScreen() {
  const { dict } = useSession();
  const [days, setDays] = useState(7);
  const [report, setReport] = useState<Report | null>(null);
  const [balance, setBalance] = useState<number | null>(null);

  useFocusEffect(
    useCallback(() => {
      const from = new Date(Date.now() - (days - 1) * 86400000).toISOString().slice(0, 10);
      api<{ data: Report }>(`kitchen/report?from=${from}`).then((r) => setReport(r.data));
      api<{ data: { balance: number } }>("kitchen/earnings").then((r) => setBalance(r.data.balance));
    }, [days]),
  );

  if (!report) return <Loading />;
  const max = Math.max(1, ...report.series.map((s) => s.sales));

  return (
    <Screen>
      <Text variant="title">{dict.dashboard.reports}</Text>
      <Row>{[7, 30].map((d) => <Chip key={d} label={`${d}d`} active={days === d} onPress={() => setDays(d)} />)}</Row>

      <View style={{ backgroundColor: colors.olive600, borderRadius: radius.lg, padding: 20, gap: 4 }}>
        <Text variant="label" color="rgba(255,255,255,.8)">{dict.dashboard.earnings}</Text>
        <Text variant="title" color={colors.white}>{usd(balance ?? 0)}</Text>
      </View>

      <Row>
        <Card style={{ flex: 1 }}><Text variant="caption" color={colors.muted}>{dict.dashboard.sales}</Text><Text variant="h2">{usd(report.sales)}</Text></Card>
        <Card style={{ flex: 1 }}><Text variant="caption" color={colors.muted}>{dict.dashboard.ordersCount}</Text><Text variant="h2">{report.delivered}</Text></Card>
      </Row>

      <Card>
        <Text variant="h3">{dict.dashboard.sales}</Text>
        <View style={{ flexDirection: "row", alignItems: "flex-end", height: 120, gap: 4, direction: "ltr" }}>
          {report.series.map((s) => <View key={s.period} style={{ flex: 1, height: `${Math.max(3, (s.sales / max) * 100)}%`, backgroundColor: colors.brand500, borderTopLeftRadius: 4, borderTopRightRadius: 4 }} />)}
        </View>
      </Card>

      {!!report.top_dishes?.length && (
        <Card>
          <Text variant="h3">{dict.dashboard.topDishes}</Text>
          {report.top_dishes.map((d, i) => (
            <Row key={d.dish_id} style={{ justifyContent: "space-between" }}>
              <Text variant="small" style={{ flex: 1 }}>{i + 1}. {d.name}</Text>
              <Text variant="label">{d.quantity}×</Text>
            </Row>
          ))}
        </Card>
      )}
    </Screen>
  );
}
