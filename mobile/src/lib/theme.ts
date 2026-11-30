/** Same tokens as the website (web/src/app/globals.css). */
export const colors = {
  cream: "#FFF8F1",
  sand: "#F6EBDF",
  ink: "#2A1D15",
  muted: "#7A6A5D",
  line: "#EAD9C8",
  white: "#FFFFFF",
  brand50: "#FFF4EC",
  brand100: "#FDE4D1",
  brand300: "#F59F6B",
  brand500: "#DD5D1F",
  brand600: "#C2410C",
  brand700: "#9A3412",
  olive50: "#F4F8E9",
  olive600: "#4D7C0F",
  olive700: "#3F6212",
  saffron100: "#FEF3C7",
  saffron400: "#FBBF24",
  saffron500: "#D97706",
  danger: "#BE123C",
  danger50: "#FFF1F2",
  info: "#0369A1",
  info50: "#F0F9FF",
} as const;

export const radius = { sm: 10, md: 14, lg: 20, xl: 28, pill: 999 } as const;

export const space = { xs: 4, sm: 8, md: 12, lg: 16, xl: 24, xxl: 32 } as const;

export const fonts = {
  regular: "IBMPlexSansArabic_400Regular",
  medium: "IBMPlexSansArabic_500Medium",
  semibold: "IBMPlexSansArabic_600SemiBold",
  bold: "IBMPlexSansArabic_700Bold",
} as const;

export const shadow = {
  card: { shadowColor: "#2A1D15", shadowOpacity: 0.08, shadowRadius: 12, shadowOffset: { width: 0, height: 4 }, elevation: 2 },
  float: { shadowColor: "#2A1D15", shadowOpacity: 0.2, shadowRadius: 20, shadowOffset: { width: 0, height: 10 }, elevation: 8 },
} as const;
