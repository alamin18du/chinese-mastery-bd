"use client";
import QRCode from "qrcode";
import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState, type FormEvent, type ReactNode } from "react";
import { Area, Badge, Button, Check, ErrorBox, Input, LinkButton, Loading, Modal, PageHead, Select, State, useToast } from "@/components/ui";
import { api, ApiError, useApi } from "@/lib/api";
import { useAuth, useErrorText } from "@/lib/auth";
import { A, useI18n } from "@/lib/i18n";
import { LOCALE_NAMES, LOCALES } from "@/lib/locales";
import type { Text, User } from "@/lib/types";

/** Form state with the server's message shown under the field it belongs to. */
function useForm(send: () => Promise<void>) {
  const text = useErrorText();
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [general, setGeneral] = useState("");
  const submit = async (e?: FormEvent) => {
    e?.preventDefault();
    setBusy(true); setErrors({}); setGeneral("");
    try { await send(); } catch (x) {
      if (x instanceof ApiError && Object.keys(x.errors).length) setErrors(x.errors); else setGeneral(text(x));
    }
    setBusy(false);
  };
  return { busy, submit, err: (k: string) => errors[k]?.[0], general: general && <p role="alert" className="rounded-lg bg-seal-soft p-3 text-seal">{general}</p> };
}
const Box = ({ title, children }: { title: string; children: ReactNode }) => <div className="card mx-auto max-w-md p-6 sm:p-8"><h1 className="mb-5 text-3xl">{title}</h1>{children}</div>;

/** Only addresses on this site are followed after signing in. */
function useNext() {
  const q = useSearchParams().get("next");
  const { href } = useI18n();
  return q && /^\/(?![/\\])/.test(q) ? q : href("/dashboard");
}

export function LoginPage() {
  const { t } = useI18n();
  const { user, setUser } = useAuth();
  const router = useRouter();
  const next = useNext();
  const [f, setF] = useState({ email: "", password: "", remember: true });
  const [two, setTwo] = useState(false);
  const [code, setCode] = useState("");
  const done = (u: User) => { setUser(u); router.replace(next); };
  const form = useForm(async () => { const r = await api<{ user?: User; two_factor?: boolean }>("/auth/login", "POST", f); if (r.user) done(r.user); else setTwo(true); });
  const second = useForm(async () => done((await api<{ user: User }>("/auth/two-factor", "POST", { code })).user));
  useEffect(() => { if (user) router.replace(next); }, [user, next, router]);
  if (two) return <Box title={t("auth.twoTitle")}><form onSubmit={second.submit} className="space-y-4"><p className="text-muted">{t("auth.twoText")}</p><Input label={t("auth.code")} value={code} onChange={(e) => setCode(e.target.value)} autoComplete="one-time-code" autoFocus error={second.err("code")} />{second.general}<Button type="submit" className="w-full" busy={second.busy}>{t("nav.signIn")}</Button></form></Box>;
  return (
    <Box title={t("nav.signIn")}><form onSubmit={form.submit} className="space-y-4">
      <Input label={t("auth.email")} type="email" autoComplete="email" required value={f.email} onChange={(e) => setF({ ...f, email: e.target.value })} error={form.err("email")} />
      <Input label={t("auth.password")} type="password" autoComplete="current-password" required value={f.password} onChange={(e) => setF({ ...f, password: e.target.value })} error={form.err("password")} />
      <div className="flex items-center justify-between"><Check label={t("auth.remember")} checked={f.remember} onChange={(e) => setF({ ...f, remember: e.target.checked })} /><A href="/forgot-password" className="text-sm font-semibold text-brand underline">{t("auth.forgot")}</A></div>
      {form.general}<Button type="submit" className="w-full" busy={form.busy}>{t("nav.signIn")}</Button></form><p className="mt-5 text-center">{t("auth.noAccount")} <A href="/register" className="font-semibold text-brand underline">{t("nav.register")}</A></p></Box>
  );
}

const COUNTRIES = "BD IN PK NP LK CN TW HK MY SG ID TH VN PH JP KR AE SA QA KW OM BH TR GB IE FR DE IT ES PT NL BE CH AT SE NO DK FI PL RU US CA MX BR AR AU NZ ZA NG KE EG".split(" ");
export const useCountries = () => { const { locale } = useI18n(); const n = new Intl.DisplayNames([locale], { type: "region" }); return COUNTRIES.map((c) => [c, n.of(c)!] as const); };

