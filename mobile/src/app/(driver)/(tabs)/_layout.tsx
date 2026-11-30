import { AppTabs } from "@/components/tabs";
import { useSession } from "@/lib/session";

export default function DriverTabs() {
  const { dict } = useSession();

  return (
    <AppTabs
      tabs={[
        { name: "index", title: dict.app.tabs.jobs, icon: "bike" },
        { name: "upcoming", title: dict.app.tabs.upcoming, icon: "clock" },
        { name: "trips", title: dict.app.tabs.earnings, icon: "wallet" },
        { name: "account", title: dict.app.tabs.account, icon: "user" },
      ]}
    />
  );
}
