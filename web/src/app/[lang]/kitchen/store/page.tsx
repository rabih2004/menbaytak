"use client";

import clsx from "clsx";
import { useState, type ReactNode } from "react";
import { Bilingual } from "@/components/kitchen-dashboard/dish-editor";
import { PageHeader, useMyKitchen } from "@/components/kitchen-dashboard/shell";
import { MapView } from "@/components/site/map";
import { useI18n } from "@/components/providers";
import { Button } from "@/components/ui/button";
import { Icon } from "@/components/ui/icons";
import { Badge, FoodImage } from "@/components/ui/misc";
import { useToast } from "@/components/ui/overlay";
import { api, ClientApiError } from "@/lib/client";

type OwnerKitchen = ReturnType<typeof useMyKitchen>["kitchen"] & {
  status: string;
  status_label: string;
  status_reason: string | null;
  phone: string | null;
  whatsapp: string | null;
  address: string | null;
  default_prep_minutes: number;
  own_delivery_fee: number | null;
  min_order_amount: number;
  vacation_from: string | null;
  vacation_to: string | null;
  food_safety_pledge_at: string | null;
  documents: { id: number; type: string; status: string; review_note: string | null }[];
};

const DOC_TYPES = ["national_id_front", "national_id_back", "passport", "selfie", "kitchen_photo", "health_certificate"] as const;
const HYGIENE = ["clean_surfaces", "fridge", "hand_washing", "pests", "packaging"] as const;

