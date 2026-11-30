import { router, useLocalSearchParams } from "expo-router";
import { useCallback, useEffect, useState } from "react";
import { Pressable, View } from "react-native";
import { Icon } from "@/components/icon";
import { AppMap, type Pin } from "@/components/map";
import { Badge, Button, Card, Chip, ErrorText, Field, FoodImage, Loading, Row, Screen, Sheet, Text } from "@/components/ui";
import { api, ApiError } from "@/lib/api";
import { echo } from "@/lib/echo";
import { lbp, time, usd } from "@/lib/format";
import { useSession } from "@/lib/session";
import { colors, radius, space } from "@/lib/theme";
import type { Order } from "@/lib/types";

const STEPS = ["placed", "preparing", "ready", "on_the_way", "delivered"];
const indexOf = (s: string) => ({ scheduled: 0, placed: 0, accepted: 1, preparing: 1, ready: 2, picked_up: 3, on_the_way: 3, delivered: 4 })[s] ?? -1;

export default function OrderScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { dict, locale } = useSession();
  const [order, setOrder] = useState<Order | null>(null);
  const [driverPos, setDriverPos] = useState<{ lat: number; lng: number } | null>(null);
  const [eta, setEta] = useState<number | null>(null);
  const [sheet, setSheet] = useState<"cancel" | "rate" | "help" | null>(null);

  const load = useCallback(
    () =>
      api<{ data: Order }>(`orders/${id}`)
        .then((r) => (r.data.status === "pending_payment" ? api<{ data: Order }>(`orders/${id}/payment/check`, { method: "POST" }) : r))
        .then((r) => setOrder(r.data))
        .catch(() => router.back()),
    [id],
  );

  useEffect(() => {
    load();
    const poll = setInterval(load, 20000);
    const channel = echo()?.private(`order.${id}`);
    channel?.listen(".order.status", () => load());
    channel?.listen(".driver.location", (e: { lat: number; lng: number; eta_minutes: number | null }) => {
      setDriverPos({ lat: e.lat, lng: e.lng });
      setEta(e.eta_minutes);
    });
    return () => {
      clearInterval(poll);
      echo()?.leave(`order.${id}`);
    };
  }, [id, load]);

  if (!order) return <Loading />;

  const failed = ["rejected", "cancelled", "failed"].includes(order.status);
  const done = order.status === "delivered";
  const current = indexOf(order.status);
  const driver = order.driver ? { ...order.driver, ...(driverPos ?? {}) } : null;

  const pins: Pin[] = [];
  if (order.kitchen?.lat) pins.push({ id: "k", lat: order.kitchen.lat, lng: order.kitchen.lng, kind: "kitchen", title: order.kitchen.name });
  if (order.address?.lat) pins.push({ id: "h", lat: Number(order.address.lat), lng: Number(order.address.lng), kind: "home" });
  if (driver?.lat && driver.lng) pins.push({ id: "d", lat: driver.lat, lng: driver.lng, kind: "driver", title: driver.first_name });

  return (
    <Screen>
      <Row>
        <Pressable onPress={() => router.back()} hitSlop={12}><Icon name="back" flip /></Pressable>
        <Text variant="caption" color={colors.muted}>#{order.number}</Text>
      </Row>

      <Card>
        <Text variant="title">{order.status_label}</Text>
        {!failed && !done && (
          <Text color={colors.muted}>
            {["on_the_way", "picked_up"].includes(order.status)
              ? `${dict.order.eta} ${eta ? `${eta} ${dict.common.min}` : time(order.estimated_delivery_at, locale)}`
              : order.estimated_ready_at ? `${dict.order.readyAt} ${time(order.estimated_ready_at, locale)}` : ""}
          </Text>
        )}
        {failed && order.cancel_reason && <Text color={colors.danger}>{order.cancel_reason}</Text>}
        {!failed && (
          <Row gap={4} style={{ marginTop: space.md }}>
            {(order.fulfilment === "pickup" ? STEPS.filter((s) => s !== "on_the_way") : STEPS).map((s, i) => (
              <View key={s} style={{ flex: 1, height: 6, borderRadius: 3, backgroundColor: i <= (done ? 99 : current) ? colors.brand600 : colors.sand }} />
            ))}
          </Row>
        )}
      </Card>

      {!failed && !done && (
        <View style={{ backgroundColor: colors.ink, borderRadius: radius.lg, padding: space.xl, gap: 6 }}>
          <Text variant="label" color="rgba(255,255,255,.7)">{order.fulfilment === "pickup" ? dict.order.pickupCode : dict.order.pin}</Text>
          <Text style={{ fontSize: 40, lineHeight: 48, letterSpacing: 10, color: colors.white, fontWeight: "700", writingDirection: "ltr" }}>
            {order.fulfilment === "pickup" ? order.pickup_code : order.delivery_pin}
          </Text>
          <Text variant="small" color="rgba(255,255,255,.7)">{order.fulfilment === "pickup" ? dict.order.pickupHint : dict.order.pinHint}</Text>
        </View>
      )}

      {order.fulfilment === "delivery" && !failed && !done && pins.length > 0 && (
        <AppMap pins={pins} route={pins.filter((p) => p.kind !== "driver").map((p) => ({ lat: p.lat, lng: p.lng }))} style={{ height: 260 }} />
      )}

      {driver && !failed && (
        <Card style={{ flexDirection: "row", alignItems: "center", gap: space.md }}>
          <FoodImage uri={driver.photo} name={driver.first_name} seed={`d${driver.id}`} size={52} style={{ borderRadius: 26 }} />
          <View style={{ flex: 1, gap: 2 }}>
            <Text variant="caption" color={colors.muted}>{dict.order.driver}</Text>
            <Row><Text variant="h3">{driver.first_name}</Text>{driver.is_verified && <Badge label={dict.order.verified} tone="olive" />}</Row>
            {driver.vehicle && <Text variant="caption" color={colors.muted}>{[driver.vehicle.color, driver.vehicle.type, driver.vehicle.plate].filter(Boolean).join(" · ")}</Text>}
          </View>
        </Card>
      )}

      <Card>
        <Row>
          <FoodImage uri={order.kitchen?.logo} name={order.kitchen?.name ?? ""} seed={order.kitchen?.slug ?? order.id} size={44} />
          <Text variant="h3" style={{ flex: 1 }}>{order.kitchen?.name}</Text>
        </Row>
        {order.items?.map((i) => (
          <Row key={i.id} style={{ justifyContent: "space-between" }}>
            <Text variant="small" style={{ flex: 1 }}>{i.quantity}× {i.name}</Text>
            <Text variant="label">{usd(i.line_total.amount)}</Text>
          </Row>
        ))}
        <Row style={{ justifyContent: "space-between", borderTopWidth: 1, borderTopColor: colors.line, paddingTop: space.sm }}>
          <Text variant="h3">{dict.cart.total}</Text>
          <Text variant="h3">{usd(order.total.amount)}</Text>
        </Row>
        {order.total_lbp && <Text variant="caption" color={colors.muted}>≈ {lbp(order.total_lbp, locale)}</Text>}
      </Card>

      {order.can_cancel && <Button variant="secondary" title={dict.order.cancel} onPress={() => setSheet("cancel")} />}
      {order.can_review && <Button title={dict.order.rate} icon="star" onPress={() => setSheet("rate")} />}
      <Button variant="ghost" icon="info" title={dict.order.help} onPress={() => setSheet("help")} />

      <CancelSheet visible={sheet === "cancel"} onClose={() => setSheet(null)} order={order} onDone={() => { setSheet(null); load(); }} />
      <RateSheet visible={sheet === "rate"} onClose={() => setSheet(null)} order={order} onDone={() => { setSheet(null); load(); }} />
      <HelpSheet visible={sheet === "help"} onClose={() => setSheet(null)} order={order} />
    </Screen>
  );
}

