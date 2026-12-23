"use client";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { Suspense, useEffect, useRef, useState } from "react";
import { useApi } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { A, useI18n } from "@/lib/i18n";
import { LOCALE_NAMES, LOCALES } from "@/lib/locales";
import type { Text } from "@/lib/types";
import { Button, LinkButton } from "./ui";

const LEARN = ["vocabulary", "grammar", "hanzi", "pinyin", "reading", "listening", "speaking", "writing"];
const MAIN = ["courses", "dictionary", "flashcards", "exams", "pricing"];

export function Logo() {
  return <span className="flex items-center gap-2"><span aria-hidden className="grid size-9 place-items-center rounded-md bg-seal font-zh text-lg font-bold text-surface">中</span><span className="font-head text-lg leading-none font-bold whitespace-nowrap">Chinese Mastery <span className="text-brand">BD</span></span></span>;
}

function LanguageInner() {
  const { locale, t } = useI18n();
  const path = usePathname();
  const q = useSearchParams().toString();
  return (
    <select aria-label={t("nav.language")} value={locale} className="min-h-11 rounded-lg border border-line bg-surface px-2 text-sm" onChange={(e) => {
      document.cookie = `locale=${e.target.value}; path=/; max-age=31536000; samesite=lax`;
      // A full load, so that the page language and fonts change as well.
      location.assign(path.replace(`/${locale}`, `/${e.target.value}`) + (q ? `?${q}` : ""));
    }}>
      {LOCALES.map((l) => <option key={l} value={l} lang={l}>{LOCALE_NAMES[l]}</option>)}
    </select>
  );
}
export const Language = () => <Suspense><LanguageInner /></Suspense>;

export function ThemeButton() {
  const { t } = useI18n();
  return (
    <button type="button" aria-label={t("nav.theme")} title={t("nav.theme")} className="grid size-11 place-items-center rounded-lg border border-line bg-surface" onClick={() => {
      const d = document.documentElement;
      const next = d.dataset.theme === "dark" ? "light" : "dark";
      d.dataset.theme = next;
      try { localStorage.setItem("theme", next); } catch { /* the choice lasts for this visit */ }
    }}>
      <svg viewBox="0 0 24 24" className="size-5" fill="currentColor" aria-hidden><path d="M12 3a9 9 0 1 0 9 9 7 7 0 0 1-9-9z" /></svg>
    </button>
  );
}

export function Header({ beta }: { beta?: boolean }) {
  const { t, pick, href } = useI18n();
  const { user, signOut } = useAuth();
  const path = usePathname();
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const learn = useRef<HTMLDetailsElement>(null);
  const news = useApi<{ data: { id: number; title: Text; body: Text }[] }>("/announcements");
  useEffect(() => { setOpen(false); if (learn.current) learn.current.open = false; }, [path]);
  const on = (p: string) => path.startsWith(href(`/${p}`));
  const link = (p: string) => <A key={p} href={`/${p}`} aria-current={on(p) ? "page" : undefined} className={`flex min-h-11 items-center rounded-lg px-3 font-semibold hover:bg-brand-soft ${on(p) ? "text-brand" : ""}`}>{t(`nav.${p}`)}</A>;
  const account = user === undefined ? <span className="h-11 w-24" /> : user ? (
    <>
      {user.permissions.includes("admin.access") && <LinkButton href="/admin" variant="secondary" small>{t("nav.admin")}</LinkButton>}
      <LinkButton href="/dashboard" small>{t("nav.dashboard")}</LinkButton>
      <Button variant="quiet" small onClick={async () => { await signOut(); router.push(href("/")); }}>{t("nav.signOut")}</Button>
    </>
  ) : (
    <>
      <LinkButton href="/login" variant="quiet" small>{t("nav.signIn")}</LinkButton>
      <LinkButton href="/register" small>{t("nav.register")}</LinkButton>
    </>
  );
  return (
    <>
      <a href="#main" className="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded focus:bg-surface focus:p-3">{t("nav.skip")}</a>
      <header className="no-print sticky top-0 z-40 border-b border-line bg-surface">
        <div className="mx-auto flex h-16 max-w-6xl items-center gap-2 px-4">
          <A href="/" aria-label="Chinese Mastery BD"><Logo /></A>
          <nav aria-label={t("nav.main")} className="ml-4 hidden items-center text-sm lg:flex">
            {link("courses")}
            <details ref={learn} className="relative" onBlur={(e) => { if (!e.currentTarget.contains(e.relatedTarget)) e.currentTarget.open = false; }}>
              <summary className="flex min-h-11 list-none items-center rounded-lg px-3 font-semibold hover:bg-brand-soft">{t("nav.learn")} <span aria-hidden className="ml-1 text-xs">▾</span></summary>
              <div className="absolute left-0 w-56 rounded-xl border border-line bg-surface p-2 shadow-lg">{LEARN.map(link)}</div>
            </details>
            {MAIN.slice(1).map(link)}
          </nav>
          <div className="ml-auto hidden items-center gap-2 lg:flex"><Language /><ThemeButton />{account}</div>
          <button type="button" className="ml-auto grid size-11 place-items-center rounded-lg border border-line lg:hidden" aria-expanded={open} aria-controls="menu" aria-label={t("nav.menu")} onClick={() => setOpen(!open)}>
            <svg viewBox="0 0 24 24" className="size-6" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden>{open ? <path d="M6 6l12 12M18 6L6 18" /> : <path d="M4 7h16M4 12h16M4 17h16" />}</svg>
          </button>
        </div>
        {open && (
          <div id="menu" className="max-h-[calc(100dvh-4rem)] overflow-y-auto border-t border-line p-4 lg:hidden">
            <nav aria-label={t("nav.main")} className="grid grid-cols-2 gap-1">{[...MAIN, ...LEARN].map(link)}</nav>
            <div className="mt-4 flex flex-wrap items-center gap-2 border-t border-line pt-4"><Language /><ThemeButton />{account}</div>
          </div>
        )}
      </header>
      {beta && <p className="no-print bg-gold-soft px-4 py-2 text-center text-sm text-gold-ink">{t("beta.notice")} <A href="/about" className="font-semibold underline">{t("beta.more")}</A></p>}
      {news.data?.data.map((a) => <div key={a.id} className="no-print border-b border-line bg-brand-soft px-4 py-2 text-center text-sm"><strong>{pick(a.title)}</strong> {pick(a.body)}</div>)}
      {user && !user.verified && !on("verify-email") && <p className="bg-seal-soft px-4 py-2 text-center text-sm">{t("verify.banner")} <A href="/verify-email" className="font-semibold underline">{t("verify.open")}</A></p>}
    </>
  );
}

