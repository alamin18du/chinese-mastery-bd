"use client";
import { usePathname, useRouter } from "next/navigation";
import { createContext, useContext, useEffect, useState, type ReactNode } from "react";
import { Language, Logo, ThemeButton } from "@/components/shell";
import { Area, Badge, Button, Check, Empty, ErrorBox, Input, Loading, Modal, PageHead, Pager, Select, State, Table, useToast } from "@/components/ui";
import { api, ApiError, useApi } from "@/lib/api";
import { useAuth, useErrorText } from "@/lib/auth";
import { A, useI18n } from "@/lib/i18n";
import type { Page } from "@/lib/types";
import { TwoFactor } from "./account";
import { SearchBox, useFilters } from "./words";

type Field = { name: string; type: string; required: boolean; options?: string[] | Record<string, string>; ref?: string };
type Resource = { group: string; title: string; columns: string[]; content: boolean; upload: boolean; fields: Field[]; text: Record<string, "text" | "textarea">; nested: Record<string, Field[]> };
type Schema = { locales: string[]; resources: Record<string, Resource> };
const SchemaContext = createContext<Schema>({ locales: [], resources: {} });

/** Labels come from the message files. A field added later shows its own name until it is translated. */
function useLabel() {
  const { t } = useI18n();
  return (kind: "f" | "r" | "o" | "status", key: string) => { const id = `${kind}.${key}`; const s = t(id); return s === id ? key.replaceAll("_", " ") : s; };
}

const OTHER: [string, string, string][] = [["users", "users.manage", "people"], ["roles", "users.manage", "people"], ["payments", "billing.view", "business"], ["subscriptions", "billing.view", "business"], ["import", "import.run", "tools"], ["reports", "reports.view", "tools"], ["settings", "settings.manage", "tools"], ["logs", "logs.view", "tools"]];
const GROUPS = ["curriculum", "courses", "content", "exams", "people", "business", "site", "tools"];

export function AdminShell({ children }: { children: ReactNode }) {
  const { t, href } = useI18n();
  const { user, signOut } = useAuth();
  const router = useRouter();
  const path = usePathname();
  const allowed = !!user?.permissions.includes("admin.access");
  const ready = allowed;
  const schema = useApi<Schema>(ready ? "/admin/schema" : null);
  const [open, setOpen] = useState(false);
  const label = useLabel();
  useEffect(() => { if (user === null) router.replace(`${href("/login")}?next=${encodeURIComponent(path)}`); }, [user, router, href, path]);
  useEffect(() => setOpen(false), [path]);
  if (user === undefined || user === null) return <div className="p-8"><Loading /></div>;
  if (!allowed) return <div className="mx-auto max-w-lg p-8"><Empty title={t("admin.denied")}><A href="/dashboard" className="text-brand underline">{t("nav.dashboard")}</A></Empty></div>;
  const needs2fa = schema.error?.code === "two_factor_setup_required";
  const items = GROUPS.map((g) => ({ g, list: [...Object.entries(schema.data?.resources ?? {}).filter(([, r]) => r.group === g).map(([k]) => ({ href: `/admin/${k}`, name: label("r", k) })), ...OTHER.filter(([, p, x]) => x === g && user.permissions.includes(p)).map(([k]) => ({ href: `/admin/${k}`, name: t(`admin.${k}`) }))] })).filter((x) => x.list.length);
  const link = (h: string, name: string) => <A key={h} href={h} aria-current={path === href(h) || (h !== "/admin" && path.startsWith(`${href(h)}/`)) ? "page" : undefined} className="flex min-h-9 items-center rounded px-2 text-sm hover:bg-brand-soft aria-[current=page]:bg-brand-soft aria-[current=page]:font-semibold aria-[current=page]:text-brand">{name}</A>;
  return (
    <SchemaContext.Provider value={schema.data ?? { locales: [], resources: {} }}>
      <header className="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-line bg-surface px-4"><button type="button" className="size-11 text-2xl lg:hidden" aria-expanded={open} aria-label={t("nav.menu")} onClick={() => setOpen(!open)}>☰</button><A href="/admin"><Logo /></A><Badge>{t("nav.admin")}</Badge><div className="ml-auto flex items-center gap-2"><span className="hidden sm:block"><Language /></span><ThemeButton /><A href="/" className="hidden text-sm font-semibold text-brand underline sm:block">{t("admin.site")}</A><Button small variant="quiet" onClick={signOut}>{t("nav.signOut")}</Button></div></header>
      <div className="lg:grid lg:grid-cols-[15rem_1fr]">
        <nav aria-label={t("nav.admin")} className={`${open ? "block" : "hidden"} border-r border-line bg-surface p-3 lg:sticky lg:top-16 lg:block lg:h-[calc(100dvh-4rem)] lg:overflow-y-auto`}>{link("/admin", t("admin.overview"))}{items.map(({ g, list }) => <div key={g} className="mt-3"><p className="px-2 text-xs font-semibold text-muted">{t(`group.${g}`)}</p>{list.map((x) => link(x.href, x.name))}</div>)}</nav>
        <main id="main" className="min-w-0 p-4 md:p-8">{needs2fa ? <div className="max-w-lg"><PageHead title={t("admin.twoTitle")}>{t("admin.twoText")}</PageHead><TwoFactor user={user} />{user.two_factor && <Button className="mt-4" onClick={schema.reload}>{t("admin.enter")}</Button>}</div> : schema.data ? children : schema.error ? <ErrorBox error={schema.error} retry={schema.reload} /> : <Loading />}</main>
      </div>
    </SchemaContext.Provider>
  );
}

