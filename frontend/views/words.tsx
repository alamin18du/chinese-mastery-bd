"use client";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { Badge, Button, Empty, Input, Locked, PageHead, Pager, Select, State, useToast } from "@/components/ui";
import { Meaning, Pinyin, ReviewNote, Speak } from "@/components/zh";
import { api, useApi } from "@/lib/api";
import { useAuth, useErrorText } from "@/lib/auth";
import { A, useI18n } from "@/lib/i18n";
import type { Page, Provenance, Sentence, Text, Word } from "@/lib/types";

/** List filters live in the address, so a filtered list can be shared and the back button works. */
export function useFilters() {
  const router = useRouter();
  const path = usePathname();
  const q = useSearchParams();
  const set = (changes: Record<string, string>) => {
    const n = new URLSearchParams(q);
    if (!("page" in changes)) n.delete("page");
    for (const [k, v] of Object.entries(changes)) if (v) n.set(k, v); else n.delete(k);
    router.replace(`${path}${n.size ? `?${n}` : ""}`, { scroll: "page" in changes });
  };
  return { q, set };
}

export function LevelSelect({ value, onChange, all = true }: { value: string; onChange: (v: string) => void; all?: boolean }) {
  const { t } = useI18n();
  return <Select label={t("filter.level")} value={value} onChange={(e) => onChange(e.target.value)}>{all && <option value="">{t("filter.all")}</option>}{[1, 2, 3].map((n) => <option key={n} value={n}>HSK {n}</option>)}</Select>;
}

export function SearchBox({ value, onSearch, label, hint }: { hint?: boolean; value: string; onSearch: (v: string) => void; label: string }) {
  const { t } = useI18n();
  const [v, setV] = useState(value);
  useEffect(() => setV(value), [value]);
  return <form role="search" className="flex items-end gap-2" onSubmit={(e) => { e.preventDefault(); onSearch(v.trim()); }}><div className="flex-1"><Input label={label} type="search" value={v} onChange={(e) => setV(e.target.value)} placeholder={hint ? t("filter.searchHint") : undefined} /></div><Button type="submit">{t("filter.search")}</Button></form>;
}

const POS = ["noun", "verb", "adjective", "adverb", "classifier", "pronoun", "preposition", "conjunction", "numeral", "particle"];

export function useSave() {
  const { user } = useAuth();
  const { t, href } = useI18n();
  const toast = useToast();
  const text = useErrorText();
  const router = useRouter();
  const run = async (f: () => Promise<string>) => {
    if (!user) return router.push(`${href("/login")}?next=${encodeURIComponent(location.pathname)}`);
    try { toast(await f()); } catch (e) { toast(text(e), true); }
  };
  return {
    bookmark: (type: string, id: number, done: (saved: boolean) => void) => run(async () => { const r = await api<{ saved: boolean }>("/me/bookmarks", "POST", { type, id }); done(r.saved); return r.saved ? t("word.savedToast") : t("word.unsavedToast"); }),
    addCards: (body: object, done?: () => void) => run(async () => { const r = await api<{ added: number }>("/flashcards", "POST", body); done?.(); return r.added ? t("cards.added", { n: r.added }) : t("cards.alreadyAdded"); }),
  };
}

export function Star({ on, onClick }: { on?: boolean; onClick: () => void }) {
  const { t } = useI18n();
  return <button type="button" aria-pressed={!!on} aria-label={t("word.save")} onClick={onClick} className={`grid size-11 shrink-0 place-items-center rounded-full border border-line bg-surface hover:border-seal ${on ? "text-seal" : "text-muted"}`}><svg viewBox="0 0 24 24" className="size-5" fill={on ? "currentColor" : "none"} stroke="currentColor" strokeWidth="2" aria-hidden><path d="M6 3h12v18l-6-4.5L6 21z" /></svg></button>;
}

export function WordRow({ w, onSaved }: { w: Word; onSaved?: (s: boolean) => void }) {
  const { t } = useI18n();
  const save = useSave();
  const [saved, setSaved] = useState(w.saved);
  return (
    <li className="card flex items-center gap-3 p-3">
      <A href={`/vocabulary/${w.id}`} className="flex min-w-0 flex-1 items-center gap-4 hover:text-brand">
        <span lang="zh-CN" className="min-w-16 font-zh text-3xl">{w.hanzi}</span>
        <span className="min-w-0"><Pinyin className="font-semibold">{w.pinyin}</Pinyin><Meaning of={w.meaning} className="block text-ink" /></span>
      </A>
      <span className="hidden sm:block"><Badge tone={w.locked ? "gold" : "plain"}>{w.locked ? t("locked.badge") : `HSK ${w.level}`}</Badge></span>
      <Speak text={w.hanzi} audio={w.audio} />
      <Star on={saved} onClick={() => save.bookmark("word", w.id, (s) => { setSaved(s); onSaved?.(s); })} />
    </li>
  );
}

