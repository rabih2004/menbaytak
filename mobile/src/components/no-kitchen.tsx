import { Linking } from "react-native";
import { useSession } from "@/lib/session";
import { Button, Empty, Screen } from "./ui";

export function NoKitchen() {
  const { dict, locale } = useSession();

  return (
    <Screen>
      <Empty
        icon="store"
        title={dict.dashboard.createStore}
        text={dict.app.kitchenApp.noKitchen}
        action={<Button title={dict.app.kitchenApp.openDashboard} onPress={() => Linking.openURL(`${process.env.EXPO_PUBLIC_SITE_URL ?? "https://menbaytak.com"}/${locale}/kitchen`)} />}
      />
    </Screen>
  );
}
