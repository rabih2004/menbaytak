import { useLocalSearchParams } from "expo-router";
import { useEffect, useState } from "react";
import { FlatList, View } from "react-native";
import { DishRow, KitchenCard } from "@/components/cards";
import { Chip, Empty, Field, Loading, Screen, Text } from "@/components/ui";
import { api } from "@/lib/api";
import { useSession } from "@/lib/session";
import { space } from "@/lib/theme";
import type { DishCard, KitchenCard as Kitchen, Meta, Paginated } from "@/lib/types";

/** Search dishes and kitchens near the pinned spot, or browse by category. */
export default function Search() {
  const { dict, spot } = useSession();
  const params = useLocalSearchParams<{ category?: string }>();
  const [q, setQ] = useState("");
  const [category, setCategory] = useState(params.category ?? "");
  const [meta, setMeta] = useState<Meta | null>(null);
  const [kitchens, setKitchens] = useState<Kitchen[]>([]);
  const [dishes, setDishes] = useState<DishCard[]>([]);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    api<{ data: Meta }>("meta", { auth: false }).then((r) => setMeta(r.data));
  }, []);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- follow the category chosen on the home screen
    if (params.category) setCategory(params.category);
  }, [params.category]);

  useEffect(() => {
    if (!spot) return;
    let live = true;
    const timer = setTimeout(async () => {
      setLoading(true);
      try {
        if (q.trim().length >= 2) {
          const r = await api<{ data: { kitchens: Kitchen[]; dishes: DishCard[] } }>(`search?q=${encodeURIComponent(q.trim())}&lat=${spot.lat}&lng=${spot.lng}`, { auth: false });
          if (live) { setKitchens(r.data.kitchens); setDishes(r.data.dishes); }
        } else {
          const qs = new URLSearchParams({ lat: String(spot.lat), lng: String(spot.lng) });
          if (category) qs.set("category", category);
          const r = await api<Paginated<Kitchen>>(`kitchens?${qs}`, { auth: false });
          if (live) { setKitchens(r.data); setDishes([]); }
        }
      } finally {
        if (live) setLoading(false);
      }
    }, 350);
    return () => { live = false; clearTimeout(timer); };
  }, [q, category, spot]);

  if (!spot) return <Screen><Empty icon="pin" title={dict.home.setAddress} /></Screen>;

  return (
    <Screen>
      <Text variant="title">{dict.search.title}</Text>
      <Field value={q} onChangeText={setQ} placeholder={dict.common.search} returnKeyType="search" />
      {q.length < 2 && (
        <FlatList
          horizontal
          showsHorizontalScrollIndicator={false}
          data={[{ slug: "", name: dict.nav.kitchens }, ...(meta?.categories ?? [])]}
          keyExtractor={(c) => c.slug || "all"}
          contentContainerStyle={{ gap: space.sm }}
          renderItem={({ item }) => <Chip label={item.name} active={category === item.slug} onPress={() => setCategory(item.slug)} />}
        />
      )}
      {loading && <Loading />}
      {!loading && kitchens.length + dishes.length === 0 && <Empty icon="search" title={dict.search.noResults} />}
      {dishes.length > 0 && (
        <View style={{ gap: space.md }}>
          <Text variant="h2">{dict.search.dishes}</Text>
          {dishes.map((d) => <DishRow key={d.id} dish={d} />)}
        </View>
      )}
      {kitchens.length > 0 && (
        <View style={{ gap: space.md }}>
          {dishes.length > 0 && <Text variant="h2">{dict.search.kitchens}</Text>}
          {kitchens.map((k) => <KitchenCard key={k.id} kitchen={k} />)}
        </View>
      )}
    </Screen>
  );
}
