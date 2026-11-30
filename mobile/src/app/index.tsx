import { Redirect } from "expo-router";
import { MODE_HOME } from "@/lib/config";
import { useSession } from "@/lib/session";

/** Entry point: open the current mode (the account's default mode at launch). */
export default function Index() {
  const { mode, signedIn } = useSession();

  if (mode !== "customer" && !signedIn) return <Redirect href="/login" />;
  return <Redirect href={MODE_HOME[mode]} />;
}
