import type { Locale } from "./locales";
export type P<T extends string = never> = { params: Promise<{ locale: Locale } & Record<T, string>> };
