import type { Metadata } from "next";
import { BusinessShell } from "@/components/business/shell";

export const metadata: Metadata = {
  title: "Business portal",
  robots: { index: false, follow: false },
};

export default function BusinessLayout({ children }: LayoutProps<"/[lang]/business">) {
  return <BusinessShell>{children}</BusinessShell>;
}
