import { router } from "expo-router";
import * as WebBrowser from "expo-web-browser";
import { useEffect, useMemo, useState } from "react";
import { ActivityIndicator, Switch, View } from "react-native";
import { Icon } from "@/components/icon";
import { Button, Card, Chip, Empty, ErrorText, Field, FoodImage, Row, Screen, Stepper, Text } from "@/components/ui";
import { api, ApiError } from "@/lib/api";
import { lbp, usd } from "@/lib/format";
import { useSession } from "@/lib/session";
import { colors, space } from "@/lib/theme";
import type { Address, Meta, Order, Quote } from "@/lib/types";

const TIPS = [0, 1, 2, 3];

export default function CartScreen() {
  const { dict, locale, cart, setQuantity, clearCart, signedIn, spot } = useSession();
  const [addresses, setAddresses] = useState<Address[]>([]);
  const [payments, setPayments] = useState<Meta["payment_methods"]>([]);
  const [fulfilment, setFulfilment] = useState<"delivery" | "pickup">("delivery");
  const [addressId, setAddressId] = useState<number | null>(null);
  const [payment, setPayment] = useState("cash");
  const [coupon, setCoupon] = useState("");
  const [applied, setApplied] = useState("");
  const [tip, setTip] = useState(0);
  const [notes, setNotes] = useState("");
  const [leaveAtDoor, setLeaveAtDoor] = useState(false);
  const [quote, setQuote] = useState<Quote | null>(null);
  const [quoteError, setQuoteError] = useState<string | null>(null);
  const [quoting, setQuoting] = useState(false);
  const [placing, setPlacing] = useState(false);

  useEffect(() => {
    api<{ data: Meta }>("meta", { auth: false }).then((r) => setPayments(r.data.payment_methods));
  }, []);

  useEffect(() => {
    if (!signedIn) return;
    api<{ data: Address[] }>("addresses").then((r) => {
      setAddresses(r.data);
      setAddressId((cur) => cur ?? r.data.find((a) => a.id === spot?.addressId)?.id ?? r.data.find((a) => a.is_default)?.id ?? r.data[0]?.id ?? null);
    });
  }, [signedIn, spot?.addressId]);

  const payload = useMemo(
    () =>
      cart.kitchen && {
        kitchen_id: cart.kitchen.id,
        fulfilment,
        address_id: fulfilment === "delivery" ? addressId : null,
        items: cart.items.map((i) => ({ dish_id: i.dish_id, quantity: i.quantity, option_value_ids: i.options.map((o) => o.id), notes: i.notes || undefined })),
        coupon: applied || undefined,
        tip: fulfilment === "delivery" ? tip : 0,
      },
    [cart, fulfilment, addressId, applied, tip],
  );

  useEffect(() => {
    if (!signedIn || !payload || (payload.fulfilment === "delivery" && !payload.address_id)) {
      // eslint-disable-next-line react-hooks/set-state-in-effect -- clear the quote when inputs become incomplete
      setQuote(null);
      return;
    }
    let live = true;
    setQuoting(true);
    const timer = setTimeout(() => {
      api<{ data: Quote }>("orders/quote", { body: payload })
        .then((r) => live && (setQuote(r.data), setQuoteError(null)))
        .catch((e) => live && (setQuote(null), setQuoteError(e instanceof ApiError ? e.first : dict.common.error)))
        .finally(() => live && setQuoting(false));
    }, 300);
    return () => { live = false; clearTimeout(timer); };
  }, [payload, signedIn, dict.common.error]);

  if (!cart.kitchen || !cart.items.length) {
    return <Screen><Empty icon="cart" title={dict.cart.empty} text={dict.cart.emptyHint} action={<Button title={dict.cart.browse} onPress={() => router.push("/(customer)/(tabs)")} />} /></Screen>;
  }

  const place = async () => {
    if (!payload) return;
    setPlacing(true);
    try {
      const r = await api<{ data: Order; payment_url: string | null }>("orders", {
        body: { ...payload, payment_method: payment, notes: notes || undefined, leave_at_door: leaveAtDoor, return_url: "menbaytak://order/__ID__" },
      });
      clearCart();
      // Online payment happens on the provider's page; the order screen confirms on return
      if (r.payment_url) await WebBrowser.openAuthSessionAsync(r.payment_url, `menbaytak://order/${r.data.id}`);
      router.push(`/(customer)/order/${r.data.id}`);
    } catch (e) {
      setQuoteError(e instanceof ApiError ? e.first : dict.common.error);
    } finally {
      setPlacing(false);
    }
  };

  const subtotal = cart.items.reduce((s, i) => s + (i.unit_price + i.options.reduce((o, v) => o + v.price, 0)) * i.quantity, 0);

  return (
    <Screen>
      <Text variant="title">{dict.cart.title}</Text>
      <Card>
        <Text variant="small" color={colors.muted}>{dict.cart.from} <Text variant="label">{cart.kitchen.name}</Text></Text>
        {cart.items.map((item) => (
          <Row key={item.key} gap={space.md} style={{ paddingVertical: space.sm }}>
            <FoodImage uri={item.photo} name={item.name} seed={item.dish_id} size={56} />
            <View style={{ flex: 1 }}>
              <Text variant="h3" numberOfLines={1}>{item.name}</Text>
              {item.options.length > 0 && <Text variant="caption" color={colors.muted} numberOfLines={1}>{item.options.map((o) => o.name).join(" · ")}</Text>}
              <Text variant="label" color={colors.brand700}>{usd((item.unit_price + item.options.reduce((s, o) => s + o.price, 0)) * item.quantity)}</Text>
            </View>
            <Stepper value={item.quantity} onChange={(v) => setQuantity(item.key, v)} />
          </Row>
        ))}
      </Card>

      {!signedIn ? (
        <Card style={{ alignItems: "center" }}>
          <Text variant="h3">{dict.cart.signInToOrder}</Text>
          <Button title={dict.nav.signIn} onPress={() => router.push("/login")} />
        </Card>
      ) : (
        <>
          <Card>
            <Text variant="h3">{dict.cart.fulfilment}</Text>
            <Row>
              <Chip label={dict.cart.delivery} active={fulfilment === "delivery"} onPress={() => setFulfilment("delivery")} />
              <Chip label={dict.cart.pickup} active={fulfilment === "pickup"} onPress={() => setFulfilment("pickup")} />
            </Row>
            {fulfilment === "delivery" && (
              <View style={{ gap: space.sm }}>
                {addresses.map((a) => (
                  <Card key={a.id} onPress={() => setAddressId(a.id)} style={{ borderWidth: 1.5, borderColor: addressId === a.id ? colors.brand500 : colors.line, padding: space.md }}>
                    <Row>
                      <Icon name="pin" color={addressId === a.id ? colors.brand600 : colors.muted} />
                      <View style={{ flex: 1 }}>
                        <Text variant="label">{a.label}</Text>
                        <Text variant="caption" color={colors.muted} numberOfLines={1}>{[a.area, a.building, a.landmark].filter(Boolean).join(" · ")}</Text>
                      </View>
                    </Row>
                  </Card>
                ))}
                <Button variant="ghost" size="sm" icon="plus" title={dict.cart.addAddress} onPress={() => router.push("/(customer)/address")} />
                <Row style={{ justifyContent: "space-between" }}>
                  <Text variant="small" style={{ flex: 1 }}>{dict.cart.leaveAtDoor}</Text>
                  <Switch value={leaveAtDoor} onValueChange={setLeaveAtDoor} trackColor={{ true: colors.brand500 }} />
                </Row>
              </View>
            )}
          </Card>

          <Card>
            <Text variant="h3">{dict.cart.payment}</Text>
            <Row style={{ flexWrap: "wrap" }}>
              {payments.map((p) => <Chip key={p.value} label={p.label} active={payment === p.value} onPress={() => setPayment(p.value)} tone="brand" />)}
            </Row>
            <Row>
              <View style={{ flex: 1 }}><Field placeholder={dict.cart.coupon} value={coupon} onChangeText={(v) => setCoupon(v.toUpperCase())} autoCapitalize="characters" /></View>
              <Button variant="secondary" title={dict.cart.apply} onPress={() => setApplied(coupon.trim())} />
            </Row>
            {fulfilment === "delivery" && (
              <>
                <Text variant="label">{dict.cart.tip}</Text>
                <Row>{TIPS.map((v) => <Chip key={v} label={v ? usd(v) : dict.cart.noTip} active={tip === v} onPress={() => setTip(v)} tone="olive" />)}</Row>
              </>
            )}
            <Field placeholder={dict.cart.notes} value={notes} onChangeText={setNotes} multiline />
          </Card>
        </>
      )}

      <Card>
        <Line label={dict.cart.subtotal} value={usd(quote?.subtotal ?? subtotal)} />
        {!!quote?.discount && <Line label={dict.cart.discount} value={`−${usd(quote.discount)}`} />}
        {fulfilment === "delivery" && <Line label={dict.cart.deliveryFee} value={quote ? usd(quote.delivery_fee) : "—"} />}
        {tip > 0 && fulfilment === "delivery" && <Line label={dict.cart.tip} value={usd(tip)} />}
        <Row style={{ justifyContent: "space-between", borderTopWidth: 1, borderTopColor: colors.line, paddingTop: space.sm }}>
          <Text variant="h3">{dict.cart.total}</Text>
          <Text variant="h2">{usd(quote?.total ?? subtotal)}</Text>
        </Row>
        {quote?.total_lbp && <Text variant="caption" color={colors.muted}>≈ {lbp(quote.total_lbp, locale)}</Text>}
        {quoting && <ActivityIndicator color={colors.brand600} />}
        <ErrorText message={quoteError} />
        <Button size="lg" title={dict.cart.placeOrder} disabled={!signedIn || !quote || quoting} loading={placing} onPress={place} />
      </Card>
    </Screen>
  );
}

const Line = ({ label, value }: { label: string; value: string }) => (
  <Row style={{ justifyContent: "space-between" }}>
    <Text variant="small" color={colors.muted}>{label}</Text>
    <Text variant="label">{value}</Text>
  </Row>
);