const Stat = ({ name, value, href }: { name: string; value: ReactNode; href?: string }) => { const body = <><p className="font-head text-3xl font-bold tabular-nums">{value}</p><p className="text-sm text-muted">{name}</p></>; return href ? <A href={href} className="card p-4 hover:border-brand">{body}</A> : <div className="card p-4">{body}</div>; };
function Bars({ title, data }: { title: string; data: { day: string; count: number }[] }) {
  const { date, num } = useI18n();
  const max = Math.max(1, ...data.map((x) => x.count));
  return <section className="card p-4"><h2 className="text-lg">{title}</h2><div className="mt-3 flex h-28 items-end gap-1" role="img" aria-label={`${title}: ${num(data.reduce((a, b) => a + b.count, 0))}`}>{data.map((x) => <span key={x.day} title={`${date(x.day)}: ${x.count}`} className={`flex-1 rounded-t ${x.count ? "bg-brand" : "bg-sunken"}`} style={{ height: `${Math.max(2, (x.count / max) * 104)}px` }} />)}</div><p className="mt-1 flex justify-between text-xs text-muted"><span>{date(data[0].day)}</span><span>{date(data.at(-1)!.day)}</span></p></section>;
}
type Day = { day: string; count: number };
export function AdminOverview() {
  const { t, num, money } = useI18n();
  const r = useApi<{ users: Record<string, number>; subscribers: number; revenue_30d: Record<string, number>; payments_waiting: number; content: Record<string, { total: number; unreviewed: number; waiting: number }>; signups: Day[]; activity: Day[] }>("/admin/overview");
  return <><PageHead title={t("admin.overview")} /><State of={r}>{(d) => <div className="space-y-6"><div className="grid grid-cols-2 gap-3 lg:grid-cols-4"><Stat name={t("stat.users")} value={num(d.users.total)} href="/admin/users" /><Stat name={t("stat.new")} value={num(d.users.new_7d)} /><Stat name={t("stat.active")} value={num(d.users.active_7d)} /><Stat name={t("stat.subscribers")} value={num(d.subscribers)} href="/admin/subscriptions" /><Stat name={t("stat.revenue")} value={Object.entries(d.revenue_30d).map(([c, n]) => money(n, c)).join(" + ") || num(0)} href="/admin/reports" /><Stat name={t("stat.waiting")} value={num(d.payments_waiting)} href="/admin/payments?status=awaiting_review" />{(["words", "grammar"] as const).map((k) => <Stat key={k} name={t(`stat.${k}`, { total: d.content[k].total })} value={num(d.content[k].unreviewed)} href={`/admin/${k}?reviewed=0&status=published`} />)}</div><div className="grid gap-4 lg:grid-cols-2"><Bars title={t("stat.signups")} data={d.signups} /><Bars title={t("stat.learners")} data={d.activity} /></div></div>}</State></>;
}

const options = (f: Field) => Array.isArray(f.options) ? f.options.map((o) => [o, o]) : Object.entries(f.options ?? {});
const statusTone = (s: unknown) => (["published", "paid", "active", "committed", "approved"].includes(s as string) ? "brand" : ["review", "awaiting_review", "pending", "cancelled", "previewed"].includes(s as string) ? "gold" : ["failed", "refunded", "suspended", "expired"].includes(s as string) ? "seal" : "plain") as "brand" | "gold" | "seal" | "plain";

export function RecordList({ name }: { name: string }) {
  const { t, num, date } = useI18n();
  const label = useLabel();
  const toast = useToast();
  const text = useErrorText();
  const schema = useContext(SchemaContext);
  const { user } = useAuth();
  const { q, set } = useFilters();
  const res = schema.resources[name];
  const r = useApi<Page<Record<string, unknown> & { id: number; reviewed: boolean | null }>>(res ? `/admin/records/${name}?${q}` : null);
  const levels = useApi<{ data: { id: number; label: string }[] }>(res ? "/admin/records/levels/options" : null);
  const [picked, setPicked] = useState<number[]>([]);
  useEffect(() => setPicked([]), [r.data]);
  if (!res) return <Empty title={t("admin.notFound")} />;
  const has = (n: string) => res.fields.some((f) => f.name === n);
  const cell = (c: string, v: unknown) => v === null || v === undefined ? "–" : c === "status" ? <Badge tone={statusTone(v)}>{label("status", String(v))}</Badge> : typeof v === "boolean" ? (v ? t("common.yes") : t("common.no")) : c === "level_id" ? levels.data?.data.find((l) => l.id === v)?.label ?? String(v) : /_at$/.test(c) ? date(v as string, true) : String(v).slice(0, 80);
  const move = async (to: string) => { try { const x = await api<{ done: number; skipped: number }>(`/admin/records/${name}/transition`, "POST", { ids: picked, to }); toast(t("admin.moved", { done: x.done, skipped: x.skipped })); r.reload(); } catch (e) { toast(text(e), true); } };
  const steps = [["review", "content.edit"], ["approved", "content.review"], ["published", "content.publish"], ["verify", "content.review"], ["archived", "content.publish"]].filter(([, p]) => user!.permissions.includes(p));
  return (
    <>
      <div className="flex flex-wrap items-start justify-between gap-3"><PageHead title={label("r", name)} />{res.upload ? <UploadAudio onDone={r.reload} /> : <A href={`/admin/${name}/new`} className="inline-flex min-h-11 items-center rounded-lg bg-brand px-5 font-semibold text-brand-ink">{t("admin.add")}</A>}</div>
      <SearchBox label={t("filter.search")} value={q.get("q") ?? ""} onSearch={(v) => set({ q: v })} />
      <div className="mt-3 grid grid-cols-2 gap-3 md:grid-cols-4">
        {has("level_id") && <Select label={label("f", "level_id")} value={q.get("level_id") ?? ""} onChange={(e) => set({ level_id: e.target.value })}><option value="">{t("filter.all")}</option>{levels.data?.data.map((l) => <option key={l.id} value={l.id}>{l.label}</option>)}</Select>}
        {(res.content || has("status")) && <Select label={label("f", "status")} value={q.get("status") ?? ""} onChange={(e) => set({ status: e.target.value })}><option value="">{t("filter.all")}</option>{["draft", "review", "approved", "published", "archived"].map((s) => <option key={s} value={s}>{label("status", s)}</option>)}</Select>}
        {res.content && <Select label={t("admin.checked")} value={q.get("reviewed") ?? ""} onChange={(e) => set({ reviewed: e.target.value })}><option value="">{t("filter.all")}</option><option value="0">{t("review.pending")}</option><option value="1">{t("review.done")}</option></Select>}
        {["type", "kind", "skill"].filter(has).map((n) => { const f = res.fields.find((x) => x.name === n)!; return f.options && <Select key={n} label={label("f", n)} value={q.get(n) ?? ""} onChange={(e) => set({ [n]: e.target.value })}><option value="">{t("filter.all")}</option>{options(f).map(([v, l]) => <option key={v} value={v}>{label("o", l)}</option>)}</Select>; })}
      </div>
      {picked.length > 0 && <div className="mt-4 flex flex-wrap items-center gap-2 rounded-lg bg-brand-soft p-3"><span className="font-semibold">{t("admin.selected", { n: picked.length })}</span>{steps.map(([s]) => <Button key={s} small variant="secondary" onClick={() => move(s)}>{t(`step.${s}`)}</Button>)}</div>}
      <div className="mt-4"><State of={r}>{(d) => <><p className="mb-2 text-sm text-muted">{t("filter.found", { n: d.meta.total })}</p>{d.data.length ? <Table caption={label("r", name)} head={[...(res.content ? [<input key="all" type="checkbox" className="size-5" aria-label={t("admin.selectAll")} checked={picked.length === d.data.length} onChange={(e) => setPicked(e.target.checked ? d.data.map((x) => x.id) : [])} />] : []), ...res.columns.map((c) => label("f", c)), ...(res.content ? [t("admin.checked")] : []), ""]} rows={d.data.map((row) => [...(res.content ? [<input key="p" type="checkbox" className="size-5" aria-label={`${t("admin.select")} ${row.id}`} checked={picked.includes(row.id)} onChange={(e) => setPicked(e.target.checked ? [...picked, row.id] : picked.filter((x) => x !== row.id))} />] : []), ...res.columns.map((c) => cell(c, row[c])), ...(res.content ? [row.reviewed ? <Badge key="r" tone="brand">{t("review.done")}</Badge> : <Badge key="r" tone="gold">{t("review.pending")}</Badge>] : []), <A key="e" href={`/admin/${name}/${row.id}`} className="font-semibold text-brand underline">{t("admin.edit")}<span className="sr-only"> {num(row.id)}</span></A>])} /> : <Empty title={t("filter.none")} />}<Pager meta={d.meta} onPage={(p) => set({ page: String(p) })} /></>}</State></div>
    </>
  );
}

