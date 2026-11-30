import { Image } from "expo-image";
import type { ReactNode } from "react";
import {
  ActivityIndicator,
  I18nManager,
  Modal,
  Pressable,
  ScrollView,
  StyleSheet,
  Text as RNText,
  TextInput,
  View,
  type PressableProps,
  type StyleProp,
  type TextInputProps,
  type TextProps,
  type TextStyle,
  type ViewStyle,
} from "react-native";
import { SafeAreaView } from "react-native-safe-area-context";
import { placeholderColor } from "@/lib/format";
import { colors, fonts, radius, shadow, space } from "@/lib/theme";
import { Icon, type IconName } from "./icon";

// ---- Typography ----------------------------------------------------------

type Variant = "title" | "h2" | "h3" | "body" | "small" | "label" | "caption";

const textStyles: Record<Variant, TextStyle> = {
  title: { fontFamily: fonts.bold, fontSize: 28, lineHeight: 38 },
  h2: { fontFamily: fonts.bold, fontSize: 20, lineHeight: 28 },
  h3: { fontFamily: fonts.semibold, fontSize: 16, lineHeight: 24 },
  body: { fontFamily: fonts.regular, fontSize: 15, lineHeight: 23 },
  small: { fontFamily: fonts.regular, fontSize: 13, lineHeight: 19 },
  label: { fontFamily: fonts.semibold, fontSize: 13, lineHeight: 19 },
  caption: { fontFamily: fonts.medium, fontSize: 11, lineHeight: 16 },
};

export function Text({ variant = "body", color = colors.ink, style, ...props }: TextProps & { variant?: Variant; color?: string }) {
  return <RNText style={[textStyles[variant], { color, textAlign: I18nManager.isRTL ? "right" : "left" }, style]} {...props} />;
}

// ---- Layout --------------------------------------------------------------

export function Screen({ children, scroll = true, padded = true, style }: { children: ReactNode; scroll?: boolean; padded?: boolean; style?: StyleProp<ViewStyle> }) {
  const inner = <View style={[padded && { padding: space.lg, gap: space.lg }, style]}>{children}</View>;
  return (
    <SafeAreaView edges={["top"]} style={{ flex: 1, backgroundColor: colors.cream }}>
      {scroll ? <ScrollView contentContainerStyle={{ paddingBottom: 120 }} keyboardShouldPersistTaps="handled" keyboardDismissMode="interactive" automaticallyAdjustKeyboardInsets>{inner}</ScrollView> : <View style={{ flex: 1 }}>{inner}</View>}
    </SafeAreaView>
  );
}

export const Row = ({ children, gap = space.sm, style }: { children: ReactNode; gap?: number; style?: StyleProp<ViewStyle> }) => (
  <View style={[{ flexDirection: "row", alignItems: "center", gap }, style]}>{children}</View>
);

export function Card({ children, style, onPress }: { children: ReactNode; style?: StyleProp<ViewStyle>; onPress?: () => void }) {
  const body = <View style={[styles.card, style]}>{children}</View>;
  return onPress ? <Pressable onPress={onPress} style={({ pressed }) => pressed && { opacity: 0.85, transform: [{ scale: 0.99 }] }}>{body}</Pressable> : body;
}

// ---- Controls ------------------------------------------------------------

type ButtonVariant = "primary" | "secondary" | "olive" | "danger" | "ghost";

export function Button({
  title,
  onPress,
  variant = "primary",
  loading,
  disabled,
  icon,
  style,
  size = "md",
}: {
  title: string;
  onPress?: PressableProps["onPress"];
  variant?: ButtonVariant;
  loading?: boolean;
  disabled?: boolean;
  icon?: IconName;
  style?: StyleProp<ViewStyle>;
  size?: "sm" | "md" | "lg";
}) {
  const bg = { primary: colors.brand600, secondary: colors.white, olive: colors.olive600, danger: colors.danger, ghost: "transparent" }[variant];
  const fg = variant === "secondary" || variant === "ghost" ? colors.ink : colors.white;
  const height = { sm: 38, md: 48, lg: 56 }[size];

  return (
    <Pressable
      onPress={onPress}
      disabled={disabled || loading}
      accessibilityRole="button"
      style={({ pressed }) => [
        styles.button,
        { backgroundColor: bg, height, opacity: disabled ? 0.45 : pressed ? 0.85 : 1 },
        variant === "secondary" && { borderWidth: 1, borderColor: colors.line },
        style,
      ]}
    >
      {loading ? <ActivityIndicator color={fg} /> : icon && <Icon name={icon} size={18} color={fg} />}
      <RNText style={{ fontFamily: fonts.semibold, fontSize: size === "sm" ? 13 : 15, color: fg }}>{title}</RNText>
    </Pressable>
  );
}

export function Field({ label, style, ...props }: TextInputProps & { label?: string }) {
  return (
    <View style={{ gap: 6 }}>
      {label && <Text variant="label">{label}</Text>}
      <TextInput
        placeholderTextColor={colors.muted}
        style={[styles.field, { textAlign: I18nManager.isRTL ? "right" : "left" }, style]}
        {...props}
      />
    </View>
  );
}

export function Chip({ label, active, onPress, tone = "ink" }: { label: string; active?: boolean; onPress?: () => void; tone?: "ink" | "brand" | "olive" }) {
  const activeBg = { ink: colors.ink, brand: colors.brand600, olive: colors.olive600 }[tone];
  return (
    <Pressable onPress={onPress} style={[styles.chip, { backgroundColor: active ? activeBg : colors.sand }]}>
      <RNText style={{ fontFamily: fonts.semibold, fontSize: 13, color: active ? colors.white : colors.ink }}>{label}</RNText>
    </Pressable>
  );
}