export function Footer({ email }: { email?: string }) {
  const { t, num } = useI18n();
  const col = (title: string, links: string[]) => (
    <div><p className="font-head font-bold">{title}</p><ul className="mt-2">{links.map((l) => <li key={l}><A href={`/${l}`} className="inline-flex min-h-9 items-center text-muted hover:text-brand">{t(`nav.${l}`)}</A></li>)}</ul></div>
  );
  return (
    <footer className="no-print mt-20 border-t border-line bg-surface">
      <div className="mx-auto grid max-w-6xl gap-8 px-4 py-10 sm:grid-cols-2 lg:grid-cols-4">
        <div><Logo /><p className="mt-3 text-muted">{t("site.tagline")}</p></div>
        {col(t("nav.learn"), ["courses", "vocabulary", "grammar", "reading", "listening"])}
        {col(t("nav.practise"), ["flashcards", "exams", "dictionary", "speaking", "hanzi"])}
        {col(t("nav.company"), ["about", "blog", "pricing", "terms", "privacy", "refund-policy"])}
      </div>
      <div className="border-t border-line px-4 py-4 text-center text-sm text-muted">
        <p>{t("site.disclaimer")}</p>
        <p className="mt-1">© {num(new Date().getFullYear()).replace(/[,،]/g, "")} Chinese Mastery BD {email && <>· <a href={`mailto:${email}`} className="underline">{email}</a></>}</p>
      </div>
    </footer>
  );
}

/** Loads visitor statistics only when an ID is set and the visitor agreed. */
export function Consent({ id }: { id?: string }) {
  const { t } = useI18n();
  const [choice, setChoice] = useState<string | null>("wait");
  useEffect(() => { try { setChoice(localStorage.getItem("analytics")); } catch { setChoice("no"); } }, []);
  useEffect(() => {
    if (!id || choice !== "yes") return;
    const w = window as unknown as { dataLayer: unknown[] };
    w.dataLayer = w.dataLayer ?? [];
    const gtag = (...a: unknown[]) => w.dataLayer.push(a);
    gtag("js", new Date());
    gtag("config", id, { anonymize_ip: true });
    const s = document.createElement("script");
    s.async = true;
    s.src = `https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(id)}`;
    document.head.append(s);
  }, [id, choice]);
  if (!id || choice) return null;
  const save = (v: string) => { try { localStorage.setItem("analytics", v); } catch { /* asked again next time */ } setChoice(v); };
  return <div role="region" aria-label={t("consent.title")} className="no-print fixed inset-x-4 bottom-4 z-40 mx-auto max-w-lg rounded-xl border border-line bg-surface p-4 shadow-lg"><p>{t("consent.text")}</p><div className="mt-3 flex gap-2"><Button small onClick={() => save("yes")}>{t("consent.yes")}</Button><Button small variant="secondary" onClick={() => save("no")}>{t("consent.no")}</Button></div></div>;
}