function UploadAudio({ onDone }: { onDone: () => void }) {
  const { t } = useI18n();
  const label = useLabel();
  const toast = useToast();
  const text = useErrorText();
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  return <><Button onClick={() => setOpen(true)}>{t("audio.upload")}</Button><Modal open={open} onClose={() => setOpen(false)} title={t("audio.upload")}><form className="space-y-3" onSubmit={async (e) => { e.preventDefault(); const f = new FormData(e.currentTarget); for (const [k, v] of [...f]) if (v === "") f.delete(k); setBusy(true); try { await api("/admin/audio-upload", "POST", f); toast(t("admin.saved")); setOpen(false); onDone(); } catch (x) { toast(text(x), true); } setBusy(false); }}><Input label={t("audio.file")} name="file" type="file" accept="audio/*" required /><Select label={label("f", "origin")} name="origin" hint={t("audio.originHint")}>{["native_speaker", "human", "synthetic"].map((o) => <option key={o} value={o}>{label("o", o)}</option>)}</Select><Select label={label("f", "voice")} name="voice"><option value="">–</option><option value="female">{label("o", "female")}</option><option value="male">{label("o", "male")}</option></Select><Input label={label("f", "transcript")} name="transcript" lang="zh-CN" /><Input label={label("f", "license")} name="license" required hint={t("audio.licenseHint")} /><Select label={t("audio.attach")} name="attach_type"><option value="">–</option><option value="word">{label("r", "words")}</option><option value="sentence">{label("r", "sentences")}</option></Select><Input label={label("f", "code")} name="attach_code" placeholder="V-0001" /><Button type="submit" busy={busy}>{t("audio.upload")}</Button></form></Modal></>;
}

type Rec = Record<string, unknown> & { text?: Record<string, Record<string, string>>; nested?: Record<string, Record<string, unknown>[]> };
type StateInfo = { status: string; version: number; reviewed_at: string | null; next: string[]; versions: { version: number; by: string | null; at: string }[]; reviews: { from: string; to: string; note: string | null; by: string | null; at: string }[] } | null;

function FieldInput({ f, value, onChange, error }: { f: Field; value: unknown; onChange: (v: unknown) => void; error?: string }) {
  const label = useLabel();
  const { t } = useI18n();
  const name = `${label("f", f.name)}${f.required ? " *" : ""}`;
  const ref = useApi<{ data: { id: number; label: string }[] }>(f.ref ? `/admin/records/${f.ref}/options` : null);
  const [raw, setRaw] = useState(() => JSON.stringify(value ?? null, null, 2));
  const [bad, setBad] = useState(false);
  if (f.type === "hidden") return null;
  if (f.type === "bool") return <Check label={name} checked={!!value} onChange={(e) => onChange(e.target.checked)} />;
  if (f.type === "ref") return <Select label={name} error={error} value={(value as number) ?? ""} onChange={(e) => onChange(e.target.value ? +e.target.value : null)}><option value="">–</option>{ref.data?.data.map((o) => <option key={o.id} value={o.id}>{o.label}</option>)}</Select>;
  if (f.type === "select") return <Select label={name} error={error} value={(value as string) ?? ""} onChange={(e) => onChange(e.target.value === "" ? null : Array.isArray(f.options) ? e.target.value : +e.target.value)}><option value="">–</option>{options(f).map(([v, l]) => <option key={v} value={v}>{label("o", l)}</option>)}</Select>;
  if (f.type === "list") return <Input label={name} error={error} hint={f.options ? options(f).map(([v]) => v).join(", ") : t("admin.commaHint")} value={((value as string[]) ?? []).join(", ")} onChange={(e) => onChange(e.target.value === "" ? [] : e.target.value.split(/,\s?/))} />;
  if (f.type === "json") return <Area label={name} spellCheck={false} className="field font-mono text-sm" error={error ?? (bad ? t("admin.badJson") : undefined)} value={raw} onChange={(e) => { setRaw(e.target.value); try { onChange(JSON.parse(e.target.value || "null")); setBad(false); } catch { setBad(true); } }} />;
  if (f.type === "textarea") return <Area label={name} error={error} value={(value as string) ?? ""} onChange={(e) => onChange(e.target.value || null)} />;
  const date = f.type === "datetime";
  return <Input label={name} error={error} type={f.type === "number" ? "number" : date ? "datetime-local" : "text"} step={f.type === "number" ? "any" : undefined} lang={f.type === "zh" ? "zh-CN" : undefined} hint={date ? "UTC" : undefined} value={date && value ? String(value).slice(0, 16) : ((value as string) ?? "")} onChange={(e) => onChange(e.target.value === "" ? null : f.type === "number" ? +e.target.value : date ? `${e.target.value}:00Z` : e.target.value)} />;
}