export function RegisterPage() {
  const { t, locale, href } = useI18n();
  const { setUser } = useAuth();
  const router = useRouter();
  const q = useSearchParams();
  const countries = useCountries();
  const [f, setF] = useState({ name: "", email: "", password: "", password_confirmation: "", country: "BD", level: 1, referral: q.get("ref") ?? "", accept_terms: false });
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF({ ...f, [k]: e.target.value });
  const form = useForm(async () => { setUser((await api<{ user: User }>("/auth/register", "POST", { ...f, level: +f.level, referral: f.referral || null, locale, timezone: Intl.DateTimeFormat().resolvedOptions().timeZone })).user); router.replace(href("/verify-email")); });
  return (
    <Box title={t("nav.register")}><form onSubmit={form.submit} className="space-y-4">
      <Input label={t("auth.name")} autoComplete="name" required value={f.name} onChange={set("name")} error={form.err("name")} />
      <Input label={t("auth.email")} type="email" autoComplete="email" required value={f.email} onChange={set("email")} error={form.err("email")} />
      <Input label={t("auth.password")} type="password" autoComplete="new-password" required minLength={8} hint={t("auth.passwordHint")} value={f.password} onChange={set("password")} error={form.err("password")} />
      <Input label={t("auth.passwordAgain")} type="password" autoComplete="new-password" required value={f.password_confirmation} onChange={set("password_confirmation")} />
      <div className="grid grid-cols-2 gap-3"><Select label={t("auth.country")} value={f.country} onChange={set("country")}>{countries.map(([c, n]) => <option key={c} value={c}>{n}</option>)}</Select><Select label={t("auth.startLevel")} value={f.level} onChange={set("level") as never}>{[1, 2, 3].map((n) => <option key={n} value={n}>HSK {n}</option>)}</Select></div>
      <Input label={t("auth.referral")} value={f.referral} onChange={set("referral")} error={form.err("referral")} />
      <Check required label={<>{t("auth.accept")} <A href="/terms" className="underline">{t("nav.terms")}</A>, <A href="/privacy" className="underline">{t("nav.privacy")}</A></>} checked={f.accept_terms} onChange={(e) => setF({ ...f, accept_terms: e.target.checked })} />
      {form.general}<Button type="submit" className="w-full" busy={form.busy}>{t("auth.create")}</Button></form><p className="mt-5 text-center">{t("auth.haveAccount")} <A href="/login" className="font-semibold text-brand underline">{t("nav.signIn")}</A></p></Box>
  );
}

export function VerifyPage() {
  const { t } = useI18n();
  const { user, refresh } = useAuth();
  const link = useSearchParams().get("link");
  const toast = useToast();
  const text = useErrorText();
  const [state, setState] = useState<"wait" | "ok" | "bad">("wait");
  useEffect(() => {
    if (!link) return;
    if (!link.startsWith("/api/v1/auth/verify-email/")) return setState("bad");
    api(link.replace("/api/v1", "")).then(() => { setState("ok"); refresh(); }).catch(() => setState("bad"));
  }, [link, refresh]);
  if (state === "ok" || user?.verified) return <Box title={t("verify.done")}><p className="mb-5 text-muted">{t("verify.doneText")}</p><LinkButton href="/dashboard">{t("verify.start")}</LinkButton></Box>;
  if (link && state === "wait") return <Loading rows={1} />;
  return <Box title={t(state === "bad" ? "verify.bad" : "verify.title")}><p className="text-muted">{state === "bad" ? t("verify.badText") : t("verify.text", { email: user?.email ?? "" })}</p>{user ? <Button className="mt-5" variant="secondary" onClick={async () => { try { await api("/auth/resend-verification", "POST"); toast(t("verify.sent")); } catch (e) { toast(text(e), true); } }}>{t("verify.resend")}</Button> : <LinkButton href="/login" className="mt-5">{t("nav.signIn")}</LinkButton>}</Box>;
}