export function WordList({ dictionary }: { dictionary?: boolean }) {
  const { t, pick } = useI18n();
  const { user } = useAuth();
  const { q, set } = useFilters();
  const term = q.get("q") ?? "";
  const level = q.get("level") ?? "";
  const list = useApi<Page<Word>>(dictionary && !term ? null : `/${dictionary ? "dictionary" : "words"}?${q}`);
  const topics = useApi<{ data: { id: number; name: Text; theme: Text; words: number }[] }>(dictionary ? null : `/topics?level=${level || 1}`);
  const router = useRouter();
  const { href } = useI18n();
  return (
    <>
      <PageHead title={t(dictionary ? "nav.dictionary" : "nav.vocabulary")}>{t(dictionary ? "dictionary.intro" : "vocabulary.intro")}</PageHead>
      <SearchBox hint label={t("filter.searchWords")} value={term} onSearch={(v) => set({ q: v })} />
      {!dictionary && (
        <div className="mt-4 grid grid-cols-2 gap-3 md:grid-cols-5">
          <LevelSelect value={level} onChange={(v) => set({ level: v, topic: "" })} />
          <Select label={t("filter.topic")} value={q.get("topic") ?? ""} onChange={(e) => set({ topic: e.target.value })}><option value="">{t("filter.all")}</option>{topics.data?.data.filter((x) => x.words).map((x) => <option key={x.id} value={x.id}>{pick(x.name)}</option>)}</Select>
          <Select label={t("filter.pos")} value={q.get("pos") ?? ""} onChange={(e) => set({ pos: e.target.value })}><option value="">{t("filter.all")}</option>{POS.map((p) => <option key={p} value={p}>{t(`pos.${p}`)}</option>)}</Select>
          <Select label={t("filter.sort")} value={q.get("sort") ?? ""} onChange={(e) => set({ sort: e.target.value })}><option value="">{t("sort.syllabus")}</option><option value="pinyin">{t("sort.pinyin")}</option><option value="newest">{t("sort.newest")}</option></Select>
          {user && <Select label={t("filter.mine")} value={q.get("mine") ?? ""} onChange={(e) => set({ mine: e.target.value })}><option value="">{t("filter.all")}</option>{["saved", "learning", "known", "weak"].map((x) => <option key={x} value={x}>{t(`mine.${x}`)}</option>)}</Select>}
        </div>
      )}
      {!dictionary && <div className="mt-4"><Button variant="secondary" small onClick={async () => router.push(href(`/vocabulary/${(await api<{ data: Word }>(`/words/random${level ? `?level=${level}` : ""}`)).data.id}`))}>{t("vocabulary.random")}</Button></div>}
      <div className="mt-6">
        {dictionary && !term ? <Empty title={t("dictionary.empty")}>{t("dictionary.emptyText")}</Empty> : (
          <State of={list} rows={6}>{(d) => (
            <>
              <p aria-live="polite" className="mb-3 text-sm text-muted">{t("filter.found", { n: d.meta.total })}</p>
              {d.data.length ? <ul className="grid gap-3 lg:grid-cols-2">{d.data.map((w) => <WordRow key={`${w.id}${w.saved}`} w={w} />)}</ul> : <Empty title={t("filter.none")}>{t("filter.noneText")}</Empty>}
              <Pager meta={d.meta} onPage={(p) => set({ page: String(p) })} />
            </>
          )}</State>
        )}
      </div>
    </>
  );
}

export function SentenceLine({ s }: { s: Sentence }) {
  return <li className="flex items-start gap-3 border-t border-line py-3 first:border-0"><div className="flex-1"><p lang="zh-CN" className="font-zh text-xl">{s.zh}</p><Pinyin className="text-sm">{s.pinyin}</Pinyin><Meaning of={s.text} className="mt-1 block" /></div><Speak text={s.zh} audio={s.audio} /></li>;
}