export function RecordForm({ name, id }: { name: string; id: string }) {
  const { t, date, href } = useI18n();
  const label = useLabel();
  const toast = useToast();
  const text = useErrorText();
  const router = useRouter();
  const schema = useContext(SchemaContext);
  const res = schema.resources[name];
  const isNew = id === "new";
  const r = useApi<{ data: Rec; state: StateInfo; preview: { url: string } | null }>(res && !isNew ? `/admin/records/${name}/${id}` : null);
  const [d, setD] = useState<Rec | null>(isNew ? { text: {}, nested: {}, access_rank: 0, verification_status: "supplementary", is_active: true, per_user_limit: 1, position: 0, pass_percent: 60, status: "draft" } : null);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [busy, setBusy] = useState(false);
  const [note, setNote] = useState("");
  const [stamp, setStamp] = useState(0);
  useEffect(() => { if (r.data) { setD(r.data.data); setStamp((x) => x + 1); } }, [r.data]);
  if (!res) return <Empty title={t("admin.notFound")} />;
  if (!d) return r.error ? <ErrorBox error={r.error} retry={r.reload} /> : <Loading />;
  const save = async () => {
    setBusy(true); setErrors({});
    try {
      const x = await api<{ id: number }>(`/admin/records/${name}${isNew ? "" : `/${id}`}`, isNew ? "POST" : "PUT", d);
      toast(t("admin.saved"));
      if (isNew) router.replace(href(`/admin/${name}/${x.id}`)); else await r.reload();
    } catch (e) { if (e instanceof ApiError) setErrors(e.errors); toast(text(e), true); }
    setBusy(false);
  };
  const act = async (f: () => Promise<unknown>, then?: () => void) => { try { await f(); toast(t("admin.saved")); if (then) then(); else r.reload(); } catch (e) { toast(text(e), true); } };
  const s = r.data?.state;
  const setNested = (n: string, rows: Record<string, unknown>[]) => setD({ ...d, nested: { ...d.nested, [n]: rows } });
  return (
    <>
      <p className="mb-2"><A href={`/admin/${name}`} className="text-sm font-semibold text-brand underline">← {label("r", name)}</A></p>
      <PageHead title={isNew ? t("admin.new") : String(d[res.title] ?? `#${id}`)} />
      <div className="grid items-start gap-6 xl:grid-cols-[1fr_20rem]">
        <form key={stamp} className="space-y-6" onSubmit={(e) => { e.preventDefault(); save(); }}>
          <section className="card grid gap-4 p-5 md:grid-cols-2">{res.fields.map((f) => <div key={f.name} className={["textarea", "json"].includes(f.type) ? "md:col-span-2" : ""}><FieldInput f={f} value={d[f.name]} error={errors[f.name]?.[0]} onChange={(v) => setD((x) => ({ ...x!, [f.name]: v }))} /></div>)}{r.data?.preview && <audio controls src={r.data.preview.url} className="md:col-span-2" />}</section>
          {Object.keys(res.text).length > 0 && <section className="card p-5"><h2 className="text-xl">{t("admin.translations")}</h2>{Object.entries(res.text).map(([f, type]) => <fieldset key={f} className="mt-4"><legend className="font-semibold">{label("f", f)}</legend><div className="mt-2 grid gap-3 md:grid-cols-2">{schema.locales.map((l) => { const p = { label: t(`lang.${l}`), lang: l, error: errors[`text.${f}.${l}`]?.[0], value: d.text?.[f]?.[l] ?? "", onChange: (e: { target: { value: string } }) => { const v = e.target.value; setD((x) => ({ ...x!, text: { ...x!.text, [f]: { ...x!.text?.[f], [l]: v } } })); } }; return type === "text" ? <Input key={l} {...p} /> : <Area key={l} {...p} />; })}</div></fieldset>)}</section>}
          {Object.entries(res.nested).map(([n, cols]) => { const rows = d.nested?.[n] ?? []; return <section key={n} className="card p-5"><h2 className="text-xl">{label("f", n)}</h2><div className="mt-3 space-y-3">{rows.map((row, i) => <div key={i} className="grid gap-3 rounded-lg border border-line p-3 md:grid-cols-2">{cols.map((c) => <FieldInput key={c.name} f={c} value={row[c.name]} error={errors[`nested.${n}.${i}.${c.name}`]?.[0]} onChange={(v) => setNested(n, rows.map((x, k) => (k === i ? { ...x, [c.name]: v } : x)))} />)}<div className="flex gap-2 md:col-span-2"><Button small variant="secondary" disabled={i === 0} onClick={() => setNested(n, rows.map((x, k) => (k === i - 1 ? row : k === i ? rows[i - 1] : x)))}>{t("admin.up")}</Button><Button small variant="danger" onClick={() => setNested(n, rows.filter((_, k) => k !== i))}>{t("admin.remove")}</Button></div></div>)}</div>{errors[n] && <p role="alert" className="mt-2 text-seal">{errors[n][0]}</p>}<Button small variant="secondary" className="mt-3" onClick={() => setNested(n, [...rows, Object.fromEntries(cols.filter((c) => c.type === "select" && c.required).map((c) => [c.name, options(c)[0][0]]))])}>{t("admin.addRow")}</Button></section>; })}
          <Button type="submit" busy={busy}>{t("common.save")}</Button>
        </form>
        {!isNew && <aside className="space-y-4">
          {s && <section className="card space-y-3 p-4"><p className="flex flex-wrap gap-2"><Badge tone={statusTone(s.status)}>{label("status", s.status)}</Badge>{s.reviewed_at ? <Badge tone="brand">{t("review.done")}</Badge> : <Badge tone="gold">{t("review.pending")}</Badge>}</p><p className="text-sm text-muted">{t("admin.editNote")}</p><Input label={t("admin.note")} value={note} onChange={(e) => setNote(e.target.value)} /><div className="flex flex-wrap gap-2">{[...s.next, ...(!s.reviewed_at && s.status === "published" ? ["verify"] : [])].map((to) => <Button key={to} small variant="secondary" onClick={() => act(() => api(`/admin/records/${name}/transition`, "POST", { ids: [+id], to, note: note || null }))}>{t(`step.${to}`)}</Button>)}</div></section>}
          {s && s.versions.length > 0 && <section className="card p-4"><h2 className="text-lg">{t("admin.versions")}</h2><ul className="mt-2 text-sm">{s.versions.map((v) => <li key={v.version} className="flex items-center justify-between gap-2 border-t border-line py-2"><span>{t("admin.version", { n: v.version })}<span className="block text-muted">{date(v.at, true)} {v.by}</span></span><Button small variant="quiet" onClick={() => act(() => api(`/admin/records/${name}/${id}/restore/${v.version}`, "POST"))}>{t("admin.restore")}</Button></li>)}</ul></section>}
          {s && s.reviews.length > 0 && <section className="card p-4"><h2 className="text-lg">{t("admin.history")}</h2><ul className="mt-2 text-sm">{s.reviews.map((v, i) => <li key={i} className="border-t border-line py-2">{label("status", v.from)} → {label("status", v.to)}<span className="block text-muted">{date(v.at, true)} {v.by}</span>{v.note}</li>)}</ul></section>}
          <Button variant="danger" small onClick={() => confirm(t("admin.deleteAsk")) && act(() => api(`/admin/records/${name}/${id}`, "DELETE"), () => router.replace(href(`/admin/${name}`)))}>{t("common.delete")}</Button>
        </aside>}
      </div>
    </>
  );
}

