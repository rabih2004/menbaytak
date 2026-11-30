import { Pressable, View } from "react-native";
import { MODES, type Mode } from "@/lib/config";
import { useSession } from "@/lib/session";
import { colors, fonts, radius, space } from "@/lib/theme";
import { Icon, type IconName } from "./icon";
import { Text } from "./ui";

/** Each mode keeps its own accent so users always know which side of the app they are in. */
export const MODE_STYLE: Record<Mode, { icon: IconName; color: string; tint: string }> = {
  customer: { icon: "bag", color: colors.brand600, tint: colors.brand50 },
  kitchen: { icon: "store", color: colors.olive600, tint: colors.olive50 },
  driver: { icon: "bike", color: colors.ink, tint: colors.sand },
};

/** Three cards: Customer, Home cook, Driver. Used on the login screen and in the Account tab. */
export function ModePicker({ value, onChange, badge }: { value: Mode; onChange: (m: Mode) => void; badge?: (m: Mode) => string | null }) {
  const { dict } = useSession();
  const labels = dict.app.modes;

  return (
    <View style={{ flexDirection: "row", gap: space.sm }}>
      {MODES.map((m) => {
        const active = m === value;
        const style = MODE_STYLE[m];
        const tag = badge?.(m);

        return (
          <Pressable
            key={m}
            onPress={() => onChange(m)}
            accessibilityRole="radio"
            accessibilityState={{ selected: active }}
            style={{
              flex: 1,
              alignItems: "center",
              gap: 6,
              paddingVertical: space.md,
              paddingHorizontal: 6,
              borderRadius: radius.lg,
              borderWidth: active ? 2 : 1,
              borderColor: active ? style.color : colors.line,
              backgroundColor: active ? style.tint : colors.white,
            }}
          >
            <View style={{ width: 40, height: 40, borderRadius: 14, alignItems: "center", justifyContent: "center", backgroundColor: active ? style.color : style.tint }}>
              <Icon name={style.icon} size={22} color={active ? colors.white : style.color} />
            </View>
            <Text variant="label" style={{ textAlign: "center" }}>{labels[m]}</Text>
            <Text variant="caption" color={colors.muted} style={{ textAlign: "center" }} numberOfLines={2}>{labels[`${m}Hint`]}</Text>
            {tag && <Text variant="caption" color={style.color} style={{ fontFamily: fonts.bold }}>{tag}</Text>}
          </Pressable>
        );
      })}
    </View>
  );
}