export default function StorePage() {
  const { dict } = useI18n();
  const { kitchen: raw, reload } = useMyKitchen();
  const kitchen = raw as OwnerKitchen;
  const toast = useToast();
  const d = dict.dashboard;

  const [profile, setProfile] = useState({
    name: { ar: kitchen.translations?.name.ar ?? kitchen.name, en: kitchen.translations?.name.en ?? "" },
    story: { ar: kitchen.translations?.story?.ar ?? "", en: kitchen.translations?.story?.en ?? "" },
    phone: kitchen.phone ?? "",
    whatsapp: kitchen.whatsapp ?? "",
    area: kitchen.area ?? "",
    address: kitchen.address ?? "",
    lat: kitchen.lat ?? 33.8938,
    lng: kitchen.lng ?? 35.5018,
    offers_platform_delivery: kitchen.offers_platform_delivery,
    offers_own_delivery: kitchen.offers_own_delivery,
    offers_pickup: kitchen.offers_pickup,
    own_delivery_fee: kitchen.own_delivery_fee ?? 0,
    delivery_radius_km: kitchen.delivery_radius_km,
    min_order: kitchen.min_order_amount,
    default_prep_minutes: kitchen.default_prep_minutes,
  });
  const [hours, setHours] = useState(
    (kitchen.hours ?? []).map((h) => ({ day: h.day, is_closed: h.is_closed, opens_at: h.opens_at ?? "11:00", closes_at: h.closes_at ?? "21:00" })),
  );
  const [cutoff, setCutoff] = useState(kitchen.order_cutoff_time?.slice(0, 5) ?? "");
  const [vacation, setVacation] = useState({ from: kitchen.vacation_from ?? "", to: kitchen.vacation_to ?? "" });
  const [checklist, setChecklist] = useState<Record<string, boolean>>(Object.fromEntries(HYGIENE.map((h) => [h, false])));
  const [pledge, setPledge] = useState(false);
  const [busy, setBusy] = useState<string | null>(null);

  const run = async (key: string, fn: () => Promise<unknown>) => {
    setBusy(key);
    try {
      await fn();
      await reload();
      toast(d.saved);
    } catch (e) {
      toast(e instanceof ClientApiError ? e.first : dict.common.error, "error");
    } finally {
      setBusy(null);
    }
  };

  const uploadImage = (field: "logo" | "cover", file: File) => {
    const fd = new FormData();
    fd.append(field, file);
    run(field, () => api("kitchen/profile", { form: fd }));
  };

  const uploadDoc = (type: string, file: File) => {
    const fd = new FormData();
    fd.append("type", type);
    fd.append("file", file);
    run(`doc-${type}`, () => api("kitchen/documents", { form: fd }));
  };

  const set = <K extends keyof typeof profile>(k: K, v: (typeof profile)[K]) => setProfile((p) => ({ ...p, [k]: v }));
  const canSubmit = ["draft", "rejected"].includes(kitchen.status);

  return (
    <>
      <PageHeader title={d.profile}>
        <Badge tone={kitchen.status === "approved" ? "olive" : kitchen.status === "rejected" ? "danger" : "saffron"}>{kitchen.status_label}</Badge>
      </PageHeader>

      <div className="grid gap-6 p-4 sm:p-8 xl:grid-cols-[1fr_24rem]">
        <div className="space-y-6">
          {kitchen.status_reason && <p className="rounded-2xl bg-rose-50 p-4 text-sm text-rose-800">{kitchen.status_reason}</p>}

          <Card title={d.storeName}>
            <div className="grid gap-4 sm:grid-cols-[auto_1fr]">
              <ImageUpload label={d.logo} src={kitchen.logo} seed={`${kitchen.slug}-logo`} className="size-24 rounded-3xl" onFile={(f) => uploadImage("logo", f)} />
              <ImageUpload label={d.cover} src={kitchen.cover} seed={kitchen.slug} className="h-24 w-full rounded-3xl" onFile={(f) => uploadImage("cover", f)} />
            </div>
            <Bilingual label={d.storeName} value={profile.name} onChange={(v) => set("name", v)} />
            <Bilingual label={d.story} value={profile.story} onChange={(v) => set("story", v)} area />
            <div className="grid gap-3 sm:grid-cols-2">
              <input className="field" dir="ltr" inputMode="tel" placeholder={dict.account.phone} value={profile.phone} onChange={(e) => set("phone", e.target.value)} />
              <input className="field" dir="ltr" inputMode="tel" placeholder={d.whatsapp} value={profile.whatsapp} onChange={(e) => set("whatsapp", e.target.value)} />
              <input className="field" placeholder={dict.account.area} value={profile.area} onChange={(e) => set("area", e.target.value)} />
              <input className="field" placeholder={dict.cart.address} value={profile.address} onChange={(e) => set("address", e.target.value)} />
            </div>
          </Card>

          <Card title={d.location}>
            <MapView draggable={{ lat: profile.lat, lng: profile.lng }} onMove={(p) => setProfile((x) => ({ ...x, lat: p.lat, lng: p.lng }))} className="h-64" />
          </Card>

          <Card title={d.deliveryOptions}>
            <div className="grid gap-3 sm:grid-cols-3">
              {([
                ["offers_platform_delivery", d.platformDrivers],
                ["offers_own_delivery", d.ownDelivery],
                ["offers_pickup", d.pickup],
              ] as const).map(([key, label]) => (
                <label key={key} className={clsx("flex cursor-pointer items-center gap-2 rounded-2xl p-3 text-sm font-semibold ring-1", profile[key] ? "bg-brand-50 ring-brand-400" : "ring-line")}>
                  <input type="checkbox" checked={profile[key]} onChange={(e) => set(key, e.target.checked)} className="accent-brand-600" />
                  {label}
                </label>
              ))}
            </div>
            <div className="grid gap-3 sm:grid-cols-4">
              <Num label={d.radius} value={profile.delivery_radius_km} step={0.5} onChange={(v) => set("delivery_radius_km", v)} />
              <Num label={d.minOrder} value={profile.min_order} step={0.5} onChange={(v) => set("min_order", v)} />
              <Num label={d.defaultPrep} value={profile.default_prep_minutes} step={5} onChange={(v) => set("default_prep_minutes", v)} />
              {profile.offers_own_delivery && <Num label={d.ownDeliveryFee} value={profile.own_delivery_fee} step={0.5} onChange={(v) => set("own_delivery_fee", v)} />}
            </div>
          </Card>

          <Button
            size="lg"
            loading={busy === "profile"}
            onClick={() =>
              run("profile", () =>
                api("kitchen/profile", {
                  body: {
                    ...profile,
                    name: { ar: profile.name.ar, en: profile.name.en || null },
                    story: { ar: profile.story.ar || null, en: profile.story.en || null },
                    own_delivery_fee: profile.offers_own_delivery ? profile.own_delivery_fee : null,
                  },
                }),
              )
            }
          >
            {dict.common.save}
          </Button>

          <Card title={d.workingHours}>
            <ul className="space-y-2">
              {hours.map((h, i) => (
                <li key={h.day} className="grid grid-cols-[6rem_auto_1fr_1fr] items-center gap-3">
                  <span className="text-sm font-semibold">{dict.common.days[h.day]}</span>
                  <label className="flex items-center gap-1.5 text-xs">
                    <input type="checkbox" checked={!h.is_closed} onChange={(e) => setHours((all) => all.map((x, j) => (j === i ? { ...x, is_closed: !e.target.checked } : x)))} className="accent-olive-600" />
                  </label>
                  {h.is_closed ? (
                    <span className="col-span-2 text-sm text-muted">{d.closedDay}</span>
                  ) : (
                    <>
                      <input type="time" value={h.opens_at} onChange={(e) => setHours((all) => all.map((x, j) => (j === i ? { ...x, opens_at: e.target.value } : x)))} className="field py-2" />
                      <input type="time" value={h.closes_at} onChange={(e) => setHours((all) => all.map((x, j) => (j === i ? { ...x, closes_at: e.target.value } : x)))} className="field py-2" />
                    </>
                  )}
                </li>
              ))}
            </ul>
            <label className="flex items-center gap-3 text-sm font-semibold">
              {d.cutoff}
              <input type="time" value={cutoff} onChange={(e) => setCutoff(e.target.value)} className="field w-auto py-2" />
            </label>
            <Button
              variant="secondary"
              loading={busy === "hours"}
              onClick={() => run("hours", () => api("kitchen/hours", { method: "PUT", body: { hours, order_cutoff_time: cutoff || null } }))}
            >
              {dict.common.save}
            </Button>
          </Card>

          <Card title={d.vacation}>
            <div className="grid gap-3 sm:grid-cols-[1fr_1fr_auto]">
              <input type="date" value={vacation.from} onChange={(e) => setVacation({ ...vacation, from: e.target.value })} className="field" aria-label={d.from} />
              <input type="date" value={vacation.to} onChange={(e) => setVacation({ ...vacation, to: e.target.value })} className="field" aria-label={d.to} />
              <Button variant="secondary" loading={busy === "vacation"} onClick={() => run("vacation", () => api("kitchen/vacation", { body: { from: vacation.from || null, to: vacation.to || null } }))}>
                {dict.common.save}
              </Button>
            </div>
          </Card>
        </div>

        {/* Verification */}
        <aside className="space-y-4">
          <Card title={d.verification}>
            <p className="text-sm text-muted">{d.verificationHint}</p>
            <ul className="space-y-2">
              {DOC_TYPES.map((type) => {
                const doc = kitchen.documents.find((x) => x.type === type);
                return (
                  <li key={type} className="flex items-center gap-3 rounded-2xl p-3 ring-1 ring-line">
                    <Icon name={doc ? (doc.status === "rejected" ? "alert" : "check") : "camera"} className={clsx("size-5", doc?.status === "approved" ? "text-olive-600" : doc?.status === "rejected" ? "text-rose-600" : "text-muted")} />
                    <div className="min-w-0 flex-1">
                      <p className="text-sm font-semibold">{d.docs[type]}</p>
                      {doc?.review_note && <p className="text-xs text-rose-700">{doc.review_note}</p>}
                    </div>
                    <label className="cursor-pointer text-sm font-semibold text-brand-700">
                      {busy === `doc-${type}` ? "…" : d.upload}
                      <input type="file" accept="image/*,application/pdf" capture={type === "selfie" ? "user" : undefined} className="hidden" onChange={(e) => e.target.files?.[0] && uploadDoc(type, e.target.files[0])} />
                    </label>
                  </li>
                );
              })}
            </ul>

            {canSubmit && (
              <>
                <h3 className="pt-2 font-sans text-sm font-bold">{d.checklist}</h3>
                <ul className="space-y-1.5">
                  {HYGIENE.map((h) => (
                    <li key={h}>
                      <label className="flex items-start gap-2 text-sm">
                        <input type="checkbox" checked={checklist[h]} onChange={(e) => setChecklist({ ...checklist, [h]: e.target.checked })} className="mt-1 accent-olive-600" />
                        {d.hygiene[h]}
                      </label>
                    </li>
                  ))}
                </ul>
                <label className="flex items-start gap-2 rounded-2xl bg-olive-50 p-3 text-sm">
                  <input type="checkbox" checked={pledge} onChange={(e) => setPledge(e.target.checked)} className="mt-1 accent-olive-600" />
                  {d.pledge}
                </label>
                <Button
                  variant="olive"
                  className="w-full"
                  disabled={!pledge || !Object.values(checklist).every(Boolean)}
                  loading={busy === "submit"}
                  onClick={() => run("submit", () => api("kitchen/submit", { body: { food_safety_pledge: true, hygiene_checklist: checklist } }))}
                >
                  {d.submit}
                </Button>
              </>
            )}
          </Card>
        </aside>
      </div>
    </>
  );
}