type U = { id: number; name: string; email: string; status: string; verified: boolean; roles: string[]; level: number | null; created_at: string; last_login_at: string | null };
type Role = { id: number; name: string; label: string; permissions: string[] };
export function UsersPage() {
  const { t, date } = useI18n();
  const label = useLabel();
  const { q, set } = useFilters();
  const r = useApi<Page<U>>(`/admin/users?${q}`);
  const roles = useApi<{ data: Role[] }>("/admin/roles");
  const [open, setOpen] = useState<number>();
  return <><PageHead title={t("admin.users")} /><SearchBox label={t("admin.findUser")} value={q.get("q") ?? ""} onSearch={(v) => set({ q: v })} /><div className="mt-3 max-w-xs"><Select label={t("admin.role")} value={q.get("role") ?? ""} onChange={(e) => set({ role: e.target.value })}><option value="">{t("filter.all")}</option>{roles.data?.data.map((x) => <option key={x.id} value={x.name}>{label("o", x.name)}</option>)}</Select></div><div className="mt-4"><State of={r}>{(d) => <><Table caption={t("admin.users")} head={[t("auth.name"), t("auth.email"), t("admin.role"), t("bill.status"), t("admin.joined"), ""]} rows={d.data.map((u) => [u.name, <span key="e">{u.email} {!u.verified && <Badge tone="gold">{t("profile.unverified")}</Badge>}</span>, u.roles.map((x) => label("o", x)).join(", ") || label("o", "student"), <Badge key="s" tone={statusTone(u.status)}>{label("status", u.status)}</Badge>, date(u.created_at), <Button key="o" small variant="quiet" onClick={() => setOpen(u.id)}>{t("admin.open")}</Button>])} /><Pager meta={d.meta} onPage={(p) => set({ page: String(p) })} /></>}</State></div>{open && <UserCard id={open} roles={roles.data?.data ?? []} onClose={() => { setOpen(undefined); r.reload(); }} />}</>;
}
function UserCard({ id, roles, onClose }: { id: number; roles: Role[]; onClose: () => void }) {
  const { t, date, num } = useI18n();
  const label = useLabel();
  const { user } = useAuth();
  const toast = useToast();
  const text = useErrorText();
  const r = useApi<{ data: U & { two_factor: boolean; activity: Record<string, number>; subscriptions: { id: number; plan: string; status: string; ends_at: string }[] } }>(`/admin/users/${id}`);
  const [g, setG] = useState({ plan: "premium", days: 30, reason: "" });
  const act = async (f: () => Promise<unknown>) => { try { await f(); toast(t("admin.saved")); r.reload(); } catch (e) { toast(text(e), true); } };
  const can = (p: string) => user!.permissions.includes(p);
  return <Modal open onClose={onClose} title={r.data?.data.name ?? ""}><State of={r}>{({ data: u }) => <div className="space-y-5"><p className="text-sm">{u.email} · {t("admin.joined")} {date(u.created_at)}{u.last_login_at && ` · ${t("admin.lastLogin")} ${date(u.last_login_at, true)}`}</p><p>{t("admin.activity", { lessons: u.activity.lessons, cards: u.activity.cards, tests: u.activity.tests })}</p>
    {can("roles.manage") && <fieldset><legend className="font-semibold">{t("admin.role")}</legend>{roles.filter((x) => x.name !== "student").map((x) => <Check key={x.id} label={label("o", x.name)} checked={u.roles.includes(x.name)} disabled={u.id === user!.id} onChange={(e) => act(() => api(`/admin/users/${id}`, "PATCH", { roles: e.target.checked ? [...u.roles, x.name] : u.roles.filter((y) => y !== x.name) }))} />)}</fieldset>}
    <div className="flex flex-wrap gap-2">{u.id !== user!.id && <Button small variant={u.status === "active" ? "danger" : "secondary"} onClick={() => act(() => api(`/admin/users/${id}`, "PATCH", { status: u.status === "active" ? "suspended" : "active" }))}>{t(u.status === "active" ? "admin.suspend" : "admin.unsuspend")}</Button>}<Button small variant="secondary" onClick={() => act(() => api(`/admin/users/${id}/password-reset`, "POST"))}>{t("admin.sendReset")}</Button></div>
    <div><h3>{t("bill.subscriptions")}</h3><ul className="text-sm">{u.subscriptions.map((s) => <li key={s.id}>{s.plan}: {label("status", s.status)}, {date(s.ends_at)}</li>)}{!u.subscriptions.length && <li className="text-muted">{t("bill.noSubscriptions")}</li>}</ul></div>
    {can("billing.manage") && <form className="grid grid-cols-2 gap-3 border-t border-line pt-4" onSubmit={(e) => { e.preventDefault(); act(() => api(`/admin/users/${id}/subscriptions`, "POST", g)); }}><h3 className="col-span-2">{t("admin.grant")}</h3><Select label={t("bill.plan")} value={g.plan} onChange={(e) => setG({ ...g, plan: e.target.value })}>{["basic", "premium", "pro"].map((x) => <option key={x}>{x}</option>)}</Select><Input label={t("admin.days")} type="number" min={1} max={730} value={g.days} onChange={(e) => setG({ ...g, days: +e.target.value })} /><div className="col-span-2"><Input label={t("admin.reason")} required value={g.reason} onChange={(e) => setG({ ...g, reason: e.target.value })} /></div><Button type="submit" small>{t("admin.grant")}</Button></form>}</div>}</State></Modal>;
}
export function RolesPage() {
  const { t } = useI18n();
  const label = useLabel();
  const { user } = useAuth();
  const toast = useToast();
  const text = useErrorText();
  const r = useApi<{ permissions: { name: string; label: string }[]; data: Role[] }>("/admin/roles");
  const edit = user!.permissions.includes("roles.manage");
  return <><PageHead title={t("admin.roles")}>{t("admin.rolesText")}</PageHead><State of={r}>{(d) => { const cols = d.data.filter((x) => x.name !== "student"); return <Table caption={t("admin.roles")} head={[t("admin.permission"), ...cols.map((x) => label("o", x.name))]} rows={d.permissions.map((p) => [t(`perm.${p.name}`), ...cols.map((x) => <input key={x.id} type="checkbox" className="size-5 accent-[var(--brand)]" aria-label={`${label("o", x.name)}: ${t(`perm.${p.name}`)}`} checked={x.permissions.includes(p.name)} disabled={!edit || x.name === "super_admin"} onChange={async (e) => { try { await api(`/admin/roles/${x.id}`, "PUT", { permissions: e.target.checked ? [...x.permissions, p.name] : x.permissions.filter((y) => y !== p.name) }); r.reload(); } catch (z) { toast(text(z), true); } }} />)])} />; }}</State></>;
}

