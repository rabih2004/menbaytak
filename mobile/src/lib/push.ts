/* eslint-disable import/namespace -- AndroidImportance/AndroidNotificationVisibility are re-exported enums (TypeScript resolves them) */
import * as Notifications from "expo-notifications";
import { router } from "expo-router";
import { Platform } from "react-native";
import { api } from "./api";
import type { Mode } from "./config";
import { storage } from "./storage";

/** Show alerts even when the app is open: a cook must hear a new order in any state. */
Notifications.setNotificationHandler({
  handleNotification: async () => ({
    shouldShowBanner: true,
    shouldShowList: true,
    shouldPlaySound: true,
    shouldSetBadge: false,
  }),
});

/** Android channels must exist before asking for the push token (Android 13+). */
async function createChannels() {
  if (Platform.OS !== "android") return;

  await Notifications.setNotificationChannelAsync("orders", {
    name: "Order updates",
    importance: Notifications.AndroidImportance.HIGH,
    vibrationPattern: [0, 200, 120, 200],
  });

  // One app for every role: all channels exist, so each alert keeps its own sound and settings
  await Notifications.setNotificationChannelAsync("new_orders", {
    name: "New orders",
    importance: Notifications.AndroidImportance.MAX,
    sound: "new_order.wav",
    vibrationPattern: [0, 600, 300, 600, 300, 600],
    bypassDnd: true,
    lockscreenVisibility: Notifications.AndroidNotificationVisibility.PUBLIC,
  });

  await Notifications.setNotificationChannelAsync("job_offers", {
    name: "Delivery jobs",
    importance: Notifications.AndroidImportance.MAX,
    sound: "job_offer.wav",
    vibrationPattern: [0, 400, 200, 400],
    lockscreenVisibility: Notifications.AndroidNotificationVisibility.PUBLIC,
  });

  await Notifications.setNotificationChannelAsync("marketing", {
    name: "Offers",
    importance: Notifications.AndroidImportance.DEFAULT,
  });
}

/** Asks permission, gets the native FCM/APNs token and registers it for this device. */
export async function registerForPush(): Promise<"granted" | "denied"> {
  await createChannels();

  const current = await Notifications.getPermissionsAsync();
  const status = current.granted ? current : await Notifications.requestPermissionsAsync();

  if (!status.granted) return "denied";

  try {
    const token = await Notifications.getDevicePushTokenAsync();
    await api("me/push-token", { method: "PUT", body: { device_id: await storage.deviceId(), push_token: String(token.data) } });
  } catch {
    // Push needs a development build with Firebase config; the app keeps working without it
  }

  return "granted";
}

/** Tapping a notification switches to the right mode and opens the right screen. */
export function listenForTaps(setMode: (m: Mode) => void) {
  const sub = Notifications.addNotificationResponseReceivedListener((response) => {
    const data = response.notification.request.content.data as Record<string, string>;
    if (data.type === "order" && data.order_id) {
      setMode("customer");
      router.push(`/(customer)/order/${data.order_id}`);
    }
    if (data.type === "new_order") {
      setMode("kitchen");
      router.replace("/(kitchen)/(tabs)");
    }
    if (data.type === "offer") {
      setMode("driver");
      router.replace("/(driver)/(tabs)");
    }
  });

  return () => sub.remove();
}