function Card({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section className="card space-y-4 p-5 sm:p-6">
      <h2 className="font-sans text-lg font-bold">{title}</h2>
      {children}
    </section>
  );
}

function Num({ label, value, step, onChange }: { label: string; value: number; step: number; onChange: (v: number) => void }) {
  return (
    <label className="block">
      <span className="mb-1.5 block text-xs font-semibold text-muted">{label}</span>
      <input type="number" min={0} step={step} value={value} onChange={(e) => onChange(Number(e.target.value))} className="field" dir="ltr" />
    </label>
  );
}

function ImageUpload({ label, src, seed, className, onFile }: { label: string; src: string | null; seed: string; className: string; onFile: (f: File) => void }) {
  return (
    <label className="group relative block cursor-pointer">
      <FoodImage src={src} alt={label} seed={seed} className={className} sizes="400px" />
      <span className="absolute inset-0 grid place-items-center rounded-3xl bg-ink/0 text-xs font-bold text-white opacity-0 transition group-hover:bg-ink/40 group-hover:opacity-100">
        <span className="flex items-center gap-1"><Icon name="camera" className="size-4" />{label}</span>
      </span>
      <input type="file" accept="image/*" className="hidden" onChange={(e) => e.target.files?.[0] && onFile(e.target.files[0])} />
    </label>
  );
}
