import { router } from "expo-router";
import { AccountScreen } from "@/components/account-screen";
import { Button } from "@/components/ui";
import { useSession } from "@/lib/session";

export default function DriverAccount() {
  const { dict } = useSession();

  return (
    <AccountScreen>
      <Button variant="secondary" icon="shield" title={dict.app.driver.onboardingTitle} onPress={() => router.push("/(driver)/onboarding")} />
    </AccountScreen>
  );
}
