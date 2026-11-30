import { router } from "expo-router";
import { useEffect, useState } from "react";
import { Image, KeyboardAvoidingView, Platform, Pressable, TextInput, View } from "react-native";
import { ModePicker } from "@/components/mode-picker";
import { Button, ErrorText, Field, Row, Screen, Text } from "@/components/ui";
import { t } from "@/i18n";
import { ApiError } from "@/lib/api";
import { MODE_HOME, type Mode } from "@/lib/config";
import { useSession } from "@/lib/session";
import { colors, fonts, radius } from "@/lib/theme";

const appIcon = require("../../assets/brand/customer-icon.png");

/**
 * Phone number → one-time code (→ name for new accounts). The user also picks how to use the
 * app (customer, home cook, driver); the same account works in every mode.
 */
export default function Login() {
  const { dict, mode, requestCode, verifyCode } = useSession();
  const [chosen, setChosen] = useState<Mode>(mode);
  const [step, setStep] = useState<"phone" | "code">("phone");
  const [local, setLocal] = useState("");
  const [code, setCode] = useState("");
  const [name, setName] = useState("");
  const [isNew, setIsNew] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [wait, setWait] = useState(0);

  const phone = `+961${local.replace(/\D/g, "").replace(/^0+/, "")}`;
  const welcome = { customer: dict.app.welcomeCustomer, kitchen: dict.app.welcomeKitchen, driver: dict.app.welcomeDriver }[chosen];

  useEffect(() => {
    if (wait <= 0) return;
    const id = setTimeout(() => setWait((w) => w - 1), 1000);
    return () => clearTimeout(id);
  }, [wait]);

  const run = async (fn: () => Promise<void>) => {
    setBusy(true);
    setError(null);
    try {
      await fn();
    } catch (e) {
      setError(e instanceof ApiError ? e.first : dict.common.error);
    } finally {
      setBusy(false);
    }
  };

  const send = () =>
    run(async () => {
      const r = await requestCode(phone);
      setIsNew(r.is_new_user);
      setWait(r.resend_in);
      setStep("code");
    });

  const verify = () =>
    run(async () => {
      const next = await verifyCode(phone, code, name, chosen);
      // Signed in from the customer side (e.g. at checkout): go back to where the user was
      if (next === "customer" && mode === "customer" && router.canGoBack()) router.back();
      else router.replace(MODE_HOME[next]);
    });

  return (
    <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === "ios" ? "padding" : undefined}>
      <Screen>
        <View style={{ alignItems: "center", gap: 12, marginTop: 32, marginBottom: 12 }}>
          <Image source={appIcon} style={{ width: 84, height: 84, borderRadius: 24 }} />
          <Text variant="title" style={{ textAlign: "center" }}>{dict.brand.name}</Text>
          <Text color={colors.muted} style={{ textAlign: "center" }}>{welcome}</Text>
        </View>

        {step === "phone" && (
          <View style={{ gap: 8 }}>
            <Text variant="label">{dict.app.modes.title}</Text>
            <ModePicker value={chosen} onChange={setChosen} />
          </View>
        )}

        {step === "phone" ? (
          <View style={{ gap: 6 }}>
            <Text variant="label">{dict.auth.phone}</Text>
            {/* Phone numbers are always written left to right */}
            <Row gap={0} style={{ flexDirection: "row", direction: "ltr", borderWidth: 1, borderColor: colors.line, borderRadius: radius.md, overflow: "hidden", backgroundColor: colors.white }}>
              <View style={{ backgroundColor: colors.sand, paddingHorizontal: 14, paddingVertical: 14 }}>
                <Text variant="h3" color={colors.muted}>🇱🇧 +961</Text>
              </View>
              <TextInput
                value={local}
                onChangeText={setLocal}
                keyboardType="phone-pad"
                autoComplete="tel"
                autoFocus
                placeholder="70 123 456"
                placeholderTextColor={colors.muted}
                style={{ flex: 1, paddingHorizontal: 14, fontFamily: fonts.semibold, fontSize: 18, color: colors.ink, textAlign: "left" }}
              />
            </Row>
          </View>
        ) : (
          <>
            <Row style={{ flexWrap: "wrap" }}>
              <Text variant="small" color={colors.muted}>{t(dict.auth.codeSent, { phone })}</Text>
              <Pressable onPress={() => setStep("phone")}><Text variant="label" color={colors.brand700}>{dict.auth.changeNumber}</Text></Pressable>
            </Row>
            <Field
              label={dict.auth.code}
              value={code}
              onChangeText={(v) => setCode(v.replace(/\D/g, ""))}
              keyboardType="number-pad"
              autoComplete="one-time-code"
              textContentType="oneTimeCode"
              maxLength={6}
              autoFocus
              style={{ textAlign: "center", fontSize: 26, letterSpacing: 10, fontFamily: fonts.bold, writingDirection: "ltr" }}
            />
            {isNew && <Field label={dict.auth.name} value={name} onChangeText={setName} autoComplete="name" />}
            <Pressable disabled={wait > 0} onPress={send}>
              <Text variant="label" color={wait > 0 ? colors.muted : colors.brand700}>{wait > 0 ? t(dict.auth.resendIn, { s: wait }) : dict.auth.resend}</Text>
            </Pressable>
          </>
        )}

        <ErrorText message={error} />

        <Button
          size="lg"
          title={step === "phone" ? dict.auth.sendCode : dict.auth.verify}
          loading={busy}
          disabled={step === "phone" ? local.replace(/\D/g, "").length < 7 : code.length < 6 || (isNew && !name.trim())}
          onPress={step === "phone" ? send : verify}
        />
        <Text variant="caption" color={colors.muted} style={{ textAlign: "center" }}>{dict.auth.terms}</Text>
      </Screen>
    </KeyboardAvoidingView>
  );
}
