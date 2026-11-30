import { useState } from "react";
import { Alert, Linking } from "react-native";
import { NoKitchen } from "@/components/no-kitchen";
import { Badge, Button, Card, Loading, Row, Screen, Text } from "@/components/ui";
import { t } from "@/i18n";
import { api, ApiError } from "@/lib/api";
import { time } from "@/lib/format";
import { useSession } from "@/lib/session";
import { colors } from "@/lib/theme";
import { useMyKitchen } from "@/lib/use-kitchen";

const PAUSES = [30, 60, 180];

/** One-tap pause for a power cut, a sick child or a sold-out day. */
export default function StoreScreen() {
  const { dict, locale } = useSession();
  const { kitchen, missing, reload } = useMyKitchen();
  const [busy, setBusy] = useState(false);

  if (missing) return <NoKitchen />;
  if (!kitchen) return <Loading />;

  const pause = async (paused: boolean, minutes?: number) => {
    setBusy(true);
    try {
      await api("kitchen/pause", { body: { paused, minutes } });
      await reload();
    } catch (e) {
      Alert.alert(e instanceof ApiError ? e.first : dict.common.error);
    } finally {
      setBusy(false);
    }
  };

  return (
    <Screen>
      <Text variant="title">{kitchen.name}</Text>
      <Row>
        <Badge label={kitchen.status_label} tone={kitchen.status === "approved" ? "olive" : "saffron"} />
        {kitchen.rating !== null && <Badge label={`★ ${kitchen.rating.toFixed(1)} (${kitchen.rating_count})`} tone="saffron" />}
      </Row>

      <Card>
        <Text variant="h3">{kitchen.is_paused ? dict.app.kitchenApp.paused : dict.app.kitchenApp.open}</Text>
        {kitchen.paused_until && <Text variant="small" color={colors.muted}>→ {time(kitchen.paused_until, locale)}</Text>}
        {kitchen.is_paused ? (
          <Button variant="olive" icon="play" title={dict.dashboard.resume} loading={busy} onPress={() => pause(false)} />
        ) : (
          <>
            <Text variant="label">{dict.dashboard.pauseFor}</Text>
            <Row style={{ flexWrap: "wrap" }}>
              {PAUSES.map((m) => <Button key={m} size="sm" variant="secondary" title={m < 60 ? t(dict.dashboard.minutes, { n: m }) : t(dict.dashboard.hours, { n: m / 60 })} onPress={() => pause(true, m)} />)}
              <Button size="sm" variant="danger" icon="pause" title={dict.dashboard.untilResume} onPress={() => pause(true)} />
            </Row>
          </>
        )}
      </Card>

      <Card>
        <Text variant="h3">{dict.dashboard.workingHours}</Text>
        {kitchen.hours?.map((h) => (
          <Row key={h.day} style={{ justifyContent: "space-between" }}>
            <Text variant="small">{dict.common.days[h.day]}</Text>
            <Text variant="small" color={colors.muted}>{h.is_closed ? dict.kitchen.closedDay : `${h.opens_at} – ${h.closes_at}`}</Text>
          </Row>
        ))}
      </Card>

      <Button variant="secondary" icon="store" title={dict.app.kitchenApp.openDashboard} onPress={() => Linking.openURL(`${process.env.EXPO_PUBLIC_SITE_URL ?? "https://menbaytak.com"}/${locale}/kitchen/store`)} />
    </Screen>
  );
}
