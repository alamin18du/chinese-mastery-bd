"use client";
import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useMemo, useState } from "react";
import { Badge, Button, ErrorBox, Input, LinkButton, Loading, Modal, PageHead, Table, useToast } from "@/components/ui";
import { api, useApi } from "@/lib/api";
import { useAuth, useErrorText, useMember } from "@/lib/auth";
import { A, useI18n } from "@/lib/i18n";
import type { Plan } from "@/lib/types";

type Plans = { data: Plan[]; gateways: Record<string, string[]> };
const INTERVALS = ["monthly", "quarterly", "yearly"];

export function PlanCards({ data, compact }: { data: Plans; compact?: boolean }) {
  const { t, pick, locale, money, href } = useI18n();
  const { user } = useAuth();
  const router = useRouter();
  const [interval, setInterval] = useState("monthly");
  const [currency, setCurrency] = useState(locale === "bn" ? "BDT" : "USD");
  const [buy, setBuy] = useState<Plan>();
  useEffect(() => { if (user) setCurrency(user.profile.currency); }, [user]);
  const choose = (p: Plan) => user ? setBuy(p) : router.push(`${href("/register")}?next=${encodeURIComponent(href("/pricing"))}`);
  const toggle = (items: string[], value: string, set: (v: string) => void, label: string, name: (v: string) => string) => <div role="group" aria-label={label} className="flex overflow-hidden rounded-lg border border-line bg-surface">{items.map((x) => <button key={x} type="button" aria-pressed={x === value} onClick={() => set(x)} className={`min-h-11 px-4 font-semibold ${x === value ? "bg-brand text-brand-ink" : "text-muted hover:text-ink"}`}>{name(x)}</button>)}</div>;
  return (
    <>
      <div className="mb-6 flex flex-wrap gap-3">{toggle(INTERVALS, interval, setInterval, t("price.period"), (x) => t(`price.${x}`))}{toggle(["BDT", "USD"], currency, setCurrency, t("price.currency"), (x) => (x === "BDT" ? "৳ BDT" : "$ USD"))}</div>
      <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
        {data.data.map((p) => {
          const price = p.prices.find((x) => x.currency === currency && x.interval === interval);
          const mine = user?.plan.code === p.code;
          return (
            <section key={p.code} className={`card flex flex-col p-5 ${p.code === "premium" ? "border-2 border-brand" : ""}`}>
              <h3 className="flex items-center justify-between text-xl">{p.name}{mine && <Badge tone="brand">{t("price.current")}</Badge>}</h3>
              <p className="mt-1 min-h-12 text-sm text-muted">{pick(p.summary)}</p>
              <p className="mt-3"><span className="font-head text-4xl font-extrabold tabular-nums">{price ? money(price.amount, currency) : "–"}</span>{p.rank > 0 && <span className="text-sm text-muted"> {t(`price.per.${interval}`)}</span>}</p>
              <ul className="mt-4 flex-1 space-y-2 text-sm">{(p.features[locale] ?? p.features.en ?? []).slice(0, compact ? 4 : 99).map((f) => <li key={f} className="flex gap-2"><span aria-hidden className="text-brand">✓</span>{f}</li>)}</ul>
              <div className="mt-5">{p.rank === 0 ? !user && <LinkButton href="/register" variant="secondary" className="w-full">{t("nav.register")}</LinkButton> : price && <Button className="w-full" variant={p.code === "premium" ? "primary" : "secondary"} onClick={() => choose(p)}>{mine ? t("price.renew") : t("price.choose", { plan: p.name })}</Button>}</div>
            </section>
          );
        })}
      </div>
      <p className="mt-4 text-sm text-muted">{t("price.noAuto")} <A href="/refund-policy" className="underline">{t("nav.refund-policy")}</A></p>
      {buy && <Checkout plan={buy} price={buy.prices.find((x) => x.currency === currency && x.interval === interval)!} gateways={data.gateways[currency] ?? []} onClose={() => setBuy(undefined)} />}
    </>
  );
}

