"use client";

import { useEffect, useRef } from "react";

type GoogleId = {
  accounts: {
    id: {
      initialize: (o: { client_id: string; callback: (r: { credential: string }) => void; ux_mode?: string }) => void;
      renderButton: (el: HTMLElement, o: Record<string, unknown>) => void;
    };
  };
};

const CLIENT_ID = process.env.NEXT_PUBLIC_GOOGLE_CLIENT_ID;
const SCRIPT = "https://accounts.google.com/gsi/client";

/** "Sign in with Google" (Google Identity Services). Hidden when no client id is configured. */
export function GoogleButton({ locale, onCredential }: { locale: string; onCredential: (idToken: string) => void }) {
  const box = useRef<HTMLDivElement>(null);
  const callback = useRef(onCredential);

  useEffect(() => {
    callback.current = onCredential;
  }, [onCredential]);

  useEffect(() => {
    if (!CLIENT_ID || !box.current) return;
    const el = box.current;

    const render = () => {
      const google = (window as unknown as { google?: GoogleId }).google;
      if (!google) return;
      google.accounts.id.initialize({ client_id: CLIENT_ID, callback: (r) => callback.current(r.credential) });
      google.accounts.id.renderButton(el, { theme: "outline", size: "large", shape: "pill", width: el.offsetWidth || 320, locale });
    };

    let script = document.querySelector<HTMLScriptElement>(`script[src="${SCRIPT}"]`);
    if (!script) {
      script = Object.assign(document.createElement("script"), { src: SCRIPT, async: true });
      document.head.appendChild(script);
    }

    if ((window as unknown as { google?: GoogleId }).google) render();
    else script.addEventListener("load", render, { once: true });

    return () => script?.removeEventListener("load", render);
  }, [locale]);

  if (!CLIENT_ID) return null;

  return <div ref={box} className="flex min-h-11 w-full justify-center" />;
}

export const googleEnabled = Boolean(CLIENT_ID);
