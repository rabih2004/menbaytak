import { useEffect, useRef } from "react";
import { Platform, View, type StyleProp, type ViewStyle } from "react-native";
import MapView, { Marker, Polyline, PROVIDER_GOOGLE } from "react-native-maps";
import { colors, radius } from "@/lib/theme";

export type Pin = { id: string; lat: number; lng: number; kind: "kitchen" | "home" | "driver"; title?: string };

const pinColor = { kitchen: colors.brand600, home: colors.ink, driver: colors.olive600 };
const BEIRUT = { latitude: 33.8938, longitude: 35.5018 };

/**
 * Google Maps on both platforms (keys from .env at build time).
 * Pass `draggable` for an address picker, or `pins` + `route` for tracking.
 */
export function AppMap({
  pins = [],
  route,
  draggable,
  onMove,
  style,
}: {
  pins?: Pin[];
  route?: { lat: number; lng: number }[];
  draggable?: { lat: number; lng: number };
  onMove?: (p: { lat: number; lng: number }) => void;
  style?: StyleProp<ViewStyle>;
}) {
  const ref = useRef<MapView>(null);
  const first = draggable ?? pins[0];

  // Keep every pin in view when they change (tracking)
  const key = pins.map((p) => `${p.id}:${p.lat.toFixed(4)},${p.lng.toFixed(4)}`).join("|");
  useEffect(() => {
    if (!draggable && pins.length > 1) {
      ref.current?.fitToCoordinates(pins.map((p) => ({ latitude: p.lat, longitude: p.lng })), {
        edgePadding: { top: 60, bottom: 60, left: 60, right: 60 },
        animated: true,
      });
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key]);

  useEffect(() => {
    if (draggable) ref.current?.animateCamera({ center: { latitude: draggable.lat, longitude: draggable.lng } });
  }, [draggable]);

  return (
    <View style={[{ height: 240, borderRadius: radius.lg, overflow: "hidden", backgroundColor: colors.sand }, style]}>
      <MapView
        ref={ref}
        // Google Maps on Android; Apple Maps on iPhone (free, no key, and works in Expo Go)
        provider={Platform.OS === "android" ? PROVIDER_GOOGLE : undefined}
        style={{ flex: 1 }}
        initialRegion={{ ...(first ? { latitude: first.lat, longitude: first.lng } : BEIRUT), latitudeDelta: 0.02, longitudeDelta: 0.02 }}
        onPress={draggable ? (e) => onMove?.({ lat: e.nativeEvent.coordinate.latitude, lng: e.nativeEvent.coordinate.longitude }) : undefined}
        showsUserLocation={!!draggable}
        toolbarEnabled={false}
      >
        {pins.map((p) => (
          <Marker key={p.id} coordinate={{ latitude: p.lat, longitude: p.lng }} pinColor={pinColor[p.kind]} title={p.title} />
        ))}
        {draggable && (
          <Marker
            draggable
            coordinate={{ latitude: draggable.lat, longitude: draggable.lng }}
            pinColor={colors.brand600}
            onDragEnd={(e) => onMove?.({ lat: e.nativeEvent.coordinate.latitude, lng: e.nativeEvent.coordinate.longitude })}
          />
        )}
        {route && route.length > 1 && (
          <Polyline coordinates={route.map((r) => ({ latitude: r.lat, longitude: r.lng }))} strokeColor={colors.brand600} strokeWidth={4} lineDashPattern={[8, 8]} />
        )}
      </MapView>
    </View>
  );
}
