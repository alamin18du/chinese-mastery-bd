import "@fontsource-variable/noto-sans";
import "@fontsource-variable/noto-sans-bengali";
import "@fontsource-variable/noto-sans-sc";
import "@fontsource-variable/anek-bangla";
import "../globals.css";
import type { Metadata, Viewport } from "next";
import { notFound } from "next/navigation";
import type { ReactNode } from "react";
import { ToastProvider } from "@/components/ui";
import { AuthProvider } from "@/lib/auth";
import { I18nProvider } from "@/lib/i18n";
import { LOCALES, type Locale } from "@/lib/locales";
import { messages, SITE } from "@/lib/server";

export const metadata: Metadata = { metadataBase: new URL(SITE), title: { default: "Chinese Mastery BD", template: "%s | Chinese Mastery BD" } };
export const viewport: Viewport = { themeColor: [{ media: "(prefers-color-scheme: light)", color: "#ffffff" }, { media: "(prefers-color-scheme: dark)", color: "#15201b" }] };
// Vercel cannot reach the API while it builds, so there each page is made and kept on its first visit.
export const generateStaticParams = () => (process.env.VERCEL ? [] : LOCALES.map((locale) => ({ locale })));

// Runs before the first paint, so a dark page never flashes white.
const theme = `try{var t=localStorage.getItem("theme")}catch(e){}document.documentElement.dataset.theme=t||(matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light")`;

export default async function Layout({ children, params }: { children: ReactNode; params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!LOCALES.includes(locale as Locale)) notFound();
  return (
    <html lang={locale} suppressHydrationWarning>
      <head><script dangerouslySetInnerHTML={{ __html: theme }} /></head>
      <body>
        <I18nProvider locale={locale as Locale} messages={await messages(locale as Locale)}>
          <ToastProvider><AuthProvider>{children}</AuthProvider></ToastProvider>
        </I18nProvider>
      </body>
    </html>
  );
}
