import { AppTabs } from "@/components/tabs";
import { useSession } from "@/lib/session";

export default function KitchenTabs() {
  const { dict } = useSession();

  return (
    <AppTabs
      tabs={[
        { name: "index", title: dict.app.tabs.board, icon: "bell" },
        { name: "menu", title: dict.app.tabs.menu, icon: "menu" },
        { name: "store", title: dict.app.tabs.store, icon: "store" },
        { name: "earnings", title: dict.app.tabs.earnings, icon: "chart" },
        { name: "account", title: dict.app.tabs.account, icon: "user" },
      ]}
    />
  );
}
