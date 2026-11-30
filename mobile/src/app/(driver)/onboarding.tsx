import { router, useFocusEffect } from "expo-router";
import { useCallback, useState } from "react";
import { Pressable, Switch, View } from "react-native";
import { Icon } from "@/components/icon";
import { Badge, Button, Card, Chip, ErrorText, Field, Loading, Row, Screen, Text } from "@/components/ui";
import { api, ApiError, filePart } from "@/lib/api";
import { pickPhoto, takePhoto } from "@/lib/camera";
import { useSession } from "@/lib/session";
import { colors, space } from "@/lib/theme";

type Step = { done: boolean; required: boolean };
type Status = {
  registered: boolean;
  status?: { value: string; label: string };
  status_reason?: string | null;
  documents?: { type: string; status: string; review_note: string | null }[];
  vehicle?: { type: string } | null;
  steps: Record<string, Step>;
};

/**
 * Verification in the app: details → vehicle → licence → ID → live selfie → (record) → code of conduct.
 * No driver receives an order until an admin approves the case.
 */
export default function Onboarding() {
  const { dict, signOut } = useSession();
  const d = dict.app.driver;
  const [status, setStatus] = useState<Status | null>(null);
  const [form, setForm] = useState({ name: "", dob: "", type: "motorcycle", plate: "", make: "", color: "", idExpiry: "", licenceExpiry: "" });
  const [conduct, setConduct] = useState(false);
  const [busy, setBusy] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(() => api<{ data: Status }>("driver/onboarding").then((r) => {
    setStatus(r.data);
    if (r.data.status?.value === "approved") router.replace("/(driver)/(tabs)");
  }), []);

  useFocusEffect(useCallback(() => { load(); }, [load]));

  const run = async (key: string, fn: () => Promise<unknown>) => {
    setBusy(key);
    setError(null);
    try {
      await fn();
      await load();
    } catch (e) {
      setError(e instanceof ApiError ? e.first : dict.common.error);
    } finally {
      setBusy(null);
    }
  };

  const uploadDoc = (type: string, front = false, fromLibrary = false, expiry?: string) =>
    run(type, async () => {
      const uri = fromLibrary ? await pickPhoto() : await takePhoto(front);
      if (!uri) return;
      const fd = new FormData();
      fd.append("type", type);
      fd.append("file", filePart(uri, `${type}.jpg`));
      if (expiry) fd.append("expires_at", expiry);
      await api("driver/onboarding/documents", { form: fd });
    });

  if (!status) return <Loading />;

  const set = (k: keyof typeof form) => (v: string) => setForm((f) => ({ ...f, [k]: v }));
  const doc = (type: string) => status.documents?.find((x) => x.type === type);
  const underReview = status.status?.value === "pending_review";

  const docRow = (type: string, label: string, front?: boolean, expiry?: string) => (
    <DocumentRow
      key={type}
      existing={doc(type)}
      label={label}
      busy={busy === type}
      actionLabel={doc(type) ? dict.common.edit : dict.dashboard.upload}
      onUpload={() => uploadDoc(type, front, false, expiry)}
    />
  );

  return (
    <Screen>
      <Row style={{ justifyContent: "space-between" }}>
        <Text variant="title" style={{ flex: 1 }}>{d.onboardingTitle}</Text>
        <Pressable onPress={signOut} hitSlop={10}><Text variant="label" color={colors.muted}>{dict.nav.signOut}</Text></Pressable>
      </Row>
      <Text color={colors.muted}>{d.onboardingIntro}</Text>

      {status.status && <Badge label={status.status.label} tone={underReview ? "saffron" : status.status.value === "rejected" ? "danger" : "gray"} />}
      {underReview && <Card><Text>{d.underReview}</Text></Card>}
      {status.status_reason && <Card><Text variant="label" color={colors.danger}>{d.rejected}</Text><Text>{status.status_reason}</Text></Card>}

      {!status.registered ? (
        <Card>
          <Text variant="h3">1 · {d.stepDetails}</Text>
          <Field label={dict.account.name} value={form.name} onChangeText={set("name")} />
          <Field label={d.birthDate} value={form.dob} onChangeText={set("dob")} placeholder="1995-04-12" keyboardType="numbers-and-punctuation" />
          <Button title={dict.common.save} loading={busy === "register"} disabled={!form.name || !/^\d{4}-\d{2}-\d{2}$/.test(form.dob)} onPress={() => run("register", () => api("driver/onboarding", { body: { name: form.name, date_of_birth: form.dob } }))} />
        </Card>
      ) : (
        !underReview && (
          <>
            <Card>
              <Text variant="h3">2 · {d.stepVehicle} {status.steps.vehicle?.done && "✓"}</Text>
              <Row>{(["motorcycle", "car", "bicycle"] as const).map((v) => <Chip key={v} label={d[v]} active={form.type === v} onPress={() => set("type")(v)} />)}</Row>
              {form.type !== "bicycle" && <Field label={d.plate} value={form.plate} onChangeText={set("plate")} autoCapitalize="characters" />}
              <Row>
                <View style={{ flex: 1 }}><Field label={d.make} value={form.make} onChangeText={set("make")} /></View>
                <View style={{ flex: 1 }}><Field label={d.color} value={form.color} onChangeText={set("color")} /></View>
              </Row>
              <Button
                icon="camera"
                title={`${d.vehiclePhoto} & ${dict.common.save}`}
                loading={busy === "vehicle"}
                disabled={form.type !== "bicycle" && !form.plate}
                onPress={() => run("vehicle", async () => {
                  const uri = await takePhoto();
                  if (!uri) return;
                  const fd = new FormData();
                  fd.append("type", form.type);
                  if (form.plate) fd.append("plate_number", form.plate);
                  if (form.make) fd.append("make", form.make);
                  if (form.color) fd.append("color", form.color);
                  fd.append("photo", filePart(uri, "vehicle.jpg"));
                  await api("driver/onboarding/vehicle", { form: fd });
                })}
              />
            </Card>

            <Card>
              <Text variant="h3">3 · {d.stepIdentity}</Text>
              <Field label={d.expiry} value={form.idExpiry} onChangeText={set("idExpiry")} placeholder="2030-01-31" keyboardType="numbers-and-punctuation" />
              {docRow("national_id_front", d.idFront, false, form.idExpiry || undefined)}
              {docRow("national_id_back", d.idBack, false)}
              {status.steps.driving_licence?.required && (
                <>
                  <Text variant="h3" style={{ marginTop: space.md }}>{d.stepLicence}</Text>
                  <Field label={d.expiry} value={form.licenceExpiry} onChangeText={set("licenceExpiry")} placeholder="2029-06-30" keyboardType="numbers-and-punctuation" />
                  {docRow("driving_licence", d.stepLicence, false, form.licenceExpiry || undefined)}
                </>
              )}
            </Card>

            <Card>
              <Text variant="h3">4 · {d.stepSelfie}</Text>
              {docRow("selfie", d.stepSelfie, true)}
              {docRow("criminal_record", d.stepRecord, false)}
            </Card>

            <Card>
              <Row style={{ justifyContent: "space-between" }}>
                <Text style={{ flex: 1 }}>{d.conduct}</Text>
                <Switch value={conduct} onValueChange={setConduct} trackColor={{ true: colors.olive600 }} />
              </Row>
              <ErrorText message={error} />
              <Button
                variant="olive"
                size="lg"
                title={d.submit}
                disabled={!conduct}
                loading={busy === "submit"}
                onPress={() => run("submit", () => api("driver/onboarding/submit", { body: { code_of_conduct: true } }))}
              />
            </Card>
          </>
        )
      )}
      {error && !status.registered && <ErrorText message={error} />}
      {status.status?.value === "approved" && <Button title={d.done} onPress={() => router.replace("/(driver)/(tabs)")} />}
      <View style={{ height: 24 }} />
    </Screen>
  );
}

function DocumentRow({ existing, label, busy, actionLabel, onUpload }: { existing?: { status: string; review_note: string | null }; label: string; busy: boolean; actionLabel: string; onUpload: () => void }) {
  return (
    <Row style={{ justifyContent: "space-between", paddingVertical: 6 }}>
      <Row style={{ flex: 1 }}>
        <Icon name={existing ? (existing.status === "rejected" ? "alert" : "check") : "camera"} size={18} color={existing?.status === "rejected" ? colors.danger : existing ? colors.olive600 : colors.muted} />
        <View style={{ flex: 1 }}>
          <Text variant="label">{label}</Text>
          {existing?.review_note && <Text variant="caption" color={colors.danger}>{existing.review_note}</Text>}
        </View>
      </Row>
      <Button size="sm" variant="secondary" icon="camera" title={actionLabel} loading={busy} onPress={onUpload} />
    </Row>
  );
}