type Pay = { id: number; reference: string; invoice_number: string | null; user: { name: string; email: string }; plan: string; interval: string; gateway: string; status: string; currency: string; amount: number; coupon: string | null; transaction_id: string | null; sender: string | null; mismatch: [number, string] | null; refunded: number; created_at: string };
export function PaymentsPage() {
  const { t, date, money } = useI18n();
  const label = useLabel();
  const { user } = useAuth();
  const toast = useToast();
  const text = useErrorText();
  const { q, set } = useFilters();
  const r = useApi<Page<Pay>>(`/admin/payments?${q}`);
  const [refund, setRefund] = useState<Pay>();
  const [f, setF] = useState({ amount: 0, reason: "" });
  const [busy, setBusy] = useState(false);
  const act = async (x: () => Promise<unknown>) => { setBusy(true); try { await x(); toast(t("admin.saved")); r.reload(); setRefund(undefined); } catch (e) { toast(text(e), true); } setBusy(false); };
  const manage = user!.permissions.includes("billing.manage");
  return <><div className="flex flex-wrap items-start justify-between gap-3"><PageHead title={t("admin.payments")} /><a href="/api/v1/admin/payments/export" className="inline-flex min-h-11 items-center rounded-lg border border-line bg-surface px-5 font-semibold">{t("admin.export")}</a></div><SearchBox label={t("admin.findPayment")} value={q.get("q") ?? ""} onSearch={(v) => set({ q: v })} />
    <div className="mt-3 grid max-w-md grid-cols-2 gap-3"><Select label={t("bill.status")} value={q.get("status") ?? ""} onChange={(e) => set({ status: e.target.value })}><option value="">{t("filter.all")}</option>{["awaiting_review", "paid", "pending", "failed", "cancelled", "partially_refunded", "refunded"].map((s) => <option key={s} value={s}>{label("status", s)}</option>)}</Select><Select label={t("checkout.method")} value={q.get("gateway") ?? ""} onChange={(e) => set({ gateway: e.target.value })}><option value="">{t("filter.all")}</option>{["sslcommerz", "bkash", "stripe", "manual", "coupon", "sandbox"].map((s) => <option key={s} value={s}>{t(`gateway.${s}`)}</option>)}</Select></div>
    <div className="mt-4"><State of={r}>{(d) => <><Table caption={t("admin.payments")} head={[t("common.date"), t("admin.customer"), t("bill.plan"), t("bill.amount"), t("checkout.method"), t("bill.status"), ""]} rows={d.data.map((p) => [<span key="d">{date(p.created_at, true)}<span className="block text-muted">{p.invoice_number}</span></span>, <span key="u">{p.user.name}<span className="block text-muted">{p.user.email}</span></span>, `${p.plan}, ${t(`price.${p.interval}`)}`, <span key="a" className="whitespace-nowrap">{money(p.amount, p.currency)}{p.refunded > 0 && <span className="block text-seal">−{money(p.refunded, p.currency)}</span>}{p.mismatch && <span className="block text-seal">{t("admin.mismatch", { amount: `${p.mismatch[0] / 100} ${p.mismatch[1]}` })}</span>}</span>, <span key="g">{t(`gateway.${p.gateway}`)}<span className="block text-muted">{p.transaction_id} {p.sender && `(${p.sender})`}</span></span>, <Badge key="s" tone={statusTone(p.status)}>{label("status", p.status)}</Badge>, manage && <span key="b" className="flex gap-1">{p.status === "awaiting_review" && <><Button small busy={busy} onClick={() => confirm(t("admin.approveAsk", { amount: money(p.amount, p.currency), id: p.transaction_id ?? "–" })) && act(() => api(`/admin/payments/${p.id}/decision`, "POST", { approve: true }))}>{t("admin.approve")}</Button><Button small variant="danger" onClick={() => act(() => api(`/admin/payments/${p.id}/decision`, "POST", { approve: false }))}>{t("admin.reject")}</Button></>}{["paid", "partially_refunded"].includes(p.status) && p.amount > 0 && <Button small variant="quiet" onClick={() => { setRefund(p); setF({ amount: (p.amount - p.refunded) / 100, reason: "" }); }}>{t("admin.refund")}</Button>}</span>])} /><Pager meta={d.meta} onPage={(p) => set({ page: String(p) })} /></>}</State></div>
    <Modal open={!!refund} onClose={() => setRefund(undefined)} title={t("admin.refund")}><form className="space-y-4" onSubmit={(e) => { e.preventDefault(); act(() => api(`/admin/payments/${refund!.id}/refunds`, "POST", f)); }}><p>{refund?.user.name}, {refund && money(refund.amount - refund.refunded, refund.currency)}</p><Input label={`${t("bill.amount")} (${refund?.currency})`} type="number" step="0.01" min="0.01" value={f.amount} onChange={(e) => setF({ ...f, amount: +e.target.value })} /><Input label={t("admin.reason")} required value={f.reason} onChange={(e) => setF({ ...f, reason: e.target.value })} /><p className="text-sm text-muted">{t(refund?.gateway === "manual" ? "admin.refundManual" : "admin.refundNote")}</p><Button type="submit" variant="danger" busy={busy}>{t("admin.refund")}</Button></form></Modal></>;
}
export function SubscriptionsPage() {
  const { t, date } = useI18n();
  const label = useLabel();
  const { q, set } = useFilters();
  const r = useApi<Page<{ id: number; user: { name: string; email: string }; plan: string; status: string; origin: string; starts_at: string; ends_at: string }>>(`/admin/subscriptions?${q}`);
  return <><PageHead title={t("admin.subscriptions")} /><div className="mb-4 max-w-xs"><Select label={t("bill.status")} value={q.get("status") ?? ""} onChange={(e) => set({ status: e.target.value })}><option value="">{t("filter.all")}</option>{["active", "cancelled", "expired", "replaced", "refunded"].map((s) => <option key={s} value={s}>{label("status", s)}</option>)}</Select></div><State of={r}>{(d) => d.data.length ? <><Table caption={t("admin.subscriptions")} head={[t("admin.customer"), t("bill.plan"), t("bill.status"), t("bill.from"), t("bill.to"), t("admin.origin")]} rows={d.data.map((s) => [`${s.user.name} (${s.user.email})`, s.plan, <Badge key="s" tone={statusTone(s.status)}>{label("status", s.status)}</Badge>, date(s.starts_at), date(s.ends_at), t(`origin.${s.origin}`)])} /><Pager meta={d.meta} onPage={(p) => set({ page: String(p) })} /></> : <Empty title={t("filter.none")} />}</State></>;
}

