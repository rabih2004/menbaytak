import { Tabs } from "expo-router";
import { View } from "react-native";
import { colors, fonts } from "@/lib/theme";
import { Icon, type IconName } from "./icon";

/** Shared bottom-tab styling for the three apps. */
export function AppTabs({ tabs, badge }: { tabs: { name: string; title: string; icon: IconName }[]; badge?: Record<string, number | undefined> }) {
  return (
    <Tabs
      screenOptions={{
        headerShown: false,
        tabBarActiveTintColor: colors.brand700,
        tabBarInactiveTintColor: colors.muted,
        tabBarStyle: { backgroundColor: colors.white, borderTopColor: colors.line, height: 64, paddingTop: 6 },
        tabBarLabelStyle: { fontFamily: fonts.semibold, fontSize: 11 },
        sceneStyle: { backgroundColor: colors.cream },
      }}
    >
      {tabs.map((t) => (
        <Tabs.Screen
          key={t.name}
          name={t.name}
          options={{
            title: t.title,
            tabBarBadge: badge?.[t.name] || undefined,
            tabBarBadgeStyle: { backgroundColor: colors.brand600, fontFamily: fonts.bold, fontSize: 10 },
            tabBarIcon: ({ color, focused }) => (
              <View style={{ opacity: focused ? 1 : 0.85 }}>
                <Icon name={t.icon} color={String(color)} size={23} strokeWidth={focused ? 2.2 : 1.8} />
              </View>
            ),
          }}
        />
      ))}
    </Tabs>
  );
}