function Checkout({ plan, price, gateways, onClose }: { plan: Plan; price: Plan["prices"][0]; gateways: string[]; onClose: () => void }) {
  const { t, money } = useI18n();
  const text = useErrorText();
  const [gateway, setGateway] = useState(gateways[0] ?? "");
  const [coupon, setCoupon] = useState("");
  const [applied, setApplied] = useState<{ code: string; discount: number; total: number }>();
  const [error, setError] = useState("");
  const [busy, setBusy] = useState("");
  // One key per choice: pressing twice opens the same payment, changing the coupon opens a new one.
  const key = useMemo(() => crypto.randomUUID(), [price.id, gateway, applied?.code]);   // eslint-disable-line react-hooks/exhaustive-deps
  const total = applied?.total ?? price.amount;
  const run = async (what: string, f: () => Promise<void>) => { setBusy(what); setError(""); try { await f(); } catch (e) { setError(text(e)); setBusy(""); } };
  return (
    <Modal open onClose={onClose} title={t("checkout.title", { plan: plan.name })}>
      <dl className="space-y-1"><div className="flex justify-between"><dt>{plan.name}, {t(`price.${price.interval}`)}</dt><dd className="tabular-nums">{money(price.amount, price.currency)}</dd></div>{applied && <div className="flex justify-between text-brand"><dt>{applied.code}</dt><dd className="tabular-nums">−{money(applied.discount, price.currency)}</dd></div>}<div className="flex justify-between border-t border-line pt-2 text-lg font-bold"><dt>{t("checkout.total")}</dt><dd className="tabular-nums">{money(total, price.currency)}</dd></div></dl>
      <form className="mt-4 flex items-end gap-2" onSubmit={(e) => { e.preventDefault(); run("coupon", async () => { const r = await api<{ discount: number; total: number }>("/billing/coupon", "POST", { price_id: price.id, coupon }); setApplied({ code: coupon.trim().toUpperCase(), ...r }); setBusy(""); }); }}><div className="flex-1"><Input label={t("checkout.coupon")} value={coupon} onChange={(e) => { setCoupon(e.target.value); setApplied(undefined); }} /></div><Button type="submit" variant="secondary" disabled={!coupon.trim()} busy={busy === "coupon"}>{t("checkout.apply")}</Button></form>
      {total > 0 && (gateways.length ? <fieldset className="mt-4"><legend className="text-sm font-semibold">{t("checkout.method")}</legend>{gateways.map((g) => <label key={g} className="mt-2 flex min-h-12 items-center gap-3 rounded-lg border border-line px-3"><input type="radio" name="gateway" checked={gateway === g} onChange={() => setGateway(g)} className="size-4 accent-[var(--brand)]" />{t(`gateway.${g}`)}</label>)}</fieldset> : <p className="mt-4 rounded-lg bg-gold-soft p-3">{t("checkout.noMethod")}</p>)}
      {error && <p role="alert" className="mt-3 text-seal">{error}</p>}
      <Button className="mt-5 w-full" disabled={total > 0 && !gateway} busy={busy === "pay"} onClick={() => run("pay", async () => { location.assign((await api<{ redirect: string }>("/billing/checkout", "POST", { price_id: price.id, gateway: gateway || "none", coupon: applied?.code, idempotency_key: key })).redirect); })}>{total > 0 ? t("checkout.pay", { amount: money(total, price.currency) }) : t("checkout.activate")}</Button>
      <p className="mt-3 text-sm text-muted">{t("checkout.note")}</p>
    </Modal>
  );
}

export function PricingPage({ data }: { data: Plans }) {
  const { t } = useI18n();
  const r = useApi<Plans>("/plans", data);
  return <><PageHead title={t("nav.pricing")}>{t("price.intro")}</PageHead><PlanCards data={r.data!} /></>;
}

type Pay = { reference: string; status: string; gateway: string; plan: string; interval: string; currency: string; subtotal: number; discount: number; total: number; invoice_number: string | null; transaction_id: string | null; created_at: string; paid_at: string | null; access_until: string | null; refunded: number };
const tone = (s: string) => (s === "paid" || s === "active" ? "brand" : ["failed", "refunded", "expired"].includes(s) ? "seal" : "gold") as "brand" | "seal" | "gold";