const badgeTones = {
  brand: [colors.brand50, colors.brand700],
  olive: [colors.olive50, colors.olive700],
  saffron: [colors.saffron100, colors.saffron500],
  danger: [colors.danger50, colors.danger],
  gray: [colors.sand, colors.muted],
  info: [colors.info50, colors.info],
} as const;

export function Badge({ label, tone = "gray" }: { label: string; tone?: keyof typeof badgeTones }) {
  const [bg, fg] = badgeTones[tone];
  return (
    <View style={{ backgroundColor: bg, borderRadius: radius.pill, paddingHorizontal: 10, paddingVertical: 3, alignSelf: "flex-start" }}>
      <RNText style={{ fontFamily: fonts.semibold, fontSize: 11, color: fg }}>{label}</RNText>
    </View>
  );
}

export function Stepper({ value, onChange, min = 0, max = 50 }: { value: number; onChange: (v: number) => void; min?: number; max?: number }) {
  return (
    <Row gap={0} style={{ borderWidth: 1, borderColor: colors.line, borderRadius: radius.pill }}>
      <Pressable onPress={() => onChange(Math.max(min, value - 1))} style={styles.stepperBtn} accessibilityLabel="-"><Icon name={value <= 1 ? "trash" : "minus"} size={16} /></Pressable>
      <Text variant="h3" style={{ minWidth: 24, textAlign: "center" }}>{value}</Text>
      <Pressable onPress={() => onChange(Math.min(max, value + 1))} style={styles.stepperBtn} accessibilityLabel="+"><Icon name="plus" size={16} /></Pressable>
    </Row>
  );
}

// ---- Media & states ------------------------------------------------------

/** Photo, or a warm generated tile with the first letter when the cook hasn't added one yet. */
export function FoodImage({ uri, name, seed, size, style }: { uri: string | null | undefined; name: string; seed: string | number; size?: number; style?: StyleProp<ViewStyle> }) {
  const box: ViewStyle = size ? { width: size, height: size } : {};
  if (uri) return <Image source={{ uri }} style={[box, { borderRadius: radius.md, backgroundColor: colors.sand }, style as object]} contentFit="cover" transition={150} />;
  return (
    <View style={[box, { borderRadius: radius.md, backgroundColor: placeholderColor(seed), alignItems: "center", justifyContent: "center" }, style]}>
      <RNText style={{ fontFamily: fonts.bold, fontSize: size ? size / 2.6 : 40, color: "rgba(255,255,255,.92)" }}>{name.trim().charAt(0)}</RNText>
    </View>
  );
}

export function Loading() {
  return (
    <View style={{ flex: 1, alignItems: "center", justifyContent: "center", padding: 48 }}>
      <ActivityIndicator size="large" color={colors.brand600} />
    </View>
  );
}

export function Empty({ icon = "bag", title, text, action }: { icon?: IconName; title: string; text?: string; action?: ReactNode }) {
  return (
    <View style={{ alignItems: "center", padding: 32, gap: 8 }}>
      <View style={{ width: 64, height: 64, borderRadius: 32, backgroundColor: colors.brand50, alignItems: "center", justifyContent: "center" }}>
        <Icon name={icon} size={30} color={colors.brand600} />
      </View>
      <Text variant="h3" style={{ textAlign: "center" }}>{title}</Text>
      {text && <Text variant="small" color={colors.muted} style={{ textAlign: "center" }}>{text}</Text>}
      {action && <View style={{ marginTop: 12 }}>{action}</View>}
    </View>
  );
}

export function ErrorText({ message }: { message?: string | null }) {
  if (!message) return null;
  return (
    <Row style={{ backgroundColor: colors.danger50, padding: 12, borderRadius: radius.md }}>
      <Icon name="alert" size={16} color={colors.danger} />
      <Text variant="small" color={colors.danger} style={{ flex: 1 }}>{message}</Text>
    </Row>
  );
}

/** Bottom sheet built on the core Modal. */
export function Sheet({ visible, onClose, title, children }: { visible: boolean; onClose: () => void; title?: string; children: ReactNode }) {
  return (
    <Modal visible={visible} onRequestClose={onClose} transparent animationType="slide">
      <Pressable style={styles.backdrop} onPress={onClose} />
      <View style={styles.sheet}>
        <Row style={{ justifyContent: "space-between", marginBottom: space.md }}>
          <Text variant="h2" style={{ flex: 1 }}>{title}</Text>
          <Pressable onPress={onClose} hitSlop={12} accessibilityLabel="Close"><Icon name="close" /></Pressable>
        </Row>
        <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ gap: space.lg, paddingBottom: 32 }}>{children}</ScrollView>
      </View>
    </Modal>
  );
}

const styles = StyleSheet.create({
  card: { backgroundColor: colors.white, borderRadius: radius.lg, padding: space.lg, gap: space.sm, ...shadow.card },
  button: { flexDirection: "row", alignItems: "center", justifyContent: "center", gap: 8, borderRadius: radius.pill, paddingHorizontal: 20 },
  field: { borderWidth: 1, borderColor: colors.line, backgroundColor: colors.white, borderRadius: radius.md, paddingHorizontal: 14, paddingVertical: 12, fontFamily: fonts.regular, fontSize: 15, color: colors.ink },
  chip: { borderRadius: radius.pill, paddingHorizontal: 14, paddingVertical: 8 },
  stepperBtn: { width: 40, height: 40, alignItems: "center", justifyContent: "center" },
  backdrop: { flex: 1, backgroundColor: "rgba(42,29,21,.4)" },
  sheet: { maxHeight: "90%", backgroundColor: colors.white, borderTopLeftRadius: radius.xl, borderTopRightRadius: radius.xl, padding: space.xl },
});
