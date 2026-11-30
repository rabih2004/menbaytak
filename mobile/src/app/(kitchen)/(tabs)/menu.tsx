import { useFocusEffect } from "expo-router";
import { useCallback, useState } from "react";
import { Alert, Switch, TextInput, View } from "react-native";
import { Card, FoodImage, Loading, Row, Screen, Text } from "@/components/ui";
import { api, ApiError } from "@/lib/api";
import { usd } from "@/lib/format";
import { useSession } from "@/lib/session";
import { colors, fonts, radius } from "@/lib/theme";
import type { Dish } from "@/lib/types";

type EditableDish = Dish & { edit?: { is_available: boolean; is_sold_out: boolean } };

/** Quick menu edits from the phone: available, sold out today, portions left. Full editing lives on the web dashboard. */
export default function MenuScreen() {
  const { dict } = useSession();
  const [dishes, setDishes] = useState<EditableDish[] | null>(null);

  const load = useCallback(() => api<{ data: EditableDish[] }>("kitchen/dishes").then((r) => setDishes(r.data)), []);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  const patch = async (dish: EditableDish, body: Record<string, unknown>) => {
    try {
      await api(`kitchen/dishes/${dish.id}`, { method: "PATCH", body });
      load();
    } catch (e) {
      Alert.alert(e instanceof ApiError ? e.first : dict.common.error);
    }
  };

  if (!dishes) return <Loading />;

  return (
    <Screen>
      <Text variant="title">{dict.dashboard.menu}</Text>
      {dishes.map((d) => (
        <Card key={d.id} style={{ flexDirection: "row", gap: 12, opacity: d.edit?.is_available === false ? 0.6 : 1 }}>
          <FoodImage uri={d.photo} name={d.name} seed={d.id} size={64} />
          <View style={{ flex: 1, gap: 6 }}>
            <Text variant="h3" numberOfLines={1}>{d.name}</Text>
            <Text variant="label" color={colors.brand700}>{usd(d.price.amount)}</Text>
            <Row style={{ justifyContent: "space-between" }}>
              <Text variant="small">{dict.dashboard.available}</Text>
              <Switch value={d.edit?.is_available ?? true} onValueChange={(v) => patch(d, { is_available: v })} trackColor={{ true: colors.olive600 }} />
            </Row>
            <Row style={{ justifyContent: "space-between" }}>
              <Text variant="small" color={colors.danger}>{dict.dashboard.soldOut}</Text>
              <Switch value={d.edit?.is_sold_out ?? false} onValueChange={(v) => patch(d, { is_sold_out: v })} trackColor={{ true: colors.danger }} />
            </Row>
            <Row style={{ justifyContent: "space-between" }}>
              <Text variant="small">{dict.dashboard.portionsToday}</Text>
              <TextInput
                defaultValue={d.portions_left != null ? String(d.portions_left) : ""}
                placeholder="∞"
                keyboardType="number-pad"
                onEndEditing={(e) => patch(d, { portions_today: e.nativeEvent.text === "" ? null : Number(e.nativeEvent.text) })}
                style={{ width: 70, borderWidth: 1, borderColor: colors.line, borderRadius: radius.sm, paddingVertical: 4, textAlign: "center", fontFamily: fonts.semibold }}
              />
            </Row>
          </View>
        </Card>
      ))}
    </Screen>
  );
}