export function BillingPage() {
  const user = useMember();
  const { t, date, money } = useI18n();
  const toast = useToast();
  const text = useErrorText();
  const { refresh } = useAuth();
  const [stop, setStop] = useState<{ id: number; ends_at: string }>();
  const r = useApi<{ subscriptions: { id: number; plan: string; status: string; starts_at: string; ends_at: string; origin: string }[]; payments: Pay[] }>(user ? "/billing" : null);
  if (!user || (!r.data && !r.error)) return <Loading />;
  if (!r.data) return <ErrorBox error={r.error} retry={r.reload} />;
  return (
    <>
      <PageHead title={t("nav.billing")} />
      <section className="card flex flex-wrap items-center justify-between gap-4 p-5"><div><p className="text-muted">{t("bill.current")}</p><p className="font-head text-3xl font-bold">{user.plan.name}</p>{user.plan.ends_at && <p>{t(user.plan.status === "cancelled" ? "bill.endsCancelled" : "bill.ends", { date: date(user.plan.ends_at) })}</p>}</div><LinkButton href="/pricing">{user.plan.code === "free" ? t("locked.cta") : t("bill.change")}</LinkButton></section>
      <h2 className="mt-10 mb-3 text-2xl">{t("bill.subscriptions")}</h2>
      {r.data.subscriptions.length ? <Table caption={t("bill.subscriptions")} head={[t("bill.plan"), t("bill.status"), t("bill.from"), t("bill.to"), ""]} rows={r.data.subscriptions.map((s) => [`${s.plan}${s.origin !== "payment" ? ` (${t(`origin.${s.origin}`)})` : ""}`, <Badge key="s" tone={tone(s.status)}>{t(`status.${s.status}`)}</Badge>, date(s.starts_at), date(s.ends_at), s.status === "active" && <Button key="c" small variant="quiet" onClick={() => setStop(s)}>{t("bill.cancel")}</Button>])} /> : <p className="text-muted">{t("bill.noSubscriptions")}</p>}
      <h2 className="mt-10 mb-3 text-2xl">{t("bill.payments")}</h2>
      {r.data.payments.length ? <Table caption={t("bill.payments")} head={[t("common.date"), t("bill.plan"), t("bill.amount"), t("bill.status"), ""]} rows={r.data.payments.map((p) => [date(p.created_at), `${p.plan}, ${t(`price.${p.interval}`)}`, money(p.total, p.currency), <Badge key="s" tone={tone(p.status)}>{t(`status.${p.status}`)}</Badge>, p.invoice_number ? <A key="i" href={`/billing/invoice/${p.reference}`} className="font-semibold text-brand underline">{t("bill.receipt")}</A> : p.gateway === "manual" && p.status === "pending" && <A key="m" href={`/billing/manual?ref=${p.reference}`} className="font-semibold text-brand underline">{t("bill.finish")}</A>])} /> : <p className="text-muted">{t("bill.noPayments")}</p>}
      <Modal open={!!stop} onClose={() => setStop(undefined)} title={t("bill.cancelTitle")}><p>{stop && t("bill.cancelText", { date: date(stop.ends_at) })}</p><div className="mt-5 flex justify-end gap-3"><Button variant="secondary" onClick={() => setStop(undefined)}>{t("bill.keep")}</Button><Button variant="danger" onClick={async () => { try { await api(`/billing/subscriptions/${stop!.id}/cancel`, "POST"); toast(t("bill.cancelled")); setStop(undefined); r.reload(); refresh(); } catch (e) { toast(text(e), true); } }}>{t("bill.cancel")}</Button></div></Modal>
    </>
  );
}

