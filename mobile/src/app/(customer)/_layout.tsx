import { Stack } from "expo-router";
import { colors } from "@/lib/theme";

export default function CustomerLayout() {
  return (
    <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: colors.cream } }}>
      <Stack.Screen name="(tabs)" />
      <Stack.Screen name="dish/[id]" options={{ presentation: "modal" }} />
      <Stack.Screen name="address" options={{ presentation: "modal" }} />
    </Stack>
  );
}
