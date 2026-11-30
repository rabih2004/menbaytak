"use client";

import { usePathname, useRouter } from "next/navigation";
import { useEffect, useState, type ReactNode } from "react";
import { isSignedIn } from "@/lib/client";
import { useI18n } from "../providers";
import { Spinner } from "../ui/misc";

/** Sends signed-out visitors to the sign-in page and back here afterwards. */
export function RequireAuth({ children }: { children: ReactNode }) {
  const { locale } = useI18n();
  const router = useRouter();
  const pathname = usePathname();
  const [ok, setOk] = useState(false);

  useEffect(() => {
    if (isSignedIn()) {
      // eslint-disable-next-line react-hooks/set-state-in-effect
      setOk(true);
    } else {
      router.replace(`/${locale}/login?next=${encodeURIComponent(pathname)}`);
    }
  }, [locale, pathname, router]);

  if (!ok) return <div className="grid place-items-center py-24 text-brand-600"><Spinner className="size-8" /></div>;

  return <>{children}</>;
}