type Full = Word & {
  sentences: Sentence[]; related: { id: number; hanzi: string; pinyin: string; meaning: Text; type: string }[]; topics: { id: number; name: Text }[]; characters: string[];
  grammar: { id: number; pattern: string; title: Text }[]; provenance: Provenance; previous: number | null; next: number | null; card: { state: string; due_at: string | null } | null;
};
export function WordView({ id, initial }: { id: string; initial: { data: Full } }) {
  const { t, pick } = useI18n();
  const r = useApi<{ data: Full }>(`/words/${id}`, initial);
  const save = useSave();
  const w = r.data!.data;
  return (
    <article className="mx-auto max-w-3xl">
      <nav className="mb-4 flex justify-between text-sm font-semibold text-brand">{w.previous ? <A href={`/vocabulary/${w.previous}`}>← {t("common.previous")}</A> : <span />}{w.next ? <A href={`/vocabulary/${w.next}`}>{t("common.next")} →</A> : <span />}</nav>
      <header className="flex flex-wrap items-center gap-6">
        <div className="flex">{[...w.hanzi].map((c, i) => <div key={i} className="tile w-24 sm:w-32"><span lang="zh-CN" className="font-zh text-6xl sm:text-7xl">{c}</span></div>)}</div>
        <div className="min-w-52 flex-1">
          <h1 className="sr-only">{w.hanzi} {w.pinyin}</h1>
          <Pinyin className="font-head text-3xl font-bold">{w.pinyin}</Pinyin>
          <Meaning of={w.meaning} className="mt-1 block text-lg" />
          <p className="mt-2 flex flex-wrap gap-2"><Badge tone="brand">HSK {w.level}</Badge>{w.pos?.map((p) => <Badge key={p}>{t(`pos.${p}`)}</Badge>)}{w.traditional && w.traditional !== w.hanzi && <Badge>{t("word.traditional")}: <span lang="zh-TW" className="ml-1 font-zh">{w.traditional}</span></Badge>}</p>
        </div>
      </header>
      <div className="mt-5 flex flex-wrap items-center gap-3"><Speak text={w.hanzi} audio={w.audio} /><Star on={w.saved} onClick={() => save.bookmark("word", w.id, () => r.reload())} />{w.card ? <Badge tone="brand">{t(`card.${w.card.state}`)}</Badge> : <Button variant="secondary" small onClick={() => save.addCards({ word_ids: [w.id] }, r.reload)}>{t("cards.addOne")}</Button>}</div>
      <section className="mt-8"><h2 className="text-2xl">{t("word.examples")}</h2>{w.locked ? <div className="mt-3"><Locked /></div> : w.sentences.length ? <ul className="mt-2">{w.sentences.map((s) => <SentenceLine key={s.id} s={s} />)}</ul> : <p className="mt-2 text-muted">{t("word.noExamples")}</p>}</section>
      <section className="mt-8"><h2 className="text-2xl">{t("word.characters")}</h2><div className="mt-3 flex gap-2">{w.characters.map((c) => <A key={c} href={`/hanzi/${encodeURIComponent(c)}`} lang="zh-CN" className="tile w-16 font-zh text-3xl hover:text-brand"><span>{c}</span></A>)}</div></section>
      {w.related.length > 0 && <section className="mt-8"><h2 className="text-2xl">{t("word.related")}</h2><ul className="mt-3 grid gap-2 sm:grid-cols-2">{w.related.map((x) => <li key={x.id}><A href={`/vocabulary/${x.id}`} className="card flex items-center gap-3 p-3 hover:border-brand"><span lang="zh-CN" className="font-zh text-2xl">{x.hanzi}</span><span><Pinyin className="text-sm">{x.pinyin}</Pinyin><span className="block">{pick(x.meaning)}</span></span>{x.type !== "related" && <span className="ml-auto"><Badge>{t(`relation.${x.type}`)}</Badge></span>}</A></li>)}</ul></section>}
      {w.grammar.length > 0 && <section className="mt-8"><h2 className="text-2xl">{t("word.grammar")}</h2><ul className="mt-2">{w.grammar.map((g) => <li key={g.id}><A href={`/grammar/${g.id}`} className="inline-flex min-h-10 items-center gap-2 text-brand underline"><span lang="zh-CN">{g.pattern}</span> {pick(g.title)}</A></li>)}</ul></section>}
      <ReviewNote of={w.provenance} />
    </article>
  );
}
