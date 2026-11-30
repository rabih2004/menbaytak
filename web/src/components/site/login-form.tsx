"use client";

import { useEffect, useState } from "react";
import { t } from "@/i18n";
import { api, auth, ClientApiError } from "@/lib/client";
import type { User } from "@/lib/types";
import { useI18n } from "../providers";
import { Button } from "../ui/button";
import { Icon } from "../ui/icons";
import { GoogleButton, googleEnabled } from "./google-button";

/**
 * Phone → one-time code (→ name for new accounts), or Google. Google accounts without a
 * verified phone then add one with the same two steps ("linking"). Tokens end up in httpOnly cookies.
 */
export function LoginForm({ onSignedIn }: { onSignedIn: (user: User) => void }) {
  const { dict, locale } = useI18n();
  const [step, setStep] = useState<"phone" | "code">("phone");
  const [linking, setLinking] = useState(false);
  const [local, setLocal] = useState("");
  const [code, setCode] = useState("");
  const [name, setName] = useState("");
  const [isNew, setIsNew] = useState(false);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const [wait, setWait] = useState(0);

  const phone = `+961${local.replace(/\D/g, "").replace(/^0+/, "")}`;

  useEffect(() => {
    if (wait <= 0) return;
    const id = setTimeout(() => setWait((w) => w - 1), 1000);
    return () => clearTimeout(id);
  }, [wait]);

  const send = async () => {
    setBusy(true);
    setError("");
    try {
      if (linking) {
        await api("me/phone", { body: { phone } });
        setWait(60);
      } else {
        const res = await auth<{ resend_in: number; is_new_user: boolean }>("request", { phone });
        setIsNew(res.is_new_user);
        setWait(res.resend_in);
      }
      setStep("code");
    } catch (e) {
      setError(e instanceof ClientApiError ? e.first : dict.common.error);
    } finally {
      setBusy(false);
    }
  };

  const verify = async () => {
    setBusy(true);
    setError("");
    try {
      if (linking) {
        const res = await api<{ data: User }>("me/phone/verify", { body: { phone, code } });
        onSignedIn(res.data);
      } else {
        const res = await auth<{ user: User }>("verify", { phone, code, name });
        onSignedIn(res.user);
      }
    } catch (e) {
      setError(e instanceof ClientApiError ? e.first : dict.common.error);
    } finally {
      setBusy(false);
    }
  };

  const google = async (idToken: string) => {
    setBusy(true);
    setError("");
    try {
      const res = await auth<{ user: User; needs_phone: boolean }>("social", { provider: "google", id_token: idToken });
      if (res.needs_phone) {
        setLinking(true);
        setStep("phone");
      } else {
        onSignedIn(res.user);
      }
    } catch (e) {
      setError(e instanceof ClientApiError ? e.first : dict.common.error);
    } finally {
      setBusy(false);
    }
  };

  return (
    <form
      onSubmit={(e) => {
        e.preventDefault();
        if (step === "phone") send(); else verify();
      }}
      className="space-y-5"
    >
      {linking && step === "phone" && (
        <div className="rounded-2xl bg-sand p-4">
          <p className="font-bold">{dict.auth.addPhoneTitle}</p>
          <p className="mt-1 text-sm text-muted">{dict.auth.addPhone}</p>
        </div>
      )}
      {step === "phone" ? (
        <label className="block">
          <span className="mb-2 block text-sm font-semibold">{dict.auth.phone}</span>
          <div className="flex overflow-hidden rounded-[0.875rem] ring-1 ring-line focus-within:ring-2 focus-within:ring-brand-400" dir="ltr">
            <span className="grid place-items-center bg-sand px-4 font-semibold text-muted">🇱🇧 +961</span>
            <input
              inputMode="tel"
              autoComplete="tel-national"
              autoFocus
              required
              value={local}
              onChange={(e) => setLocal(e.target.value)}
              placeholder="70 123 456"
              className="w-full bg-white px-4 py-3 text-lg tracking-wide outline-none"
            />
          </div>
        </label>
      ) : (
        <>
          <p className="text-sm text-muted">
            {t(dict.auth.codeSent, { phone })}{" "}
            <button type="button" onClick={() => setStep("phone")} className="font-semibold text-brand-700 hover:underline">{dict.auth.changeNumber}</button>
          </p>
          <label className="block">
            <span className="mb-2 block text-sm font-semibold">{dict.auth.code}</span>
            <input
              inputMode="numeric"
              autoComplete="one-time-code"
              autoFocus
              required
              maxLength={6}
              value={code}
              onChange={(e) => setCode(e.target.value.replace(/\D/g, ""))}
              className="field text-center text-2xl tracking-[0.5em]"
              dir="ltr"
            />
          </label>
          {isNew && !linking && (
            <label className="block">
              <span className="mb-2 block text-sm font-semibold">{dict.auth.name}</span>
              <input required value={name} onChange={(e) => setName(e.target.value)} className="field" autoComplete="name" />
            </label>
          )}
          <button type="button" disabled={wait > 0} onClick={send} className="text-sm font-semibold text-brand-700 disabled:text-muted">
            {wait > 0 ? t(dict.auth.resendIn, { s: wait }) : dict.auth.resend}
          </button>
        </>
      )}

      {error && (
        <p className="flex items-center gap-2 rounded-2xl bg-rose-50 p-3 text-sm text-rose-700" role="alert">
          <Icon name="alert" className="size-4" />
          {error}
        </p>
      )}

      <Button type="submit" size="lg" className="w-full" loading={busy}>
        {step === "phone" ? dict.auth.sendCode : dict.auth.verify}
      </Button>
      {googleEnabled && !linking && step === "phone" && (
        <>
          <div className="flex items-center gap-3 text-xs text-muted">
            <span className="h-px flex-1 bg-line" />
            {dict.auth.or}
            <span className="h-px flex-1 bg-line" />
          </div>
          <GoogleButton locale={locale} onCredential={google} />
        </>
      )}
      <p className="text-center text-xs text-muted">{dict.auth.terms}</p>
    </form>
  );
}
