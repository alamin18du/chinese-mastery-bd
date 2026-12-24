import "server-only";
import { createHash } from "node:crypto";
import { cache } from "react";
import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { LOCALES, type Locale } from "./locales";

const API = (process.env.API_INTERNAL_URL ?? "http://localhost:8000").replace(/\/$/, "");
const onVercel = process.env.VERCEL_PROJECT_PRODUCTION_URL;
export const SITE = (process.env.NEXT_PUBLIC_SITE_URL ?? (onVercel ? `https://${onVercel}` : "http://localhost:3000")).replace(/\/$/, "");
// On Vercel both services work the key out from APP_SECRET. The API does the same in backend/deploy/start.sh.
const KEY = process.env.INTERNAL_API_KEY ?? (process.env.APP_SECRET ? createHash("sha256").update(`internal:${process.env.APP_SECRET}`).digest("hex") : "");

/** What a visitor who is not signed in may see. Personal data is always loaded later, in the browser. */
export const guest = cache(async <T,>(path: string, seconds = 300): Promise<T | null> => {
  const r = await fetch(`${API}/api/v1${path}`, {
    headers: { Accept: "application/json", "X-Internal-Key": KEY },
    next: { revalidate: seconds },
  });
  if (r.status === 404) return null;
  if (!r.ok) throw new Error(`API ${r.status} for ${path}`);
  return r.json();
});

export async function guestOr404<T>(path: string): Promise<T> {
  return (await guest<T>(path)) ?? notFound();
}

export async function messages(locale: Locale): Promise<Record<string, string>> {
  return (await import(`../messages/${locale}.json`)).default;
}

export async function serverT(locale: Locale) {
  const m = await messages(locale);
  return (key: string, vars: Record<string, string | number> = {}) => (m[key] ?? key).replace(/\{(\w+)\}/g, (_, k) => String(vars[k] ?? ""));
}

export const pickText = (map: Record<string, string> | undefined, locale: Locale) =>
  map?.[locale] ?? (locale === "bn" ? map?.en : (map?.en ?? map?.bn)) ?? Object.values(map ?? {})[0] ?? "";

export function meta(locale: Locale, path: string, title: string, description: string, extra: Metadata = {}): Metadata {
  const url = `${SITE}/${locale}${path}`;
  return {
    title,
    description: description.slice(0, 160),
    alternates: { canonical: url, languages: { ...Object.fromEntries(LOCALES.map((l) => [l, `${SITE}/${l}${path}`])), "x-default": `${SITE}/en${path}` } },
    openGraph: { title, description: description.slice(0, 200), url, siteName: "Chinese Mastery BD", locale: locale.replace("-", "_"), type: "website", images: [`${SITE}/og.png`] },
    twitter: { card: "summary_large_image" },
    ...extra,
  };
}
