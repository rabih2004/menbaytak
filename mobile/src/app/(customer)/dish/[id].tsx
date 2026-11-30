import * as Haptics from "expo-haptics";
import { router, useLocalSearchParams } from "expo-router";
import { useEffect, useMemo, useState } from "react";
import { Alert, Pressable, ScrollView, View } from "react-native";
import { SafeAreaView } from "react-native-safe-area-context";
import { Icon } from "@/components/icon";
import { Badge, Button, Field, FoodImage, Loading, Row, Stepper, Text } from "@/components/ui";
import { t } from "@/i18n";
import { api } from "@/lib/api";
import { usd } from "@/lib/format";
import { useSession } from "@/lib/session";
import { colors, radius, space } from "@/lib/theme";
import type { Dish } from "@/lib/types";

/** Dish sheet: options & add-ons, notes, quantity → cart (one kitchen per cart). */
export default function DishScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { dict, addToCart } = useSession();
  const [dish, setDish] = useState<Dish | null>(null);
  const [picked, setPicked] = useState<Record<number, number[]>>({});
  const [qty, setQty] = useState(1);
  const [notes, setNotes] = useState("");

  useEffect(() => {
    api<{ data: Dish }>(`dishes/${id}`, { auth: false }).then((r) => {
      setDish(r.data);
      setPicked(Object.fromEntries((r.data.options ?? []).filter((o) => o.type === "single" && o.is_required && o.values[0]).map((o) => [o.id, [o.values[0].id]])));
    });
  }, [id]);

  const chosen = useMemo(
    () => (dish?.options ?? []).flatMap((o) => o.values.filter((v) => picked[o.id]?.includes(v.id)).map((v) => ({ id: v.id, name: `${o.name}: ${v.name}`, price: v.price.amount }))),
    [dish, picked],
  );

  if (!dish) return <Loading />;

  const missing = (dish.options ?? []).some((o) => o.is_required && (picked[o.id]?.length ?? 0) < Math.max(1, o.min_select));
  const unit = dish.price.amount + chosen.reduce((s, o) => s + o.price, 0);
  const kitchen = dish.kitchen!;

  const add = (replace = false) => {
    const result = addToCart(kitchen, { dish_id: dish.id, name: dish.name, photo: dish.photo, unit_price: dish.price.amount, options: chosen, quantity: qty, notes }, replace);
    if (result === "other_kitchen") {
      Alert.alert(dict.dish.newCart, dict.dish.otherKitchen, [
        { text: dict.common.cancel, style: "cancel" },
        { text: dict.dish.newCart, onPress: () => add(true) },
      ]);
      return;
    }
    Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
    router.back();
  };

  const toggle = (optionId: number, valueId: number, single: boolean, max: number) =>
    setPicked((p) => {
      const cur = p[optionId] ?? [];
      if (single) return { ...p, [optionId]: [valueId] };
      if (cur.includes(valueId)) return { ...p, [optionId]: cur.filter((v) => v !== valueId) };
      return cur.length >= max ? p : { ...p, [optionId]: [...cur, valueId] };
    });

  return (
    <View style={{ flex: 1, backgroundColor: colors.white }}>
      <ScrollView contentContainerStyle={{ paddingBottom: 140 }}>
        <FoodImage uri={dish.photos[0]?.url ?? dish.photo} name={dish.name} seed={dish.id} style={{ height: 260, borderRadius: 0 }} />
        <View style={{ padding: space.lg, gap: space.md }}>
          <Text variant="caption" color={colors.muted}>{kitchen.name}</Text>
          <Text variant="title">{dish.name}</Text>
          <Text variant="h2" color={colors.brand700}>{usd(dish.price.amount)}</Text>
          {dish.description && <Text color={colors.muted}>{dish.description}</Text>}
          <Row style={{ flexWrap: "wrap" }}>
            <Badge label={`${dict.dish.serves} ${dish.serves}`} />
            {dish.portion_size && <Badge label={dish.portion_size} />}
            {dish.allergens?.length ? dish.allergens.map((a) => <Badge key={a.slug} label={`⚠ ${a.name}`} tone="saffron" />) : <Badge label={dict.dish.noAllergens} />}
            {dish.dietary_tags?.map((tg) => <Badge key={tg.slug} label={tg.name} tone="olive" />)}
            {dish.min_notice_hours > 0 && <Badge label={t(dict.dish.notice, { h: dish.min_notice_hours })} tone="info" />}
          </Row>

          {(dish.options ?? []).map((o) => (
            <View key={o.id} style={{ gap: space.sm, marginTop: space.sm }}>
              <Row style={{ justifyContent: "space-between" }}>
                <Text variant="h3">{o.name}</Text>
                <Text variant="caption" color={colors.muted}>{o.is_required ? dict.dish.required : o.type === "multiple" ? t(dict.dish.chooseUpTo, { n: o.max_select }) : ""}</Text>
              </Row>
              {o.values.map((v) => {
                const on = picked[o.id]?.includes(v.id) ?? false;
                return (
                  <Pressable
                    key={v.id}
                    onPress={() => toggle(o.id, v.id, o.type === "single", o.max_select)}
                    style={{ flexDirection: "row", alignItems: "center", gap: 12, padding: 14, borderRadius: radius.md, borderWidth: 1, borderColor: on ? colors.brand300 : colors.line, backgroundColor: on ? colors.brand50 : colors.white }}
                    accessibilityRole={o.type === "single" ? "radio" : "checkbox"}
                    accessibilityState={{ checked: on }}
                  >
                    <View style={{ width: 20, height: 20, borderRadius: o.type === "single" ? 10 : 6, borderWidth: 2, borderColor: on ? colors.brand600 : colors.line, backgroundColor: on ? colors.brand600 : "transparent", alignItems: "center", justifyContent: "center" }}>
                      {on && <Icon name="check" size={12} color={colors.white} strokeWidth={3} />}
                    </View>
                    <Text style={{ flex: 1 }}>{v.name}</Text>
                    {v.price.amount > 0 && <Text variant="label" color={colors.muted}>+{usd(v.price.amount)}</Text>}
                  </Pressable>
                );
              })}
            </View>
          ))}

          <Field label={dict.dish.notes} value={notes} onChangeText={(v) => setNotes(v.slice(0, 255))} placeholder={dict.dish.notesPlaceholder} multiline />
        </View>
      </ScrollView>

      <SafeAreaView edges={["bottom"]} style={{ position: "absolute", bottom: 0, start: 0, end: 0, padding: space.lg, backgroundColor: colors.white, borderTopWidth: 1, borderTopColor: colors.line }}>
        {dish.is_sold_out ? (
          <Badge label={dict.dish.soldOut} tone="danger" />
        ) : (
          <Row gap={space.md}>
            <Stepper value={qty} onChange={(v) => setQty(Math.max(1, v))} min={1} max={dish.portions_left ?? 50} />
            <Button style={{ flex: 1 }} size="lg" title={`${dict.dish.add} · ${usd(unit * qty)}`} disabled={missing} onPress={() => add()} />
          </Row>
        )}
      </SafeAreaView>
    </View>
  );
}