function CancelSheet({ visible, onClose, order, onDone }: { visible: boolean; onClose: () => void; order: Order; onDone: () => void }) {
  const { dict } = useSession();
  const [reason, setReason] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  return (
    <Sheet visible={visible} onClose={onClose} title={dict.order.cancel}>
      <Field label={dict.order.cancelReason} value={reason} onChangeText={setReason} multiline />
      <ErrorText message={error} />
      <Button variant="danger" title={dict.order.cancelConfirm} disabled={!reason.trim()} loading={busy} onPress={async () => {
        setBusy(true);
        try { await api(`orders/${order.id}/cancel`, { body: { reason } }); onDone(); }
        catch (e) { setError(e instanceof ApiError ? e.first : dict.common.error); }
        finally { setBusy(false); }
      }} />
    </Sheet>
  );
}

function Stars({ label, value, onChange }: { label: string; value: number; onChange: (v: number) => void }) {
  return (
    <Row style={{ justifyContent: "space-between" }}>
      <Text variant="label" style={{ flex: 1 }}>{label}</Text>
      <Row gap={2} style={{ direction: "ltr" }}>
        {[1, 2, 3, 4, 5].map((n) => (
          <Pressable key={n} onPress={() => onChange(n)} hitSlop={4} accessibilityLabel={`${n}`}>
            <Icon name="star" size={26} color={n <= value ? colors.saffron400 : colors.line} />
          </Pressable>
        ))}
      </Row>
    </Row>
  );
}

