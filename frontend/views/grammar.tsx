"use client";
import { PracticeCard } from "@/components/question";
import { Badge, Button, Empty, Locked, PageHead, Pager, Select, State, useToast } from "@/components/ui";
import { ReviewNote } from "@/components/zh";
import { api, useApi } from "@/lib/api";
import { useAuth, useErrorText } from "@/lib/auth";
import { A, useI18n } from "@/lib/i18n";
import type { Page, Practice, Provenance, Sentence, Text } from "@/lib/types";
import { LevelSelect, SearchBox, SentenceLine, useFilters } from "./words";

const CATEGORIES = ["词类", "短语", "句子成分", "句子的类型", "动作的态", "特殊表达法", "固定格式", "语素"];
type Row = { id: number; pattern: string; title: Text; category: string; subcategory: string | null; level: number; locked: boolean; status: string | null };

export function GrammarList() {
  const { t, pick } = useI18n();
  const { q, set } = useFilters();
  const list = useApi<Page<Row>>(`/grammar?${q}`);
  return (
    <>
      <PageHead title={t("nav.grammar")}>{t("grammar.intro")}</PageHead>
      <SearchBox label={t("filter.searchGrammar")} value={q.get("q") ?? ""} onSearch={(v) => set({ q: v })} />
      <div className="mt-4 grid grid-cols-2 gap-3 md:max-w-md"><LevelSelect value={q.get("level") ?? ""} onChange={(v) => set({ level: v })} /><Select label={t("filter.category")} value={q.get("category") ?? ""} onChange={(e) => set({ category: e.target.value })}><option value="">{t("filter.all")}</option>{CATEGORIES.map((c) => <option key={c} value={c}>{t(`gcat.${c}`)}</option>)}</Select></div>
      <div className="mt-6"><State of={list} rows={6}>{(d) => (
        <>
          <p aria-live="polite" className="mb-3 text-sm text-muted">{t("filter.found", { n: d.meta.total })}</p>
          {d.data.length ? <ul className="grid gap-3 lg:grid-cols-2">{d.data.map((g) => <li key={g.id}><A href={`/grammar/${g.id}`} className="card flex h-full items-center gap-3 p-4 hover:border-brand"><span className="flex-1"><span lang="zh-CN" className="block font-zh text-lg font-semibold">{g.pattern}</span><span className="text-muted">{pick(g.title)}</span></span>{g.status === "completed" && <Badge tone="brand">{t("common.done")}</Badge>}<Badge tone={g.locked ? "gold" : "plain"}>{g.locked ? t("locked.badge") : `HSK ${g.level}`}</Badge></A></li>)}</ul> : <Empty title={t("filter.none")}>{t("filter.noneText")}</Empty>}
          <Pager meta={d.meta} onPage={(p) => set({ page: String(p) })} />
        </>
      )}</State></div>
    </>
  );
}

/** A button that records an item as finished. Shown to signed-in learners. */
export function DoneButton({ type, id, skill, status, onDone }: { type: string; id: number; skill?: string; status: string | null; onDone: () => void }) {
  const { t } = useI18n();
  const { user } = useAuth();
  const toast = useToast();
  const text = useErrorText();
  if (!user?.verified) return null;
  if (status === "completed") return <Badge tone="brand">{t("common.done")}</Badge>;
  return <Button variant="secondary" onClick={async () => { try { await api("/me/progress", "POST", { type, id, skill, status: "completed" }); toast(t("progress.saved")); onDone(); } catch (e) { toast(text(e), true); } }}>{t("progress.mark")}</Button>;
}

