import type { ConfigContext, ExpoConfig } from "expo/config";

/**
 * One Men Baytak app for customers, home cooks and drivers. The user picks the mode at sign-in
 * and switches from the Account tab; the account remembers which mode the app opens in.
 * Background location is used only while a driver is online (the store review needs this text).
 */
const BRAND = "#C2410C";

export default ({ config }: ConfigContext): ExpoConfig => ({
  ...config,
  name: "من بيتك",
  slug: "menbaytak",
  version: "1.0.0",
  orientation: "portrait",
  scheme: "menbaytak",
  userInterfaceStyle: "light",
  icon: "./assets/brand/customer-icon.png",
  ios: {
    bundleIdentifier: "com.menbaytak.app",
    supportsTablet: true, // kitchens often keep a tablet on the counter
    infoPlist: {
      NSCameraUsageDescription: "Take photos of your dishes and kitchen, your ID and selfie for verification, and proof-of-delivery photos.",
      NSPhotoLibraryUsageDescription: "Choose photos to upload.",
      UIBackgroundModes: ["location", "remote-notification"],
      ITSAppUsesNonExemptEncryption: false,
    },
  },
  android: {
    package: "com.menbaytak.app",
    adaptiveIcon: {
      backgroundColor: BRAND,
      foregroundImage: "./assets/brand/adaptive-foreground.png",
      monochromeImage: "./assets/brand/adaptive-foreground.png",
    },
    permissions: ["ACCESS_FINE_LOCATION", "ACCESS_COARSE_LOCATION", "FOREGROUND_SERVICE_LOCATION"],
    predictiveBackGestureEnabled: false,
  },
  plugins: [
    "expo-router",
    ["expo-splash-screen", { backgroundColor: BRAND, image: "./assets/brand/splash.png", imageWidth: 120 }],
    "expo-secure-store",
    "expo-localization",
    [
      "expo-location",
      {
        isAndroidBackgroundLocationEnabled: true,
        isIosBackgroundLocationEnabled: true,
        isAndroidForegroundServiceEnabled: true,
        locationWhenInUsePermission: "Men Baytak uses your location to show kitchens that deliver to you, place your kitchen on the map, and offer drivers nearby jobs.",
        locationAlwaysAndWhenInUsePermission:
          "In driver mode, Men Baytak shares your location with the customer and the kitchen only while you are online and on a delivery, including when the screen is off.",
      },
    ],
    [
      "expo-notifications",
      {
        icon: "./assets/brand/notification-icon.png",
        color: BRAND,
        sounds: ["./assets/sounds/new_order.wav", "./assets/sounds/job_offer.wav"],
      },
    ],
    ["expo-image-picker", { cameraPermission: "Take photos to upload.", photosPermission: "Choose photos to upload." }],
    [
      "react-native-maps",
      {
        androidGoogleMapsApiKey: process.env.GOOGLE_MAPS_ANDROID_KEY,
        iosGoogleMapsApiKey: process.env.GOOGLE_MAPS_IOS_KEY,
      },
    ],
    "./plugins/with-short-native-build-dir", // Windows path-length limit for native builds
  ],
  experiments: { typedRoutes: true, reactCompiler: true },
  extra: {
    eas: { projectId: process.env.EAS_PROJECT_ID },
  },
});
