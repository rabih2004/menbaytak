import type { Metadata } from "next";
import { KitchenShell } from "@/components/kitchen-dashboard/shell";

export const metadata: Metadata = {
  title: "Kitchen dashboard",
  robots: { index: false, follow: false },
};

export default function KitchenLayout({ children }: LayoutProps<"/[lang]/kitchen">) {
  return <KitchenShell>{children}</KitchenShell>;
}
