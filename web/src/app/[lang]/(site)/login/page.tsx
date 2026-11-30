"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { Suspense } from "react";
import { LoginForm } from "@/components/site/login-form";
import { Logo } from "@/components/site/logo";
import { useI18n } from "@/components/providers";

function Login() {
  const { locale, dict } = useI18n();
  const router = useRouter();
  const next = useSearchParams().get("next");
  // Only allow same-site relative redirects
  const target = next && next.startsWith("/") && !next.startsWith("//") ? next : `/${locale}/orders`;

  return (
    <div className="mx-auto max-w-md px-4 py-12 sm:py-20">
      <div className="card p-6 sm:p-8">
        <div className="mb-6 flex flex-col items-center text-center">
          <Logo compact />
          <h1 className="mt-4 text-2xl font-bold">{dict.auth.title}</h1>
          <p className="mt-1 text-muted">{dict.auth.subtitle}</p>
        </div>
        <LoginForm
          onSignedIn={() => {
            router.replace(target);
            router.refresh();
          }}
        />
      </div>
    </div>
  );
}

export default function LoginPage() {
  return (
    <Suspense>
      <Login />
    </Suspense>
  );
}
