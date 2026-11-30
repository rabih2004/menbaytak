import { router } from "expo-router";
import { useEffect, useState } from "react";
import { Alert, Linking, View } from "react-native";
import { api, ApiError } from "@/lib/api";
import { MODE_HOME, MODES, type Mode } from "@/lib/config";
import { usd } from "@/lib/format";
import { useSession } from "@/lib/session";
import { colors, space } from "@/lib/theme";
import { ModePicker } from "./mode-picker";
import { Button, Card, Chip, Empty, ErrorText, Field, Row, Screen, Text } from "./ui";

/** Mode switch, profile, language, wallet, sign-out and in-app account deletion (store requirement). */
export function AccountScreen({ children }: { children?: React.ReactNode }) {
  const { dict, locale, setLocale, user, signedIn, refreshUser, signOut, mode, setMode, setDefaultMode } = useSession();
  const [name, setName] = useState(user?.name ?? "");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (signedIn) refreshUser();
  }, [signedIn, refreshUser]);

  // eslint-disable-next-line react-hooks/set-state-in-effect -- reset the field when the saved name changes
  useEffect(() => setName(user?.name ?? ""), [user?.name]);

  const switchTo = (m: Mode) => {
    if (m === mode) return;
    setMode(m);
    router.replace(MODE_HOME[m]);
  };

  const saveDefault = (m: Mode) =>
    setDefaultMode(m).catch((e) => Alert.alert(e instanceof ApiError ? e.first : dict.common.error));

  if (!signedIn || !user) {
    return <Screen><Empty icon="user" title={dict.account.title} action={<Button title={dict.nav.signIn} onPress={() => router.push("/login")} />} /></Screen>;
  }

  const save = async () => {
    setBusy(true);
    setError(null);
    try {
      await api("me", { body: { name } });
      await refreshUser();
    } catch (e) {
      setError(e instanceof ApiError ? e.first : dict.common.error);
    } finally {
      setBusy(false);
    }
  };

  const remove = () =>
    Alert.alert(dict.account.delete, dict.account.deleteConfirm, [
      { text: dict.common.cancel, style: "cancel" },
      {
        text: dict.common.delete,
        style: "destructive",
        onPress: async () => {
          try {
            await api("me", { method: "DELETE" });
            await signOut();
          } catch (e) {
            Alert.alert(e instanceof ApiError ? e.first : dict.common.error);
          }
        },
      },
    ]);

  return (
    <Screen>
      <Text variant="title">{dict.account.title}</Text>

      {/* One app, three modes: switch here; the default is saved to the account */}
      <Card>
        <Text variant="h3">{dict.app.modes.title}</Text>
        <ModePicker value={mode} onChange={switchTo} badge={(m) => (m === mode ? dict.app.modes.current : null)} />
        <Text variant="label" style={{ marginTop: 4 }}>{dict.app.modes.openOnStart}</Text>
        <Row style={{ flexWrap: "wrap" }}>
          {MODES.map((m) => (
            <Chip key={m} label={dict.app.modes[m]} active={(user.default_mode ?? "customer") === m} onPress={() => saveDefault(m)} />
          ))}
        </Row>
        <Text variant="caption" color={colors.muted}>{dict.app.modes.openOnStartHint}</Text>
      </Card>

      {user.wallet_balance && (
        <View style={{ backgroundColor: colors.brand600, borderRadius: 20, padding: space.xl, gap: 4 }}>
          <Text variant="label" color="rgba(255,255,255,.8)">{dict.account.wallet}</Text>
          <Text variant="title" color={colors.white}>{usd(user.wallet_balance.amount)}</Text>
        </View>
      )}

      <Card>
        <Field label={dict.account.name} value={name} onChangeText={setName} />
        <Text variant="small" color={colors.muted} style={{ writingDirection: "ltr" }}>{user.phone}</Text>
        <ErrorText message={error} />
        <Button title={dict.account.save} onPress={save} loading={busy} disabled={!name.trim() || name === user.name} />
      </Card>

      <Card>
        <Text variant="h3">{dict.account.language}</Text>
        <Row>
          <Chip label="العربية" active={locale === "ar"} onPress={() => setLocale("ar")} />
          <Chip label="English" active={locale === "en"} onPress={() => setLocale("en")} />
        </Row>
      </Card>

      {children}

      <Button variant="secondary" title={dict.nav.signOut} onPress={signOut} />
      <Button variant="ghost" title={dict.account.delete} onPress={remove} />
      <Button variant="ghost" size="sm" title={dict.footer.privacy} onPress={() => Linking.openURL(`${process.env.EXPO_PUBLIC_SITE_URL ?? "https://menbaytak.com"}/${locale}/pages/privacy`)} />
    </Screen>
  );
}
