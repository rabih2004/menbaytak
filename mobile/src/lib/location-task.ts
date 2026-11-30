import * as Location from "expo-location";
import * as TaskManager from "expo-task-manager";
import { api } from "./api";

export const LOCATION_TASK = "menbaytak-driver-location";

/**
 * Driver GPS while online: points every ~8 s are sent in small batches and pushed live
 * to the customer and kitchen of the active delivery. Defined at module scope so it also
 * runs when the app is in the background.
 */
// Defined for every launch (the task only starts when the driver goes online)
if (!TaskManager.isTaskDefined(LOCATION_TASK)) {
  TaskManager.defineTask<{ locations: Location.LocationObject[] }>(LOCATION_TASK, async ({ data, error }) => {
    if (error || !data?.locations?.length) return;

    const points = data.locations.map((l) => ({
      lat: l.coords.latitude,
      lng: l.coords.longitude,
      heading: l.coords.heading ?? null,
      speed: l.coords.speed ?? null,
      accuracy: l.coords.accuracy ?? null,
      at: new Date(l.timestamp).toISOString(),
    }));

    try {
      await api("driver/location", { body: { points } });
    } catch {
      // Offline or signed out: the next batch will carry newer points
    }
  });
}

export async function startTracking(notification: { title: string; body: string }): Promise<boolean> {
  const fg = await Location.requestForegroundPermissionsAsync();
  if (!fg.granted) return false;

  // Background is best effort: with "While using" only, tracking pauses when the app is closed
  await Location.requestBackgroundPermissionsAsync().catch(() => null);

  if (await Location.hasStartedLocationUpdatesAsync(LOCATION_TASK)) return true;

  await Location.startLocationUpdatesAsync(LOCATION_TASK, {
    accuracy: Location.Accuracy.High,
    timeInterval: 8000,
    distanceInterval: 15,
    deferredUpdatesInterval: 8000,
    pausesUpdatesAutomatically: false,
    showsBackgroundLocationIndicator: true,
    activityType: Location.ActivityType.AutomotiveNavigation,
    foregroundService: {
      notificationTitle: notification.title,
      notificationBody: notification.body,
      notificationColor: "#2A1D15",
      killServiceOnDestroy: false,
    },
  });

  return true;
}

/**
 * Foreground GPS while the driver screen is open. Dispatch only matches drivers whose location
 * is fresh (last 3 min); this keeps it fresh even where the background task cannot run
 * (Expo Go on iOS, or "While using" permission only).
 */
export async function watchForeground(): Promise<{ remove: () => void } | null> {
  const fg = await Location.getForegroundPermissionsAsync();
  if (!fg.granted) return null;

  return Location.watchPositionAsync(
    { accuracy: Location.Accuracy.High, timeInterval: 15000, distanceInterval: 0 },
    (l) => {
      api("driver/location", {
        body: {
          points: [{
            lat: l.coords.latitude,
            lng: l.coords.longitude,
            heading: l.coords.heading ?? null,
            speed: l.coords.speed ?? null,
            accuracy: l.coords.accuracy ?? null,
            at: new Date(l.timestamp).toISOString(),
          }],
        },
      }).catch(() => {});
    },
  );
}

export async function stopTracking() {
  if (await Location.hasStartedLocationUpdatesAsync(LOCATION_TASK).catch(() => false)) {
    await Location.stopLocationUpdatesAsync(LOCATION_TASK);
  }
}

export async function currentPosition() {
  const fg = await Location.requestForegroundPermissionsAsync();
  if (!fg.granted) return null;
  const pos = await Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.Balanced });
  return { lat: pos.coords.latitude, lng: pos.coords.longitude };
}
