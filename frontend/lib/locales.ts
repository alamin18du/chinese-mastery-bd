export const LOCALES = ["en", "bn", "zh-CN", "zh-TW"] as const;
export type Locale = (typeof LOCALES)[number];
export const DEFAULT_LOCALE: Locale = "en";
export const LOCALE_NAMES: Record<Locale, string> = { en: "English", bn: "বাংলা", "zh-CN": "简体中文", "zh-TW": "繁體中文" };