type Full = Row & { pinyin: string | null; structure: Text; explanation: Text; usage_rules: Text; examples: (Sentence & { type: string })[]; mistakes: { wrong: string; correct: string }[]; related: { id: number; pattern: string; title: Text }[]; practice: Practice[]; provenance: Provenance; previous: number | null; next: number | null };
export function GrammarView({ id, initial }: { id: string; initial: { data: Full } }) {
  const { t, pick, locale } = useI18n();
  const r = useApi<{ data: Full }>(`/grammar/${id}`, initial);
  const g = r.data!.data;
  const langs = locale === "bn" ? ["bn", "en"] : ["en", "bn"];
  return (
    <article className="mx-auto max-w-3xl">
      <nav className="mb-4 flex justify-between text-sm font-semibold text-brand">{g.previous ? <A href={`/grammar/${g.previous}`}>← {t("common.previous")}</A> : <span />}{g.next ? <A href={`/grammar/${g.next}`}>{t("common.next")} →</A> : <span />}</nav>
      <h1 className="text-3xl md:text-4xl"><span lang="zh-CN" className="font-zh">{g.pattern}</span></h1>
      {pick(g.title) && <p className="mt-1 text-lg text-muted">{pick(g.title)}</p>}
      <p className="mt-3 flex flex-wrap gap-2"><Badge tone="brand">HSK {g.level}</Badge><Badge>{t(`gcat.${g.category}`)}</Badge></p>
      <section className="mt-6"><h2 className="text-2xl">{t("grammar.structure")}</h2><p className="mt-2 rounded-lg border-l-4 border-brand bg-brand-soft px-4 py-3 text-lg font-semibold">{pick(g.structure)}</p></section>
      {g.locked ? <div className="mt-6"><Locked /></div> : (
        <>
          <section className="mt-8"><h2 className="text-2xl">{t("grammar.explanation")}</h2>{langs.map((l, i) => g.explanation[l] && <p key={l} lang={l} className={`mt-2 whitespace-pre-line ${i ? "text-muted" : "text-lg"}`}>{g.explanation[l]}</p>)}</section>
          {pick(g.usage_rules) && <section className="mt-8"><h2 className="text-2xl">{t("grammar.rules")}</h2><p className="mt-2 whitespace-pre-line">{pick(g.usage_rules)}</p></section>}
          {["positive", "negative", "question"].map((k) => { const list = g.examples.filter((e) => e.type === k); return list.length > 0 && <section key={k} className="mt-8"><h2 className="text-2xl">{t(`grammar.${k}`)}</h2><ul className="mt-1">{list.map((s) => <SentenceLine key={s.id} s={s} />)}</ul></section>; })}
          {g.mistakes.length > 0 && <section className="mt-8"><h2 className="text-2xl">{t("grammar.mistakes")}</h2><ul className="mt-3 space-y-2">{g.mistakes.map((m, i) => <li key={i} className="card grid gap-2 p-4 sm:grid-cols-2"><p><span className="block text-sm font-semibold text-seal">{t("grammar.wrong")}</span><span lang="zh-CN" className="font-zh text-lg line-through decoration-seal/60">{m.wrong}</span></p><p><span className="block text-sm font-semibold text-brand">{t("grammar.right")}</span><span lang="zh-CN" className="font-zh text-lg">{m.correct}</span></p></li>)}</ul></section>}
          {g.practice.length > 0 && <section className="mt-8"><h2 className="text-2xl">{t("grammar.practice")}</h2><div className="mt-3 space-y-4">{g.practice.map((q, i) => <PracticeCard key={q.id} q={q} n={i + 1} />)}</div></section>}
          <div className="mt-6"><DoneButton type="grammar" id={g.id} status={g.status} onDone={r.reload} /></div>
        </>
      )}
      {g.related.length > 0 && <section className="mt-8"><h2 className="text-2xl">{t("grammar.related")}</h2><ul className="mt-2">{g.related.map((x) => <li key={x.id}><A href={`/grammar/${x.id}`} className="inline-flex min-h-10 items-center gap-2 text-brand underline"><span lang="zh-CN">{x.pattern}</span> {pick(x.title)}</A></li>)}</ul></section>}
      <ReviewNote of={g.provenance} />
    </article>
  );
}
