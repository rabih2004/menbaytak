import {
  IBMPlexSansArabic_400Regular,
  IBMPlexSansArabic_500Medium,
  IBMPlexSansArabic_600SemiBold,
  IBMPlexSansArabic_700Bold,
  useFonts,
} from "@expo-google-fonts/ibm-plex-sans-arabic";
import { Stack } from "expo-router";
import * as SplashScreen from "expo-splash-screen";
import { StatusBar } from "expo-status-bar";
import { useEffect } from "react";
import { listenForTaps, registerForPush } from "@/lib/push";
import { SessionProvider, useSession } from "@/lib/session";
import { colors } from "@/lib/theme";
import "@/lib/location-task"; // registers the driver background task at module scope

SplashScreen.preventAutoHideAsync();

function Navigation() {
  const { ready, signedIn, setMode } = useSession();

  useEffect(() => {
    if (ready) SplashScreen.hideAsync();
  }, [ready]);

  useEffect(() => {
    if (!signedIn) return;
    registerForPush();
    return listenForTaps(setMode);
  }, [signedIn, setMode]);

  if (!ready) return null;

  return (
    <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: colors.cream } }}>
      <Stack.Screen name="index" />
      <Stack.Screen name="login" options={{ presentation: "modal" }} />

      {/* Customer mode: browsing is public, checkout asks for sign-in */}
      <Stack.Screen name="(customer)" />

      {/* Kitchen and driver modes are for signed-in users only */}
      <Stack.Protected guard={signedIn} redirectTo="/login">
        <Stack.Screen name="(kitchen)" />
        <Stack.Screen name="(driver)" />
      </Stack.Protected>
    </Stack>
  );
}

export default function RootLayout() {
  const [fontsLoaded] = useFonts({ IBMPlexSansArabic_400Regular, IBMPlexSansArabic_500Medium, IBMPlexSansArabic_600SemiBold, IBMPlexSansArabic_700Bold });

  if (!fontsLoaded) return null;

  return (
    <SessionProvider>
      <StatusBar style="dark" />
      <Navigation />
    </SessionProvider>
  );
}