export function ForgotPage() {
  const { t } = useI18n();
  const [email, setEmail] = useState("");
  const [sent, setSent] = useState(false);
  const form = useForm(async () => { await api("/auth/forgot-password", "POST", { email }); setSent(true); });
  return <Box title={t("auth.forgotTitle")}>{sent ? <p>{t("auth.forgotSent")}</p> : <form onSubmit={form.submit} className="space-y-4"><Input label={t("auth.email")} type="email" autoComplete="email" required value={email} onChange={(e) => setEmail(e.target.value)} error={form.err("email")} />{form.general}<Button type="submit" busy={form.busy}>{t("auth.sendLink")}</Button></form>}</Box>;
}
export function ResetPage() {
  const { t } = useI18n();
  const q = useSearchParams();
  const [f, setF] = useState({ password: "", password_confirmation: "" });
  const [done, setDone] = useState(false);
  const form = useForm(async () => { await api("/auth/reset-password", "POST", { ...f, token: q.get("token"), email: q.get("email") }); setDone(true); });
  return <Box title={t("auth.resetTitle")}>{done ? <><p className="mb-4">{t("auth.resetDone")}</p><LinkButton href="/login">{t("nav.signIn")}</LinkButton></> : <form onSubmit={form.submit} className="space-y-4"><Input label={t("auth.newPassword")} type="password" autoComplete="new-password" required hint={t("auth.passwordHint")} value={f.password} onChange={(e) => setF({ ...f, password: e.target.value })} error={form.err("password") ?? form.err("email")} /><Input label={t("auth.passwordAgain")} type="password" autoComplete="new-password" required value={f.password_confirmation} onChange={(e) => setF({ ...f, password_confirmation: e.target.value })} />{form.general}<Button type="submit" busy={form.busy}>{t("common.save")}</Button></form>}</Box>;
}