function usePayment(ref: string | null) {
  const user = useMember();
  return useApi<{ data: Pay & { customer: { name: string; email: string }; seller: Record<string, string>; instructions: string | null } }>(user && ref ? `/billing/payments/${ref}` : null);
}
export function PaymentResult() {
  const { t, date } = useI18n();
  const { refresh } = useAuth();
  const ref = useSearchParams().get("ref");
  const r = usePayment(ref);
  const s = r.data?.data.status;
  useEffect(() => { if (s === "paid") refresh(); }, [s, refresh]);
  // The provider's own notice can arrive a little after the browser does.
  useEffect(() => { if (s !== "pending") return; const x = setInterval(r.reload, 4000); const stop = setTimeout(() => clearInterval(x), 60000); return () => { clearInterval(x); clearTimeout(stop); }; }, [s, r.reload]);
  if (!ref) return <ErrorBox error={null} />;
  if (!r.data) return r.error ? <ErrorBox error={r.error} retry={r.reload} /> : <Loading />;
  const p = r.data.data;
  const kind = p.status === "paid" ? "paid" : ["pending", "awaiting_review"].includes(p.status) ? p.status : "failed";
  return <div className="card mx-auto max-w-lg p-8 text-center" aria-live="polite"><h1 className="text-3xl">{t(`result.${kind}`)}</h1><p className="mt-2 text-muted">{t(`result.${kind}Text`, { plan: p.plan, date: date(p.access_until) })}</p><div className="mt-6 flex flex-wrap justify-center gap-3">{kind === "paid" ? <><LinkButton href="/dashboard">{t("result.learn")}</LinkButton><LinkButton variant="secondary" href={`/billing/invoice/${p.reference}`}>{t("bill.receipt")}</LinkButton></> : <LinkButton href={kind === "failed" ? "/pricing" : "/billing"}>{t(kind === "failed" ? "result.again" : "nav.billing")}</LinkButton>}</div></div>;
}
export function ManualPayment() {
  const { t, money } = useI18n();
  const ref = useSearchParams().get("ref");
  const r = usePayment(ref);
  const text = useErrorText();
  const router = useRouter();
  const { href } = useI18n();
  const [f, setF] = useState({ transaction_id: "", sender: "" });
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  if (!r.data) return r.error ? <ErrorBox error={r.error} retry={r.reload} /> : <Loading />;
  const p = r.data.data;
  return (
    <div className="mx-auto max-w-lg"><PageHead title={t("manual.title")} /><div className="card p-5"><p className="font-head text-3xl font-bold">{money(p.total, p.currency)}</p><p className="mt-3 whitespace-pre-line">{p.instructions}</p></div>
      <form className="mt-6 space-y-4" onSubmit={async (e) => { e.preventDefault(); setBusy(true); setError(""); try { await api(`/billing/payments/${p.reference}/manual`, "POST", f); router.push(`${href("/billing/result")}?ref=${p.reference}`); } catch (x) { setError(text(x)); setBusy(false); } }}><Input label={t("manual.sender")} required value={f.sender} onChange={(e) => setF({ ...f, sender: e.target.value })} /><Input label={t("manual.transaction")} required value={f.transaction_id} error={error} onChange={(e) => setF({ ...f, transaction_id: e.target.value })} /><p className="text-sm text-muted">{t("manual.note")}</p><Button type="submit" busy={busy}>{t("manual.send")}</Button></form></div>
  );
}
export function SandboxPage() {
  const { t } = useI18n();
  const q = useSearchParams();
  const link = (k: string) => { const u = q.get(k) ?? ""; return u.startsWith("/api/v1/payments/sandbox/return?") ? u : "#"; };
  return <div className="card mx-auto max-w-lg p-8 text-center"><h1 className="text-3xl">{t("sandbox.title")}</h1><p className="mt-2 text-muted">{t("sandbox.text")}</p><div className="mt-6 flex flex-wrap justify-center gap-3"><a href={link("paid")} className="inline-flex min-h-11 items-center rounded-lg bg-brand px-5 font-semibold text-brand-ink">{t("sandbox.pay")}</a><a href={link("failed")} className="inline-flex min-h-11 items-center rounded-lg border border-line px-5 font-semibold">{t("sandbox.fail")}</a><a href={link("cancelled")} className="inline-flex min-h-11 items-center rounded-lg border border-line px-5 font-semibold">{t("sandbox.cancel")}</a></div></div>;
}
export function Invoice({ reference }: { reference: string }) {
  const { t, date, money } = useI18n();
  const r = usePayment(reference);
  if (!r.data) return r.error ? <ErrorBox error={r.error} retry={r.reload} /> : <Loading />;
  const p = r.data.data;
  const s = p.seller ?? {};
  return (
    <div className="mx-auto max-w-2xl"><div className="card p-8">
      <div className="flex flex-wrap justify-between gap-4"><div><h1 className="text-3xl">{t("invoice.title")}</h1><p>{p.invoice_number}</p></div><div className="text-right text-sm"><p className="font-semibold">{s.name}</p>{["address", "email", "phone", "tax_id"].map((k) => s[k] && <p key={k}>{s[k]}</p>)}</div></div>
      <dl className="mt-6 grid gap-3 sm:grid-cols-2">{[[t("invoice.to"), `${p.customer.name}, ${p.customer.email}`], [t("common.date"), date(p.paid_at)], [t("checkout.method"), t(`gateway.${p.gateway}`)], [t("invoice.transaction"), p.transaction_id]].map(([k, v]) => <div key={k}><dt className="text-sm text-muted">{k}</dt><dd className="break-all">{v}</dd></div>)}</dl>
      <div className="mt-6"><Table caption={t("invoice.title")} head={[t("invoice.item"), t("bill.amount")]} rows={[[`Chinese Mastery BD ${p.plan}, ${t(`price.${p.interval}`)}`, money(p.subtotal, p.currency)], ...(p.discount ? [[t("invoice.discount"), `−${money(p.discount, p.currency)}`]] : []), ...(p.refunded ? [[t("invoice.refunded"), `−${money(p.refunded, p.currency)}`]] : []), [<strong key="t">{t("checkout.total")}</strong>, <strong key="v">{money(p.total - p.refunded, p.currency)}</strong>]]} /></div>
    </div><Button className="no-print mt-4" variant="secondary" onClick={() => print()}>{t("invoice.print")}</Button></div>
  );
}
