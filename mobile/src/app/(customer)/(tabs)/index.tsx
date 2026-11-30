import { router } from "expo-router";
import { useCallback, useEffect, useState } from "react";
import { FlatList, Pressable, RefreshControl, ScrollView, View } from "react-native";
import { SafeAreaView } from "react-native-safe-area-context";
import { DishRow, KitchenCard } from "@/components/cards";
import { Icon } from "@/components/icon";
import { Button, Card, Empty, Loading, Row, Sheet, Text } from "@/components/ui";
import { api } from "@/lib/api";
import { currentPosition } from "@/lib/location-task";
import { useSession } from "@/lib/session";
import { colors, radius, shadow, space } from "@/lib/theme";
import type { Address, HomeFeed } from "@/lib/types";

const emoji: Record<string, string> = { "main-dishes": "🍲", appetizers: "🥗", desserts: "🍮", pastries: "🥐", mouneh: "🫙", healthy: "🥬", kids: "🧒", ramadan: "🌙" };

export default function Home() {
  const { dict, spot, setSpot, signedIn } = useSession();
  const [feed, setFeed] = useState<HomeFeed | null>(null);
  const [loading, setLoading] = useState(false);
  const [picking, setPicking] = useState(false);
  const [addresses, setAddresses] = useState<Address[]>([]);
  const [locating, setLocating] = useState(false);

  const load = useCallback(async () => {
    if (!spot) return;
    setLoading(true);
    try {
      setFeed((await api<{ data: HomeFeed }>(`home?lat=${spot.lat}&lng=${spot.lng}`, { auth: false })).data);
    } finally {
      setLoading(false);
    }
  }, [spot]);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- async fetch; state is set after the response
    load();
  }, [load]);

  useEffect(() => {
    if (picking && signedIn) api<{ data: Address[] }>("addresses").then((r) => setAddresses(r.data)).catch(() => {});
  }, [picking, signedIn]);

  const useMyLocation = async () => {
    setLocating(true);
    const pos = await currentPosition().catch(() => null);
    setLocating(false);
    if (pos) {
      setSpot({ ...pos, label: "" }); // shown in the current language below
      setPicking(false);
    }
  };

  return (
    <SafeAreaView edges={["top"]} style={{ flex: 1, backgroundColor: colors.cream }}>
      <ScrollView contentContainerStyle={{ paddingBottom: 100 }} refreshControl={<RefreshControl refreshing={loading} onRefresh={load} tintColor={colors.brand600} />}>
        {/* Header / delivery spot */}
        <View style={{ backgroundColor: colors.brand50, paddingHorizontal: space.lg, paddingTop: space.lg, paddingBottom: space.xxl + 12, gap: space.sm }}>
          <Text variant="title">{dict.brand.name}</Text>
          <Text color={colors.muted}>{dict.brand.tagline}</Text>
        </View>

        <Pressable onPress={() => setPicking(true)} style={{ marginHorizontal: space.lg, marginTop: -space.xxl, backgroundColor: colors.white, borderRadius: radius.lg, padding: space.lg, ...shadow.card }}>
          <Row>
            <View style={{ width: 44, height: 44, borderRadius: 14, backgroundColor: colors.brand50, alignItems: "center", justifyContent: "center" }}>
              <Icon name="pin" color={colors.brand600} />
            </View>
            <View style={{ flex: 1 }}>
              <Text variant="caption" color={colors.muted}>{dict.home.setAddress}</Text>
              <Text variant="h3" numberOfLines={1}>{spot ? (spot.label && spot.label !== dict.home.useLocation ? spot.label : dict.home.pinnedLocation) : dict.home.pickOnMap}</Text>
            </View>
            <Icon name="chevron" color={colors.muted} flip />
          </Row>
        </Pressable>

        {!spot && (
          <View style={{ padding: space.lg, gap: space.md }}>
            <Button title={dict.home.useLocation} icon="locate" onPress={useMyLocation} loading={locating} size="lg" />
            {[dict.home.trust1, dict.home.trust2, dict.home.trust3].map((txt, i) => (
              <Card key={i} style={{ flexDirection: "row", alignItems: "center", gap: space.md }}>
                <Icon name={(["shield", "leaf", "check"] as const)[i]} color={colors.olive600} />
                <Text variant="label" style={{ flex: 1 }}>{txt}</Text>
              </Card>
            ))}
          </View>
        )}

        {spot && !feed && loading && <Loading />}

        {feed && !feed.is_serviceable && <Empty icon="globe" title={dict.home.notServiceable} />}

        {feed && feed.is_serviceable && (
          <View style={{ gap: space.xl, paddingTop: space.xl }}>
            <FlatList
              horizontal
              data={feed.categories}
              keyExtractor={(c) => String(c.id)}
              showsHorizontalScrollIndicator={false}
              contentContainerStyle={{ gap: space.md, paddingHorizontal: space.lg }}
              renderItem={({ item }) => (
                <Pressable onPress={() => router.push({ pathname: "/(customer)/(tabs)/search", params: { category: item.slug } })} style={{ alignItems: "center", gap: 6, width: 76 }}>
                  <View style={{ width: 64, height: 64, borderRadius: 22, backgroundColor: colors.white, alignItems: "center", justifyContent: "center", ...shadow.card }}>
                    <Text style={{ fontSize: 28, lineHeight: 36 }}>{emoji[item.slug] ?? "🍽️"}</Text>
                  </View>
                  <Text variant="caption" numberOfLines={1} style={{ textAlign: "center" }}>{item.name}</Text>
                </Pressable>
              )}
            />

            {feed.dish_of_the_day && (
              <View style={{ paddingHorizontal: space.lg, gap: space.sm }}>
                <Text variant="h2">☀️ {dict.home.dishOfDay}</Text>
                <DishRow dish={feed.dish_of_the_day} />
              </View>
            )}

            {feed.featured.length > 0 && (
              <Section title={dict.home.featured}>
                <FlatList horizontal data={feed.featured} keyExtractor={(k) => String(k.id)} showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: space.md, paddingHorizontal: space.lg, paddingBottom: 8 }} renderItem={({ item }) => <KitchenCard kitchen={item} wide />} />
              </Section>
            )}

            <Section title={dict.home.nearby} padded>
              {feed.nearby.length === 0 ? <Empty icon="store" title={dict.home.noKitchens} /> : feed.nearby.map((k) => <KitchenCard key={k.id} kitchen={k} />)}
            </Section>
          </View>
        )}
      </ScrollView>

      <Sheet visible={picking} onClose={() => setPicking(false)} title={dict.home.setAddress}>
        <Button title={dict.home.useLocation} icon="locate" onPress={useMyLocation} loading={locating} />
        {addresses.map((a) => (
          <Card key={a.id} onPress={() => { setSpot({ lat: a.lat, lng: a.lng, label: [a.label, a.area].filter(Boolean).join(" · "), addressId: a.id }); setPicking(false); }}>
            <Row>
              <Icon name="pin" color={colors.brand600} />
              <View style={{ flex: 1 }}>
                <Text variant="h3">{a.label}</Text>
                <Text variant="small" color={colors.muted} numberOfLines={1}>{[a.area, a.building, a.landmark].filter(Boolean).join(" · ")}</Text>
              </View>
            </Row>
          </Card>
        ))}
        {signedIn && <Button variant="secondary" title={dict.cart.addAddress} icon="plus" onPress={() => { setPicking(false); router.push("/(customer)/address"); }} />}
      </Sheet>
    </SafeAreaView>
  );
}

function Section({ title, children, padded }: { title: string; children: React.ReactNode; padded?: boolean }) {
  return (
    <View style={{ gap: space.md }}>
      <Text variant="h2" style={{ paddingHorizontal: space.lg }}>{title}</Text>
      <View style={padded ? { paddingHorizontal: space.lg, gap: space.md } : undefined}>{children}</View>
    </View>
  );
}