type Preview = { id: number; total: number; valid: number; duplicates: number; errors: number; problems: Record<string, string[]>; columns: string[]; sample: { line: number; values: Record<string, string>; duplicate: boolean; errors: string[] }[] };
export function ImportPage() {
  const { t, date } = useI18n();
  const label = useLabel();
  const toast = useToast();
  const text = useErrorText();
  const r = useApi<{ types: Record<string, string[]>; data: { id: number; type: string; filename: string; status: string; by: string | null; created_at: string; total: number; errors: number; created: number; updated: number }[] }>("/admin/imports");
  const [type, setType] = useState("words");
  const [file, setFile] = useState<File>();
  const [p, setP] = useState<Preview>();
  const [dup, setDup] = useState("skip");
  const [busy, setBusy] = useState("");
  const run = async (what: string, f: () => Promise<void>) => { setBusy(what); try { await f(); } catch (e) { toast(text(e), true); } setBusy(""); };
  const template = () => { const url = URL.createObjectURL(new Blob([`\uFEFF${r.data!.types[type].join(",")}\n`], { type: "text/csv" })); const a = Object.assign(document.createElement("a"), { href: url, download: `${type}-template.csv` }); a.click(); URL.revokeObjectURL(url); };
  return <><PageHead title={t("admin.import")}>{t("import.text")}</PageHead><State of={r}>{(d) => <div className="space-y-8">
    <section className="card p-5"><div className="grid items-end gap-4 md:grid-cols-3"><Select label={t("import.type")} value={type} onChange={(e) => { setType(e.target.value); setP(undefined); }}>{Object.keys(d.types).map((x) => <option key={x} value={x}>{label("r", x)}</option>)}</Select><Input label={t("import.file")} type="file" accept=".csv,.xlsx" onChange={(e) => { setFile(e.target.files?.[0]); setP(undefined); }} /><Button disabled={!file} busy={busy === "preview"} onClick={() => run("preview", async () => { const f = new FormData(); f.set("type", type); f.set("file", file!); setP(await api<Preview>("/admin/imports", "POST", f)); })}>{t("import.check")}</Button></div><p className="mt-3 text-sm text-muted">{t("import.columns")}: <code className="break-words">{d.types[type].join(", ")}</code></p><div className="mt-3 flex flex-wrap gap-2"><Button small variant="secondary" onClick={template}>{t("import.template")}</Button>{["xlsx", "csv"].map((x) => <a key={x} href={`/api/v1/admin/export/${type}?format=${x}`} className="inline-flex min-h-9 items-center rounded-lg border border-line px-3 text-sm font-semibold hover:border-brand">{t("import.export", { format: x.toUpperCase() })}</a>)}</div></section>
    {p && <section className="card p-5"><h2 className="text-xl">{t("import.preview")}</h2><p className="mt-1">{t("import.summary", { total: p.total, valid: p.valid, duplicates: p.duplicates, errors: p.errors })}</p>{p.errors > 0 && <details className="mt-3" open><summary className="font-semibold text-seal">{t("import.problems")}</summary><ul className="mt-2 max-h-48 overflow-y-auto text-sm">{Object.entries(p.problems).map(([line, x]) => <li key={line}>{t("import.line", { n: +line })}: {x.join("; ")}</li>)}</ul></details>}<div className="mt-4"><Table caption={t("import.preview")} head={["#", ...p.columns, ""]} rows={p.sample.map((s) => [s.line, ...p.columns.map((c) => s.values[c]?.slice(0, 40)), s.errors.length ? <Badge key="e" tone="seal">{t("import.bad")}</Badge> : s.duplicate ? <Badge key="d" tone="gold">{t("import.duplicate")}</Badge> : ""])} /></div><div className="mt-4 flex flex-wrap items-end gap-3"><div className="w-64"><Select label={t("import.duplicates")} value={dup} onChange={(e) => setDup(e.target.value)}><option value="skip">{t("import.skip")}</option><option value="update">{t("import.update")}</option></Select></div><Button disabled={!p.valid} busy={busy === "commit"} onClick={() => run("commit", async () => { const x = await api<{ created: number; updated: number }>(`/admin/imports/${p.id}/commit`, "POST", { duplicates: dup }); toast(t("import.done", x)); setP(undefined); r.reload(); })}>{t("import.commit")}</Button></div><p className="mt-2 text-sm text-muted">{t("import.draftNote")}</p></section>}
    <section><h2 className="mb-3 text-xl">{t("import.log")}</h2>{d.data.length ? <Table caption={t("import.log")} head={[t("common.date"), t("import.file"), t("import.type"), t("bill.status"), t("import.result"), ""]} rows={d.data.map((b) => [`${date(b.created_at, true)} ${b.by ?? ""}`, b.filename, label("r", b.type), <Badge key="s" tone={statusTone(b.status)}>{label("status", b.status)}</Badge>, t("import.counts", { created: b.created, updated: b.updated, errors: b.errors }), b.status === "committed" && <Button key="r" small variant="danger" busy={busy === `r${b.id}`} onClick={() => confirm(t("import.undoAsk")) && run(`r${b.id}`, async () => { await api(`/admin/imports/${b.id}/rollback`, "POST"); toast(t("import.undone")); r.reload(); })}>{t("import.undo")}</Button>])} /> : <p className="text-muted">{t("import.empty")}</p>}</section>
  </div>}</State></>;
}