export function ProfilePage() {
  const { t } = useI18n();
  const { user } = useAuth();
  if (!user) return user === null ? <ErrorBox error={new ApiError(401, "")} /> : <Loading />;
  return <><PageHead title={t("nav.profile")} /><div className="grid items-start gap-6 lg:grid-cols-2"><Details key={user.id} user={user} /><div className="space-y-6"><PasswordCard /><TwoFactor user={user} />{user.verified && <><Referral /><Certificates /></>}<Remove /></div></div></>;
}
function Details({ user }: { user: User }) {
  const { t } = useI18n();
  const { setUser } = useAuth();
  const toast = useToast();
  const countries = useCountries();
  const [f, setF] = useState({ name: user.name, locale: user.locale, level: user.profile.level ?? 1, country: user.profile.country ?? "BD", timezone: user.profile.timezone, currency: user.profile.currency, daily_goal: user.profile.daily_goal, new_cards_per_day: user.profile.new_cards_per_day, bio: user.profile.bio ?? "" });
  const set = (k: keyof typeof f, number?: boolean) => (e: { target: { value: string } }) => setF({ ...f, [k]: number ? +e.target.value : e.target.value });
  const form = useForm(async () => { setUser((await api<{ user: User }>("/auth/profile", "PATCH", f)).user); toast(t("profile.saved")); });
  const zones = Intl.supportedValuesOf("timeZone");
  return (
    <form onSubmit={form.submit} className="card space-y-4 p-5"><h2 className="text-2xl">{t("profile.details")}</h2>
      <Input label={t("auth.name")} required value={f.name} onChange={set("name")} error={form.err("name")} /><p className="text-sm"><span className="font-semibold">{t("auth.email")}:</span> {user.email} {user.verified ? <Badge tone="brand">{t("profile.verified")}</Badge> : <Badge tone="gold">{t("profile.unverified")}</Badge>}</p>
      <div className="grid gap-4 sm:grid-cols-2">
        <Select label={t("profile.level")} value={f.level} onChange={set("level", true)}>{[1, 2, 3].map((n) => <option key={n} value={n}>HSK {n}</option>)}</Select><Select label={t("profile.mailLanguage")} value={f.locale} onChange={set("locale")}>{LOCALES.map((l) => <option key={l} value={l}>{LOCALE_NAMES[l]}</option>)}</Select>
        <Input label={t("profile.goal")} type="number" min={5} max={500} value={f.daily_goal} onChange={set("daily_goal", true)} hint={t("profile.goalHint")} error={form.err("daily_goal")} /><Input label={t("profile.newCards")} type="number" min={0} max={100} value={f.new_cards_per_day} onChange={set("new_cards_per_day", true)} error={form.err("new_cards_per_day")} />
        <Select label={t("auth.country")} value={f.country} onChange={set("country")}>{countries.map(([c, n]) => <option key={c} value={c}>{n}</option>)}</Select><Select label={t("price.currency")} value={f.currency} onChange={set("currency")}><option>BDT</option><option>USD</option></Select>
      </div>
      <Select label={t("profile.timezone")} value={f.timezone} onChange={set("timezone")}>{!zones.includes(f.timezone) && <option>{f.timezone}</option>}{zones.map((z) => <option key={z}>{z}</option>)}</Select>
      <Area label={t("profile.bio")} maxLength={500} value={f.bio} onChange={set("bio")} />{form.general}<Button type="submit" busy={form.busy}>{t("common.save")}</Button></form>
  );
}
function PasswordCard() {
  const { t } = useI18n();
  const toast = useToast();
  const empty = { current_password: "", password: "", password_confirmation: "" };
  const [f, setF] = useState(empty);
  const form = useForm(async () => { await api("/auth/password", "POST", f); setF(empty); toast(t("profile.passwordSaved")); });
  return <form onSubmit={form.submit} className="card space-y-4 p-5"><h2 className="text-2xl">{t("profile.password")}</h2><Input label={t("auth.currentPassword")} type="password" autoComplete="current-password" required value={f.current_password} onChange={(e) => setF({ ...f, current_password: e.target.value })} error={form.err("current_password")} /><Input label={t("auth.newPassword")} type="password" autoComplete="new-password" required hint={t("auth.passwordHint")} value={f.password} onChange={(e) => setF({ ...f, password: e.target.value })} error={form.err("password")} /><Input label={t("auth.passwordAgain")} type="password" autoComplete="new-password" required value={f.password_confirmation} onChange={(e) => setF({ ...f, password_confirmation: e.target.value })} />{form.general}<Button type="submit" variant="secondary" busy={form.busy}>{t("profile.changePassword")}</Button></form>;
}
export function TwoFactor({ user }: { user: User }) {
  const { t } = useI18n();
  const { refresh } = useAuth();
  const toast = useToast();
  const [password, setPassword] = useState("");
  const [setup, setSetup] = useState<{ secret: string; qr: string }>();
  const [code, setCode] = useState("");
  const [codes, setCodes] = useState<string[]>();
  const begin = useForm(async () => {
    if (user.two_factor) { await api("/auth/two-factor/disable", "POST", { password }); toast(t("two.off")); setPassword(""); return refresh(); }
    const r = await api<{ secret: string; uri: string }>("/auth/two-factor/setup", "POST", { password });
    setSetup({ secret: r.secret, qr: await QRCode.toDataURL(r.uri, { width: 200, margin: 1 }) });
  });
  const confirm = useForm(async () => { setCodes((await api<{ recovery_codes: string[] }>("/auth/two-factor/confirm", "POST", { code })).recovery_codes); setSetup(undefined); setPassword(""); });
  return (
    <section className="card space-y-4 p-5"><h2 className="flex items-center gap-3 text-2xl">{t("two.title")} {user.two_factor && <Badge tone="brand">{t("two.on")}</Badge>}</h2><p className="text-muted">{t("two.text")}</p>
      {codes ? <div className="space-y-3"><p className="font-semibold">{t("two.codes")}</p><ul className="grid grid-cols-2 gap-1 rounded-lg bg-sunken p-3 font-mono">{codes.map((c) => <li key={c}>{c}</li>)}</ul><Button onClick={() => { setCodes(undefined); refresh(); }}>{t("two.stored")}</Button></div>
        : setup ? <form onSubmit={confirm.submit} className="space-y-4"><p>{t("two.scan")}</p><img src={setup.qr} alt={t("two.qr")} width={200} height={200} className="rounded bg-white" /><p className="text-sm break-all">{t("two.key")}: <code>{setup.secret}</code></p><Input label={t("auth.code")} inputMode="numeric" autoComplete="one-time-code" value={code} onChange={(e) => setCode(e.target.value)} error={confirm.err("code")} />{confirm.general}<Button type="submit" busy={confirm.busy}>{t("two.confirm")}</Button></form>
          : <form onSubmit={begin.submit} className="space-y-4"><Input label={t("auth.currentPassword")} type="password" autoComplete="current-password" required value={password} onChange={(e) => setPassword(e.target.value)} error={begin.err("password")} />{begin.general}<Button type="submit" variant="secondary" busy={begin.busy}>{t(user.two_factor ? "two.turnOff" : "two.turnOn")}</Button></form>}
    </section>
  );
}
function Referral() {
  const { t, locale } = useI18n();
  const toast = useToast();
  const r = useApi<{ code: string; reward_days: number; signed_up: number; rewarded: number; days_earned: number }>("/me/referrals");
  return <State of={r} rows={1}>{(d) => { const link = `${location.origin}/${locale}/register?ref=${d.code}`; return <section className="card space-y-3 p-5"><h2 className="text-2xl">{t("ref.title")}</h2><p className="text-muted">{d.reward_days ? t("ref.text", { days: d.reward_days }) : t("ref.plain")}</p><div className="flex items-end gap-2"><div className="flex-1"><Input label={t("ref.link")} readOnly value={link} onFocus={(e) => e.target.select()} /></div><Button variant="secondary" onClick={async () => { try { await navigator.clipboard.writeText(link); toast(t("ref.copied")); } catch { toast(t("ref.copyFail"), true); } }}>{t("ref.copy")}</Button></div><p className="text-sm">{t("ref.stats", { signed: d.signed_up, days: d.days_earned })}</p></section>; }}</State>;
}
type Cert = { serial: string; holder: string; course: Text; level: number; issued_at: string };
function Certificates() {
  const { t, pick, date } = useI18n();
  const r = useApi<{ data: Cert[] }>("/me/certificates");
  if (!r.data?.data.length) return null;
  return <section className="card p-5"><h2 className="text-2xl">{t("cert.mine")}</h2><ul className="mt-2">{r.data.data.map((c) => <li key={c.serial}><A href={`/certificates/${c.serial}`} className="flex min-h-11 items-center justify-between font-semibold text-brand underline"><span>{pick(c.course)}</span><span>{date(c.issued_at)}</span></A></li>)}</ul></section>;
}
export function CertificatePage({ serial }: { serial: string }) {
  const { t, pick, date } = useI18n();
  const r = useApi<{ data: Cert }>(`/certificates/${encodeURIComponent(serial)}`);
  return <State of={r}>{({ data: c }) => <div className="mx-auto max-w-3xl"><div className="relative overflow-hidden rounded-xl border-4 border-double border-brand bg-surface p-8 text-center sm:p-14"><p className="font-head text-xl font-bold">Chinese Mastery BD</p><h1 className="mt-6 text-4xl">{t("cert.title")}</h1><p className="mt-6 text-muted">{t("cert.for")}</p><p className="mt-1 font-head text-4xl font-bold">{c.holder}</p><p className="mt-6">{t("cert.text", { course: pick(c.course) })}</p><p className="mt-6">{date(c.issued_at)}</p><p className="mt-2 text-sm text-muted">{t("cert.serial")}: {c.serial}</p><p className="mx-auto mt-6 max-w-md border-t border-line pt-3 text-sm text-muted">{t("cert.notice")}</p></div><Button className="no-print mt-4" variant="secondary" onClick={() => print()}>{t("invoice.print")}</Button></div>}</State>;
}
function Remove() {
  const { t, href } = useI18n();
  const { setUser } = useAuth();
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const [password, setPassword] = useState("");
  const form = useForm(async () => { await api("/auth/account", "DELETE", { password }); setUser(null); router.replace(href("/")); });
  return <section className="card border-seal/40 p-5"><h2 className="text-2xl">{t("remove.title")}</h2><p className="mt-1 text-muted">{t("remove.text")}</p><Button variant="danger" className="mt-3" onClick={() => setOpen(true)}>{t("remove.button")}</Button><Modal open={open} onClose={() => setOpen(false)} title={t("remove.title")}><form onSubmit={form.submit} className="space-y-4"><p>{t("remove.confirm")}</p><Input label={t("auth.currentPassword")} type="password" autoComplete="current-password" required value={password} onChange={(e) => setPassword(e.target.value)} error={form.err("password")} />{form.general}<div className="flex justify-end gap-3"><Button variant="secondary" onClick={() => setOpen(false)}>{t("common.cancel")}</Button><Button type="submit" variant="danger" busy={form.busy}>{t("remove.button")}</Button></div></form></Modal></section>;
}
