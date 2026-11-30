import { router, useLocalSearchParams } from "expo-router";
import { useEffect, useState } from "react";
import { Pressable, ScrollView, View } from "react-native";
import { SafeAreaView } from "react-native-safe-area-context";
import { DishRow } from "@/components/cards";
import { Icon } from "@/components/icon";
import { Badge, Card, Empty, FoodImage, Loading, Row, Text } from "@/components/ui";
import { api } from "@/lib/api";
import { usd } from "@/lib/format";
import { useSession } from "@/lib/session";
import { colors, space } from "@/lib/theme";
import type { Kitchen } from "@/lib/types";

export default function KitchenScreen() {
  const { slug } = useLocalSearchParams<{ slug: string }>();
  const { dict, spot, cart } = useSession();
  const [kitchen, setKitchen] = useState<Kitchen | null>(null);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    const qs = spot ? `?lat=${spot.lat}&lng=${spot.lng}` : "";
    api<{ data: Kitchen }>(`kitchens/${slug}${qs}`, { auth: false }).then((r) => setKitchen(r.data)).catch(() => setFailed(true));
  }, [slug, spot]);

  if (failed) return <SafeAreaView style={{ flex: 1 }}><Empty icon="store" title={dict.kitchen.closed} /></SafeAreaView>;
  if (!kitchen) return <Loading />;

  const count = cart.kitchen?.id === kitchen.id ? cart.items.reduce((n, i) => n + i.quantity, 0) : 0;
  const today = new Date().getDay();
  const hours = kitchen.hours?.find((h) => h.day === today);

  return (
    <View style={{ flex: 1, backgroundColor: colors.cream }}>
      <ScrollView contentContainerStyle={{ paddingBottom: 140 }}>
        <View>
          <FoodImage uri={kitchen.cover} name={kitchen.name} seed={kitchen.slug} style={{ height: 230, borderRadius: 0 }} />
          <SafeAreaView edges={["top"]} style={{ position: "absolute", top: 0, start: 0, end: 0 }}>
            <Pressable onPress={() => router.back()} style={{ margin: space.lg, width: 40, height: 40, borderRadius: 20, backgroundColor: "rgba(255,255,255,.95)", alignItems: "center", justifyContent: "center" }} accessibilityLabel={dict.common.back}>
              <Icon name="back" flip />
            </Pressable>
          </SafeAreaView>
        </View>

        <View style={{ padding: space.lg, gap: space.md, marginTop: -36 }}>
          <FoodImage uri={kitchen.logo} name={kitchen.name} seed={`${kitchen.slug}-logo`} size={76} style={{ borderWidth: 4, borderColor: colors.cream, borderRadius: 24 }} />
          <Text variant="title">{kitchen.name}</Text>
          <Row style={{ flexWrap: "wrap" }}>
            {kitchen.badges?.map((b) => <Badge key={b.slug} label={b.name} tone={b.slug === "verified" ? "olive" : "saffron"} />)}
            {kitchen.is_paused ? <Badge label={dict.kitchen.paused} tone="danger" /> : <Badge label={kitchen.is_open ? dict.kitchen.open : dict.kitchen.closed} tone={kitchen.is_open ? "olive" : "gray"} />}
            {kitchen.offers_pickup && <Badge label={dict.kitchen.pickup} tone="info" />}
          </Row>
          <Row gap={space.lg} style={{ flexWrap: "wrap" }}>
            <Row gap={4}>
              <Icon name="star" size={16} color={colors.saffron400} />
              <Text variant="label">{kitchen.rating !== null ? `${kitchen.rating.toFixed(1)} (${kitchen.rating_count})` : dict.kitchen.new}</Text>
            </Row>
            <Row gap={4}><Icon name="clock" size={16} color={colors.muted} /><Text variant="small" color={colors.muted}>{kitchen.prep_minutes} {dict.kitchen.prep}</Text></Row>
            <Text variant="small" color={colors.muted}>{dict.kitchen.minOrder} {usd(kitchen.min_order.amount)}</Text>
          </Row>
          {hours && <Text variant="small" color={colors.muted}>{dict.kitchen.hours}: {hours.is_closed ? dict.kitchen.closedDay : `${hours.opens_at} – ${hours.closes_at}`}</Text>}
          {kitchen.story && (
            <Card>
              <Text variant="h3">{dict.kitchen.story}</Text>
              <Text variant="small" color={colors.muted}>{kitchen.story}</Text>
            </Card>
          )}

          {kitchen.menu?.map((section) => (
            <View key={section.id} style={{ gap: space.md, marginTop: space.md }}>
              <Text variant="h2">{section.name}</Text>
              {section.dishes.map((d) => <DishRow key={d.id} dish={d} />)}
            </View>
          ))}
        </View>
      </ScrollView>

      {count > 0 && (
        <SafeAreaView edges={["bottom"]} style={{ position: "absolute", bottom: 0, start: 0, end: 0, padding: space.lg }}>
          <Pressable onPress={() => router.push("/(customer)/(tabs)/cart")} style={{ backgroundColor: colors.brand600, borderRadius: 999, padding: 16, flexDirection: "row", alignItems: "center", justifyContent: "space-between" }}>
            <Text variant="h3" color={colors.white}>{dict.cart.checkout} · {count}</Text>
            <Icon name="cart" color={colors.white} />
          </Pressable>
        </SafeAreaView>
      )}
    </View>
  );
}
