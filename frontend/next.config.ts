import type { NextConfig } from "next";

const api = process.env.API_INTERNAL_URL ?? "http://localhost:8000";
const media = process.env.NEXT_PUBLIC_MEDIA_ORIGIN ?? "";

const csp = [
  "default-src 'self'",
  `script-src 'self' 'unsafe-inline' https://www.googletagmanager.com${process.env.NODE_ENV === "development" ? " 'unsafe-eval'" : ""}`,
  "style-src 'self' 'unsafe-inline'",
  `img-src 'self' data: ${media}`,
  `media-src 'self' blob: ${media}`,
  "font-src 'self'",
  "connect-src 'self' https://*.google-analytics.com",
  "frame-ancestors 'none'",
  "base-uri 'self'",
  "form-action 'self'",
].join("; ");

const config: NextConfig = {
  // On Vercel, vercel.json sends /api and /sanctum to the API, so the website neither packs nor forwards anything itself.
  output: process.env.VERCEL ? undefined : "standalone",
  poweredByHeader: false,
  // The browser only ever talks to this website. API calls, files and cookies pass through it.
  async rewrites() {
    if (process.env.VERCEL) return [];
    return ["/api/:path*", "/sanctum/:path*", "/storage/:path*"].map((source) => ({ source, destination: `${api}${source}` }));
  },
  async headers() {
    return [
      {
        source: "/:path*",
        headers: [
          { key: "Content-Security-Policy", value: csp },
          { key: "X-Content-Type-Options", value: "nosniff" },
          { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
          { key: "Permissions-Policy", value: "camera=(), geolocation=(), microphone=(self)" },
        ],
      },
    ];
  },
};

export default config;
