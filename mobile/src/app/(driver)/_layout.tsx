import { Stack } from "expo-router";
import { colors } from "@/lib/theme";

export default function DriverLayout() {
  return (
    <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: colors.cream } }}>
      <Stack.Screen name="(tabs)" />
      <Stack.Screen name="onboarding" />
      <Stack.Screen name="job/[id]" />
    </Stack>
  );
}
