import { router, useFocusEffect } from "expo-router";
import { useCallback, useState } from "react";
import { View } from "react-native";
import { Badge, Button, Card, Chip, Empty, FoodImage, Loading, Row, Screen, Text } from "@/components/ui";
import { api } from "@/lib/api";
import { dateTime, usd } from "@/lib/format";
import { useSession } from "@/lib/session";
import { colors } from "@/lib/theme";
import type { Order, Paginated } from "@/lib/types";

const ACTIVE = ["scheduled", "placed", "accepted", "preparing", "ready", "picked_up", "on_the_way"];

export default function OrdersScreen() {
  const { dict, locale, signedIn } = useSession();
  const [tab, setTab] = useState<"active" | "past">("active");
  const [orders, setOrders] = useState<Order[] | null>(null);

  useFocusEffect(
    useCallback(() => {
      if (!signedIn) return;
      setOrders(null);
      api<Paginated<Order>>(`orders?state=${tab}`).then((r) => setOrders(r.data)).catch(() => setOrders([]));
    }, [tab, signedIn]),
  );

  if (!signedIn) {
    return <Screen><Empty icon="receipt" title={dict.order.noOrders} action={<Button title={dict.nav.signIn} onPress={() => router.push("/login")} />} /></Screen>;
  }

  return (
    <Screen>
      <Text variant="title">{dict.nav.orders}</Text>
      <Row>
        <Chip label={dict.order.active} active={tab === "active"} onPress={() => setTab("active")} />
        <Chip label={dict.order.past} active={tab === "past"} onPress={() => setTab("past")} />
      </Row>
      {orders === null ? (
        <Loading />
      ) : orders.length === 0 ? (
        <Empty icon="receipt" title={dict.order.noOrders} />
      ) : (
        orders.map((o) => (
          <Card key={o.id} onPress={() => router.push(`/(customer)/order/${o.id}`)}>
            <Row>
              <FoodImage uri={o.kitchen?.logo} name={o.kitchen?.name ?? ""} seed={o.kitchen?.slug ?? o.id} size={52} />
              <View style={{ flex: 1 }}>
                <Text variant="h3" numberOfLines={1}>{o.kitchen?.name}</Text>
                <Text variant="caption" color={colors.muted}>{dateTime(o.created_at, locale)}</Text>
              </View>
              <View style={{ alignItems: "flex-end", gap: 4 }}>
                <Badge label={o.status_label} tone={ACTIVE.includes(o.status) ? "brand" : o.status === "delivered" ? "olive" : "gray"} />
                <Text variant="label">{usd(o.total.amount)}</Text>
              </View>
            </Row>
          </Card>
        ))
      )}
    </Screen>
  );
}
