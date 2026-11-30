"use client";

import Echo from "laravel-echo";
import Pusher from "pusher-js";

let instance: Echo<"reverb"> | null = null;

/**
 * Reverb WebSocket client. Private channels are authorised through the BFF,
 * which attaches the httpOnly token. Returns null when Reverb isn't configured.
 */
export function echo(): Echo<"reverb"> | null {
  if (typeof window === "undefined" || !process.env.NEXT_PUBLIC_REVERB_APP_KEY) return null;
  if (instance) return instance;

  (window as unknown as { Pusher: typeof Pusher }).Pusher = Pusher;

  instance = new Echo({
    broadcaster: "reverb",
    key: process.env.NEXT_PUBLIC_REVERB_APP_KEY,
    wsHost: process.env.NEXT_PUBLIC_REVERB_HOST ?? "localhost",
    wsPort: Number(process.env.NEXT_PUBLIC_REVERB_PORT ?? 8080),
    wssPort: Number(process.env.NEXT_PUBLIC_REVERB_PORT ?? 443),
    forceTLS: process.env.NEXT_PUBLIC_REVERB_SCHEME === "https",
    enabledTransports: ["ws", "wss"],
    authorizer: (channel: { name: string }) => ({
      authorize: (socketId: string, callback: (error: Error | null, data: { auth: string; channel_data?: string } | null) => void) => {
        fetch("/api/bff/broadcasting/auth", {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json" },
          body: JSON.stringify({ socket_id: socketId, channel_name: channel.name }),
        })
          .then((r) => (r.ok ? r.json() : Promise.reject(new Error(`auth ${r.status}`))))
          .then((data) => callback(null, data))
          .catch((e) => callback(e, null));
      },
    }),
  });

  return instance;
}
