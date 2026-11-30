import { AppTabs } from "@/components/tabs";
import { useSession } from "@/lib/session";

export default function CustomerTabs() {
  const { dict, cart } = useSession();
  const count = cart.items.reduce((n, i) => n + i.quantity, 0);

  return (
    <AppTabs
      badge={{ cart: count }}
      tabs={[
        { name: "index", title: dict.app.tabs.home, icon: "home" },
        { name: "search", title: dict.app.tabs.search, icon: "search" },
        { name: "cart", title: dict.app.tabs.cart, icon: "cart" },
        { name: "orders", title: dict.app.tabs.orders, icon: "receipt" },
        { name: "account", title: dict.app.tabs.account, icon: "user" },
      ]}
    />
  );
}
