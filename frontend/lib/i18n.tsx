"use client";
import Link from "next/link";
import { createContext, useContext, useMemo, type ComponentProps, type ReactNode } from "react";
import type { Locale } from "./locales";
import type { Text } from "./types";

type T = (key: string, vars?: Record<string, string | number>) => string;
type Ctx = { locale: Locale; t: T; pick: (m?: Text | null) => string; href: (path: string) => string; num: (n: number) => string; date: (d?: string | null, withTime?: boolean) => string; money: (minor: number, currency: string) => string };
const I18n = createContext<Ctx | null>(null);

export function I18nProvider({ locale, messages, timeZone, children }: { locale: Locale; messages: Record<string, string>; timeZone?: string; children: ReactNode }) {
  const value = useMemo<Ctx>(() => {
    const num = (n: number) => new Intl.NumberFormat(locale).format(n);
    return {
      locale,
      t: (key, vars = {}) => (messages[key] ?? key).replace(/\{(\w+)\}/g, (_, k) => (typeof vars[k] === "number" ? num(vars[k] as number) : String(vars[k] ?? ""))),
      pick: (m) => m?.[locale] ?? (locale === "bn" ? m?.en : (m?.en ?? m?.bn)) ?? Object.values(m ?? {})[0] ?? "",
      href: (p) => `/${locale}${p === "/" ? "" : p}`,
      num,
      date: (d, withTime) => (d ? new Intl.DateTimeFormat(locale, { dateStyle: "medium", ...(withTime ? { timeStyle: "short" as const } : {}), timeZone: timeZone || "Asia/Dhaka" }).format(new Date(d)) : ""),
      money: (minor, currency) => ({ BDT: "৳", USD: "$" }[currency] ?? `${currency} `) + new Intl.NumberFormat(locale, { minimumFractionDigits: minor % 100 ? 2 : 0 }).format(minor / 100),
    };
  }, [locale, messages, timeZone]);
  return <I18n.Provider value={value}>{children}</I18n.Provider>;
}

export const useI18n = () => useContext(I18n)!;

/** Link that keeps the current language. */
export function A({ href, ...p }: Omit<ComponentProps<typeof Link>, "href"> & { href: string }) {
  const { href: h } = useI18n();
  return <Link href={/^(https?:|mailto:|#)/.test(href) ? href : h(href)} {...p} />;
}
