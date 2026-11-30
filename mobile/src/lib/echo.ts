import Echo from "laravel-echo";
import * as PusherModule from "pusher-js/react-native";
import { API_URL } from "./config";
import { storage } from "./storage";

// pusher-js 8.6's React Native bundle sets `module.exports.Pusher` (a named export), while
// older builds export the class itself — accept either shape.
type PusherClass = typeof import("pusher-js/react-native").default;
const mod = PusherModule as unknown as { Pusher?: PusherClass; default?: PusherClass | { Pusher?: PusherClass } };
const Pusher = (mod.Pusher ??
  (typeof mod.default === "function" ? mod.default : mod.default?.Pusher)) as PusherClass;

let instance: Echo<"reverb"> | null = null;

/** Reverb WebSockets; private channels are authorised with the same Bearer token as the API. */
export function echo(): Echo<"reverb"> | null {
  const key = process.env.EXPO_PUBLIC_REVERB_APP_KEY;
  if (!key) return null;
  if (instance) return instance;

  const tls = process.env.EXPO_PUBLIC_REVERB_SCHEME === "https";
  const port = Number(process.env.EXPO_PUBLIC_REVERB_PORT ?? 8090);

  const client = new Pusher(key, {
    wsHost: process.env.EXPO_PUBLIC_REVERB_HOST ?? "10.0.2.2",
    wsPort: port,
    wssPort: port,
    forceTLS: tls,
    enabledTransports: ["ws", "wss"],
    cluster: "",
    authorizer: (channel) => ({
      authorize: async (socketId, callback) => {
        try {
          const { access } = await storage.tokens();
          const res = await fetch(`${API_URL}/api/v1/broadcasting/auth`, {
            method: "POST",
            headers: { "Content-Type": "application/json", Accept: "application/json", Authorization: `Bearer ${access}` },
            body: JSON.stringify({ socket_id: socketId, channel_name: channel.name }),
          });
          if (!res.ok) throw new Error(`auth ${res.status}`);
          callback(null, await res.json());
        } catch (e) {
          callback(e as Error, null);
        }
      },
    }),
  });

  instance = new Echo({ broadcaster: "reverb", key, client });

  return instance;
}

export function disconnectEcho() {
  instance?.disconnect();
  instance = null;
}
