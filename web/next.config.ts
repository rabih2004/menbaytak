import type { NextConfig } from "next";

const backend = new URL(process.env.BACKEND_URL ?? "http://127.0.0.1:8010");
const cdn = process.env.NEXT_PUBLIC_CDN_URL ? new URL(process.env.NEXT_PUBLIC_CDN_URL) : null;

const nextConfig: NextConfig = {
  // Interactive marketplace: classic request-time rendering, with public pages cached via fetch revalidation.
  cacheComponents: false,
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
  images: {
    remotePatterns: [
      { protocol: backend.protocol.replace(":", "") as "http" | "https", hostname: backend.hostname, port: backend.port, pathname: "/storage/**" },
      { protocol: "http", hostname: "localhost", port: backend.port, pathname: "/storage/**" },
      ...(cdn ? [{ protocol: cdn.protocol.replace(":", "") as "http" | "https", hostname: cdn.hostname, pathname: "/**" }] : []),
    ],
  },
  async headers() {
    return [
      {
        source: "/:path*",
        headers: [
          { key: "X-Content-Type-Options", value: "nosniff" },
          { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
          { key: "X-Frame-Options", value: "SAMEORIGIN" },
          { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=(self)" },
        ],
      },
    ];
  },
};

export default nextConfig;