function RateSheet({ visible, onClose, order, onDone }: { visible: boolean; onClose: () => void; order: Order; onDone: () => void }) {
  const { dict } = useSession();
  const [k, setK] = useState({ rating: 5, taste: 5, portion: 5, packaging: 5, comment: "" });
  const [d, setD] = useState({ rating: 5, on_time: 5, politeness: 5 });
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  return (
    <Sheet visible={visible} onClose={onClose} title={dict.order.rate}>
      <Text variant="h3">{dict.order.rateKitchen}</Text>
      <Stars label={order.kitchen?.name ?? ""} value={k.rating} onChange={(v) => setK({ ...k, rating: v })} />
      <Stars label={dict.order.taste} value={k.taste} onChange={(v) => setK({ ...k, taste: v })} />
      <Stars label={dict.order.portionSize} value={k.portion} onChange={(v) => setK({ ...k, portion: v })} />
      <Stars label={dict.order.packaging} value={k.packaging} onChange={(v) => setK({ ...k, packaging: v })} />
      <Field placeholder={dict.order.comment} value={k.comment} onChangeText={(v) => setK({ ...k, comment: v })} multiline />
      {order.driver && (
        <>
          <Text variant="h3">{dict.order.rateDriver}</Text>
          <Stars label={order.driver.first_name} value={d.rating} onChange={(v) => setD({ ...d, rating: v })} />
          <Stars label={dict.order.onTime} value={d.on_time} onChange={(v) => setD({ ...d, on_time: v })} />
          <Stars label={dict.order.politeness} value={d.politeness} onChange={(v) => setD({ ...d, politeness: v })} />
        </>
      )}
      <ErrorText message={error} />
      <Button title={dict.order.submit} loading={busy} onPress={async () => {
        setBusy(true);
        try {
          await api(`orders/${order.id}/reviews`, { body: { kitchen: { ...k, comment: k.comment || undefined }, driver: order.driver ? d : undefined } });
          onDone();
        } catch (e) { setError(e instanceof ApiError ? e.first : dict.common.error); }
        finally { setBusy(false); }
      }} />
    </Sheet>
  );
}

function HelpSheet({ visible, onClose, order }: { visible: boolean; onClose: () => void; order: Order }) {
  const { dict, locale } = useSession();
  const [category, setCategory] = useState("missing_item");
  const [message, setMessage] = useState("");
  const [sent, setSent] = useState(false);
  const [busy, setBusy] = useState(false);
  const cats: [string, string][] = locale === "ar"
    ? [["missing_item", "صنف ناقص"], ["wrong_order", "طلب خاطئ"], ["late", "تأخير"], ["food_safety", "سلامة الغذاء"], ["driver_behaviour", "سلوك السائق"], ["other", "أخرى"]]
    : [["missing_item", "Missing item"], ["wrong_order", "Wrong order"], ["late", "Late"], ["food_safety", "Food safety"], ["driver_behaviour", "Driver"], ["other", "Other"]];

  return (
    <Sheet visible={visible} onClose={onClose} title={dict.order.help}>
      {sent ? (
        <Text>{dict.order.sent}</Text>
      ) : (
        <>
          <Row style={{ flexWrap: "wrap" }}>{cats.map(([v, l]) => <Chip key={v} label={l} active={category === v} onPress={() => setCategory(v)} />)}</Row>
          <Field label={dict.order.problemDetails} value={message} onChangeText={setMessage} multiline />
          <Button title={dict.order.submit} disabled={message.trim().length < 3} loading={busy} onPress={async () => {
            setBusy(true);
            try {
              await api("tickets", { body: { order_id: order.id, category, subject: cats.find((c) => c[0] === category)?.[1], message } });
              setSent(true);
            } finally { setBusy(false); }
          }} />
        </>
      )}
    </Sheet>
  );
}
