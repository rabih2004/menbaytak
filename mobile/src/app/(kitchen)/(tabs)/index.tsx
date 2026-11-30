import * as Haptics from "expo-haptics";
import { useCallback, useEffect, useRef, useState } from "react";
import { Alert, AppState, RefreshControl, ScrollView, View } from "react-native";
import { SafeAreaView } from "react-native-safe-area-context";
import { NoKitchen } from "@/components/no-kitchen";
import { Badge, Button, Card, Chip, Field, Loading, Row, Sheet, Text } from "@/components/ui";
import { t } from "@/i18n";
import { api, ApiError } from "@/lib/api";
import { echo } from "@/lib/echo";
import { time, usd } from "@/lib/format";
import { useSession } from "@/lib/session";
import { colors, space } from "@/lib/theme";
import type { Order } from "@/lib/types";
import { useMyKitchen } from "@/lib/use-kitchen";

type Board = { new: Order[]; preparing: Order[]; ready: Order[]; out: Order[] };
const PREP = [15, 30, 45, 60, 90];

/** Live order board. New orders also arrive as loud push notifications (channel "new_orders"). */
export default function BoardScreen() {
  const { dict, locale } = useSession();
  const { kitchen, missing, reload } = useMyKitchen();
  const [board, setBoard] = useState<Board | null>(null);
  const [paused, setPaused] = useState(false);
  const [tab, setTab] = useState<keyof Board>("new");
  const [accepting, setAccepting] = useState<Order | null>(null);
  const [rejecting, setRejecting] = useState<Order | null>(null);
  const [handing, setHanding] = useState<Order | null>(null);
  const [input, setInput] = useState("");
  const [now, setNow] = useState(() => Date.now());
  const known = useRef<Set<number>>(new Set());

  const load = useCallback(async () => {
    const r = await api<{ data: Board; is_paused: boolean }>("kitchen/orders/board");
    const fresh = r.data.new.filter((o) => !known.current.has(o.id));
    if (known.current.size && fresh.length) Haptics.notificationAsync(Haptics.NotificationFeedbackType.Warning);
    r.data.new.forEach((o) => known.current.add(o.id));
    setBoard(r.data);
    setPaused(r.is_paused);
  }, []);

  useEffect(() => {
    if (!kitchen) return;
    // eslint-disable-next-line react-hooks/set-state-in-effect -- async fetch; state is set after the response
    load();
    const poll = setInterval(load, 15000);
    const clock = setInterval(() => setNow(Date.now()), 1000);
    const channel = echo()?.private(`kitchen.${kitchen.id}`);
    channel?.listen(".order.status", () => load());
    const sub = AppState.addEventListener("change", (s) => s === "active" && load());
    return () => {
      clearInterval(poll);
      clearInterval(clock);
      sub.remove();
      echo()?.leave(`kitchen.${kitchen.id}`);
    };
  }, [kitchen, load]);

  if (missing) return <NoKitchen />;
  if (!kitchen || !board) return <Loading />;

  const act = async (fn: () => Promise<unknown>) => {
    try {
      await fn();
      await load();
    } catch (e) {
      Alert.alert(e instanceof ApiError ? e.first : dict.common.error);
    }
  };

  const tabs: { key: keyof Board; label: string }[] = [
    { key: "new", label: dict.dashboard.newOrders },
    { key: "preparing", label: dict.dashboard.preparing },
    { key: "ready", label: dict.dashboard.ready },
    { key: "out", label: dict.dashboard.out },
  ];

  return (
    <SafeAreaView edges={["top"]} style={{ flex: 1, backgroundColor: colors.cream }}>
      <View style={{ padding: space.lg, gap: space.md }}>
        <Row style={{ justifyContent: "space-between" }}>
          <Text variant="h2" style={{ flex: 1 }} numberOfLines={1}>{kitchen.name}</Text>
          <Button
            size="sm"
            variant={paused ? "olive" : "secondary"}
            icon={paused ? "play" : "pause"}
            title={paused ? dict.dashboard.resume : dict.dashboard.pause}
            onPress={() => act(async () => { await api("kitchen/pause", { body: { paused: !paused } }); await reload(); })}
          />
        </Row>
        <Badge label={paused ? dict.app.kitchenApp.paused : dict.app.kitchenApp.open} tone={paused ? "danger" : "olive"} />
        <Row>
          {tabs.map((tb) => <Chip key={tb.key} label={`${tb.label} ${board[tb.key].length || ""}`} active={tab === tb.key} onPress={() => setTab(tb.key)} tone={tb.key === "new" && board.new.length ? "brand" : "ink"} />)}
        </Row>
      </View>

      <ScrollView contentContainerStyle={{ padding: space.lg, paddingTop: 0, gap: space.md, paddingBottom: 100 }} refreshControl={<RefreshControl refreshing={false} onRefresh={load} />}>
        {board[tab].length === 0 && <Text color={colors.muted} style={{ textAlign: "center", padding: 32 }}>{dict.dashboard.emptyColumn}</Text>}
        {board[tab].map((o) => {
          const deadline = o.accept_deadline_at ? Math.max(0, Math.round((new Date(o.accept_deadline_at).getTime() - now) / 1000)) : null;
          return (
            <Card key={o.id} style={tab === "new" ? { borderWidth: 2, borderColor: colors.brand300 } : undefined}>
              <Row style={{ justifyContent: "space-between" }}>
                <View>
                  <Text variant="h3" style={{ writingDirection: "ltr" }}>#{o.number}</Text>
                  <Text variant="caption" color={colors.muted}>{o.customer?.name} · {time(o.created_at, locale)}</Text>
                </View>
                <View style={{ alignItems: "flex-end" }}>
                  <Text variant="h3">{usd(o.total.amount)}</Text>
                  <Text variant="caption" color={colors.muted}>{o.payment_method.toUpperCase()}</Text>
                </View>
              </Row>
              <Row style={{ flexWrap: "wrap" }}>
                <Badge label={o.fulfilment === "pickup" ? dict.cart.pickup : dict.cart.delivery} tone={o.fulfilment === "pickup" ? "info" : "brand"} />
                {o.status === "placed" && deadline !== null && <Badge label={`${dict.dashboard.acceptBy} ${Math.floor(deadline / 60)}:${String(deadline % 60).padStart(2, "0")}`} tone={deadline < 60 ? "danger" : "gray"} />}
                {o.estimated_ready_at && o.status !== "placed" && <Badge label={`⏱ ${time(o.estimated_ready_at, locale)}`} />}
              </Row>
              {o.items?.map((i) => (
                <View key={i.id}>
                  <Text variant="small"><Text variant="label">{i.quantity}×</Text> {i.name}</Text>
                  {i.options.length > 0 && <Text variant="caption" color={colors.muted}>   {i.options.map((op) => op.value).join(", ")}</Text>}
                  {i.notes && <Text variant="caption" color={colors.brand700}>   “{i.notes}”</Text>}
                </View>
              ))}
              {o.notes && <Text variant="small" style={{ backgroundColor: colors.saffron100, padding: 8, borderRadius: 10 }}>{dict.dashboard.notes}: {o.notes}</Text>}

              {tab === "new" && (
                <Row>
                  <Button style={{ flex: 1 }} title={dict.dashboard.accept} onPress={() => setAccepting(o)} />
                  <Button variant="secondary" title={dict.dashboard.reject} onPress={() => { setInput(""); setRejecting(o); }} />
                </Row>
              )}
              {tab === "preparing" && <Button variant="olive" icon="check" title={dict.dashboard.markReady} onPress={() => act(() => api(`kitchen/orders/${o.id}/ready`, { method: "POST" }))} />}
              {tab === "ready" && (o.delivery_by === "platform" ? (
                <View style={{ backgroundColor: colors.sand, borderRadius: 14, padding: 12, alignItems: "center" }}>
                  <Text variant="caption" color={colors.muted}>{dict.dashboard.orderCode}</Text>
                  <Text style={{ fontSize: 30, letterSpacing: 6, fontWeight: "700", writingDirection: "ltr" }}>{o.pickup_code}</Text>
                  {o.driver && <Text variant="caption" color={colors.olive700}>{dict.dashboard.driverComing} · {o.driver.first_name}</Text>}
                </View>
              ) : (
                <Button title={dict.dashboard.handOver} onPress={() => { setInput(""); setHanding(o); }} />
              ))}
            </Card>
          );
        })}
      </ScrollView>

      <Sheet visible={!!accepting} onClose={() => setAccepting(null)} title={dict.dashboard.prepTime}>
        <Row style={{ flexWrap: "wrap" }}>
          {PREP.map((m) => (
            <Button key={m} variant="secondary" title={t(dict.dashboard.minutes, { n: m })} onPress={() => {
              const o = accepting!;
              setAccepting(null);
              act(() => api(`kitchen/orders/${o.id}/accept`, { body: { prep_minutes: m } }));
            }} />
          ))}
        </Row>
      </Sheet>

      <Sheet visible={!!rejecting} onClose={() => setRejecting(null)} title={dict.dashboard.reject}>
        <Field label={dict.dashboard.rejectReason} value={input} onChangeText={setInput} multiline />
        <Button variant="danger" title={dict.dashboard.reject} disabled={input.trim().length < 3} onPress={() => {
          const o = rejecting!;
          setRejecting(null);
          act(() => api(`kitchen/orders/${o.id}/reject`, { body: { reason: input.trim() } }));
        }} />
      </Sheet>

      <Sheet visible={!!handing} onClose={() => setHanding(null)} title={dict.dashboard.handOver}>
        <Field label={dict.dashboard.customerCode} value={input} onChangeText={(v) => setInput(v.replace(/\D/g, ""))} keyboardType="number-pad" maxLength={6} style={{ fontSize: 24, textAlign: "center", letterSpacing: 8 }} />
        <Button title={dict.dashboard.handOver} disabled={input.length < 4} onPress={() => {
          const o = handing!;
          setHanding(null);
          act(() => api(`kitchen/orders/${o.id}/complete`, { body: { code: input } }));
        }} />
      </Sheet>
    </SafeAreaView>
  );
}