export function ReportsPage() {
  const { t, num, money } = useI18n();
  const r = useApi<{ revenue: { month: string; currency: string; payments: number; amount: number }[]; plans: Record<string, number>; levels: Record<string, number>; countries: Record<string, number>; tests: { slug: string; attempts: number; average: string }[]; hard_questions: { id: number; code: string; stem_zh: string | null; answers: number; correct_percent: string }[]; coupons: { code: string; currency: string; uses: number; discount: string }[] }>("/admin/reports");
  const block = (title: string, head: string[], rows: ReactNode[][]) => <section><h2 className="mb-3 text-xl">{title}</h2>{rows.length ? <Table caption={title} head={head} rows={rows} /> : <p className="text-muted">{t("report.none")}</p>}</section>;
  const pairs = (o: Record<string, number>) => Object.entries(o).map(([k, n]) => [k, num(n)]);
  return <><PageHead title={t("admin.reports")} /><State of={r}>{(d) => <div className="grid gap-8 lg:grid-cols-2">{block(t("report.revenue"), [t("report.month"), t("bill.payments"), t("bill.amount")], d.revenue.map((x) => [x.month, num(x.payments), money(x.amount, x.currency)]))}{block(t("report.plans"), [t("bill.plan"), t("stat.subscribers")], pairs(d.plans))}{block(t("report.levels"), [t("filter.level"), t("stat.users")], pairs(d.levels))}{block(t("report.countries"), [t("auth.country"), t("stat.users")], pairs(d.countries))}{block(t("report.tests"), [t("exam.test"), t("report.attempts"), t("report.average")], d.tests.map((x) => [x.slug, num(x.attempts), `${num(+x.average)}%`]))}{block(t("report.hard"), [t("report.question"), t("report.answers"), t("report.correct")], d.hard_questions.map((x) => [<A key="a" href={`/admin/questions/${x.id}`} className="text-brand underline">{x.code} {x.stem_zh?.slice(0, 20)}</A>, num(x.answers), `${num(+x.correct_percent)}%`]))}{block(t("report.coupons"), [t("f.code"), t("report.uses"), t("report.discount")], d.coupons.map((x) => [x.code, num(x.uses), money(+x.discount, x.currency)]))}</div>}</State></>;
}

export function SettingsPage() {
  const { t } = useI18n();
  const r = useApi<{ data: { key: string; value: unknown }[] }>("/admin/settings");
  return <><PageHead title={t("admin.settings")} /><State of={r}>{(d) => <div className="max-w-2xl space-y-4">{d.data.map((s) => <Setting key={s.key} s={s} />)}</div>}</State></>;
}
function Setting({ s }: { s: { key: string; value: unknown } }) {
  const { t } = useI18n();
  const toast = useToast();
  const text = useErrorText();
  const [v, setV] = useState(s.value);
  const save = async (x = v) => { try { await api("/admin/settings", "PUT", { key: s.key, value: x }); toast(t("admin.saved")); } catch (e) { toast(text(e), true); } };
  const name = t(`set.${s.key}`);
  if (typeof v === "boolean") return <div className="card p-4"><Check label={name} checked={v} onChange={(e) => { setV(e.target.checked); save(e.target.checked); }} /><p className="text-sm text-muted">{t(`set.${s.key}.hint`)}</p></div>;
  return <form className="card space-y-3 p-4" onSubmit={(e) => { e.preventDefault(); save(); }}>{typeof v === "string" ? (s.key.includes("instructions") ? <Area label={name} hint={t(`set.${s.key}.hint`)} value={v} onChange={(e) => setV(e.target.value)} /> : <Input label={name} hint={t(`set.${s.key}.hint`)} value={v} onChange={(e) => setV(e.target.value)} />) : typeof v === "number" ? <Input label={name} hint={t(`set.${s.key}.hint`)} type="number" min={0} value={v} onChange={(e) => setV(+e.target.value)} /> : <fieldset><legend className="font-semibold">{name}</legend><p className="text-sm text-muted">{t(`set.${s.key}.hint`)}</p><div className="mt-2 grid gap-3 sm:grid-cols-2">{Object.entries(v as Record<string, string | number>).map(([k, x]) => <Input key={k} label={t(`set.${s.key}.${k}`)} type={typeof x === "number" ? "number" : "text"} value={x} onChange={(e) => { const y = typeof x === "number" ? +e.target.value : e.target.value; setV(Array.isArray(v) ? v.map((z, i) => (i === +k ? y : z)) : { ...(v as object), [k]: y }); }} />)}</div></fieldset>}<Button type="submit" small>{t("common.save")}</Button></form>;
}
export function LogsPage() {
  const { t, date } = useI18n();
  const { q, set } = useFilters();
  const r = useApi<Page<{ id: number; action: string; user: string | null; subject: string | null; details: unknown; ip: string | null; at: string }>>(`/admin/logs?${q}`);
  return <><PageHead title={t("admin.logs")} /><SearchBox label={t("admin.action")} value={q.get("q") ?? ""} onSearch={(v) => set({ q: v })} /><div className="mt-4"><State of={r}>{(d) => d.data.length ? <><Table caption={t("admin.logs")} head={[t("common.date"), t("admin.who"), t("admin.action"), t("admin.subject"), t("admin.details"), "IP"]} rows={d.data.map((l) => [date(l.at, true), l.user ?? "–", l.action, l.subject ?? "–", <code key="d" className="text-xs break-all">{l.details ? JSON.stringify(l.details) : ""}</code>, l.ip ?? "–"])} /><Pager meta={d.meta} onPage={(p) => set({ page: String(p) })} /></> : <Empty title={t("filter.none")} />}</State></div></>;
}
