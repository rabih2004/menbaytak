import { router } from "expo-router";
import { View } from "react-native";
import { t } from "@/i18n";
import { usd } from "@/lib/format";
import { useSession } from "@/lib/session";
import { colors, space } from "@/lib/theme";
import type { DishCard as Dish, KitchenCard as Kitchen } from "@/lib/types";
import { Icon } from "./icon";
import { Badge, Card, FoodImage, Row, Text } from "./ui";

export function KitchenCard({ kitchen, wide }: { kitchen: Kitchen; wide?: boolean }) {
  const { dict } = useSession();
  const verified = kitchen.badges?.some((b) => b.slug === "verified");

  return (
    <Card style={{ padding: 0, overflow: "hidden", width: wide ? 280 : undefined }} onPress={() => router.push(`/(customer)/kitchen/${kitchen.slug}`)}>
      <View>
        <FoodImage uri={kitchen.cover ?? kitchen.logo} name={kitchen.name} seed={kitchen.slug} style={{ height: 150, borderRadius: 0 }} />
        {!kitchen.is_open && (
          <View style={{ position: "absolute", inset: 0, backgroundColor: "rgba(42,29,21,.45)", alignItems: "center", justifyContent: "center" }}>
            <Text variant="h3" color={colors.white}>{dict.kitchen.closed}</Text>
          </View>
        )}
      </View>
      <View style={{ padding: space.md, gap: 4 }}>
        <Row style={{ justifyContent: "space-between" }}>
          <Text variant="h3" numberOfLines={1} style={{ flex: 1 }}>{kitchen.name}</Text>
          {kitchen.rating !== null ? (
            <Row gap={3}><Icon name="star" size={15} color={colors.saffron400} /><Text variant="label">{kitchen.rating.toFixed(1)}</Text></Row>
          ) : (
            <Badge label={dict.kitchen.new} tone="saffron" />
          )}
        </Row>
        <Text variant="small" color={colors.muted} numberOfLines={1}>{[kitchen.cuisines?.join(" · "), kitchen.area].filter(Boolean).join(" — ")}</Text>
        <Row gap={space.md}>
          <Row gap={3}><Icon name="clock" size={14} color={colors.muted} /><Text variant="caption" color={colors.muted}>{kitchen.prep_minutes} {dict.common.min}</Text></Row>
          {kitchen.distance_km != null && <Row gap={3}><Icon name="pin" size={14} color={colors.muted} /><Text variant="caption" color={colors.muted}>{kitchen.distance_km} {dict.kitchen.km}</Text></Row>}
          {verified && <Row gap={3}><Icon name="shield" size={14} color={colors.olive600} /><Text variant="caption" color={colors.olive700}>{dict.order.verified}</Text></Row>}
        </Row>
      </View>
    </Card>
  );
}

export function DishRow({ dish, onPress }: { dish: Dish; onPress?: () => void }) {
  const { dict } = useSession();

  return (
    <Card style={{ flexDirection: "row", gap: space.md, padding: space.md, opacity: dish.is_sold_out ? 0.6 : 1 }} onPress={dish.is_sold_out ? undefined : onPress ?? (() => router.push(`/(customer)/dish/${dish.id}`))}>
      <View style={{ flex: 1, gap: 4 }}>
        <Text variant="h3" numberOfLines={2}>{dish.is_main ? "⭐ " : ""}{dish.name}</Text>
        {dish.kitchen && <Text variant="caption" color={colors.muted}>{dish.kitchen.name}</Text>}
        <Text variant="caption" color={colors.muted}>{dict.dish.serves} {dish.serves}{dish.portion_size ? ` · ${dish.portion_size}` : ""}</Text>
        <Row style={{ flexWrap: "wrap" }}>
          {dish.dietary_tags?.slice(0, 2).map((tag) => <Badge key={tag.slug} label={tag.name} tone="olive" />)}
          {dish.min_notice_hours > 0 && <Badge label={t(dict.dish.notice, { h: dish.min_notice_hours })} tone="info" />}
        </Row>
        <Row>
          <Text variant="h3" color={colors.brand700}>{usd(dish.price.amount)}</Text>
          {dish.compare_at_price && <Text variant="small" color={colors.muted} style={{ textDecorationLine: "line-through" }}>{usd(dish.compare_at_price.amount)}</Text>}
          {dish.is_sold_out ? <Badge label={dict.dish.soldOut} tone="danger" /> : dish.portions_left != null && dish.portions_left <= 5 && <Badge label={`${dish.portions_left} ${dict.dish.left}`} tone="saffron" />}
        </Row>
      </View>
      <FoodImage uri={dish.photo} name={dish.name} seed={dish.id} size={96} />
    </Card>
  );
}
