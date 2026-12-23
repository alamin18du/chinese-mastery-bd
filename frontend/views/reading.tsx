"use client";
import { useEffect, useState } from "react";
import { PracticeCard } from "@/components/question";
import { Badge, Button, Check, Empty, Input, Locked, PageHead, Pager, Select, State } from "@/components/ui";
import { Pinyin, ReviewNote, Speak } from "@/components/zh";
import { useApi } from "@/lib/api";
import { A, useI18n } from "@/lib/i18n";
import { chineseVoices, getRate, getVoice, play, setRate, setVoice, stopSpeaking } from "@/lib/speech";
import type { Audio, Page, Practice, Provenance, Sentence, Text } from "@/lib/types";
import { DoneButton } from "./grammar";
import { LevelSelect, useFilters, useSave } from "./words";

type Row = { slug: string; type: string; level: number; title_zh: string; title_pinyin: string | null; title: Text; sentences: number; locked: boolean; status: string | null };
export function ArticleList({ listening }: { listening?: boolean }) {
  const { t, pick } = useI18n();
  const { q, set } = useFilters();
  const level = q.get("level") ?? "";
  const type = q.get("type") ?? "";
  const r = useApi<Page<Row>>(`/articles?type=${listening ? "dialogue" : type || "article,story,dialogue"}&level=${level}&page=${q.get("page") ?? 1}`);
  return (
    <>
      <PageHead title={t(listening ? "nav.listening" : "nav.reading")}>{t(listening ? "listening.intro" : "reading.intro")}</PageHead>
      <div className="grid max-w-md grid-cols-2 gap-3"><LevelSelect value={level} onChange={(v) => set({ level: v })} />{!listening && <Select label={t("filter.type")} value={type} onChange={(e) => set({ type: e.target.value })}><option value="">{t("filter.all")}</option>{["article", "story", "dialogue"].map((x) => <option key={x} value={x}>{t(`type.${x}`)}</option>)}</Select>}</div>
      {listening && <div className="mt-6 grid gap-4 md:grid-cols-2"><VoiceSettings /><Dictation level={level || "1"} /></div>}
      <h2 className="mt-8 mb-3 text-2xl">{t(listening ? "listening.dialogues" : "reading.texts")}</h2>
      <State of={r}>{(d) => (
        <>
          {d.data.length ? <ul className="grid gap-3 md:grid-cols-2">{d.data.map((a) => <li key={a.slug}><A href={`/${listening ? "listening" : "reading"}/${a.slug}`} className="card flex h-full items-center gap-3 p-4 hover:border-brand"><span className="flex-1"><span lang="zh-CN" className="block font-zh text-xl">{a.title_zh}</span><span className="text-muted">{pick(a.title)}</span></span>{a.status === "completed" && <Badge tone="brand">{t("common.done")}</Badge>}<Badge tone={a.locked ? "gold" : "plain"}>{a.locked ? t("locked.badge") : `HSK ${a.level}`}</Badge></A></li>)}</ul> : <Empty title={t("filter.none")}>{t("filter.noneText")}</Empty>}
          <Pager meta={d.meta} onPage={(p) => set({ page: String(p) })} />
        </>
      )}</State>
      {listening && <p className="mt-6"><A href={`/exams/hsk-${level || 1}-listening-practice`} className="font-semibold text-brand underline">{t("listening.test")}</A></p>}
    </>
  );
}

export function VoiceSettings() {
  const { t } = useI18n();
  const [voices, setVoices] = useState<SpeechSynthesisVoice[]>();
  const [rate, setR] = useState(0.9);
  const [voice, setV] = useState("");
  useEffect(() => { chineseVoices().then(setVoices); setR(getRate()); setV(getVoice()); }, []);
  return (
    <section className="card p-4"><h2 className="text-xl">{t("audio.settings")}</h2>
      <label className="mt-3 block text-sm font-semibold">{t("audio.speed")}: {rate.toFixed(1)}×<input type="range" min="0.5" max="1.3" step="0.1" value={rate} onChange={(e) => { setR(+e.target.value); setRate(+e.target.value); }} className="mt-1 block h-11 w-full accent-[var(--brand)]" /></label>
      {voices && (voices.length ? <Select label={t("audio.voice")} hint={t("audio.voiceHint")} value={voice} onChange={(e) => { setV(e.target.value); setVoice(e.target.value); }}>{voices.map((v) => <option key={v.name} value={v.name}>{v.name}</option>)}</Select> : <p className="rounded-lg bg-gold-soft p-3 text-sm">{t("audio.none")}</p>)}
    </section>
  );
}

const plain = (s: string) => s.replace(/[\s\p{P}\p{S}]/gu, "");
export function Dictation({ level }: { level: string }) {
  const { t, pick } = useI18n();
  const r = useApi<{ data: Sentence[] }>(`/dictation?level=${level}`);
  const [i, setI] = useState(0);
  const [text, setText] = useState("");
  const [shown, setShown] = useState(false);
  useEffect(() => { setI(0); setText(""); setShown(false); }, [level]);
  return (
    <section className="card p-4"><h2 className="text-xl">{t("dictation.title")}</h2>
      <State of={r} rows={1}>{(d) => {
        if (!d.data.length) return <div className="mt-3"><Locked /></div>;
        const s = d.data[i];
        const ok = plain(text) === plain(s.zh);
        return (
          <div className="mt-3 space-y-3">
            <div className="flex items-center gap-3"><Speak text={s.zh} audio={s.audio} /><span className="text-sm text-muted">{t("dictation.hint", { n: i + 1, total: d.data.length })}</span></div>
            <Input label={t("dictation.type")} lang="zh-CN" value={text} disabled={shown} onChange={(e) => setText(e.target.value)} autoComplete="off" />
            {shown && <div aria-live="polite"><p className={`font-semibold ${ok ? "text-brand" : "text-seal"}`}>{ok ? t("q.correct") : t("q.incorrect")}</p><p lang="zh-CN" className="font-zh text-xl">{[...s.zh].map((c, k) => <span key={k} className={!ok && !text.includes(c) && plain(c) ? "text-seal underline" : ""}>{c}</span>)}</p><p className="text-sm"><Pinyin>{s.pinyin}</Pinyin></p><p className="text-muted">{pick(s.text)}</p></div>}
            {!shown ? <Button small disabled={!text.trim()} onClick={() => setShown(true)}>{t("q.check")}</Button> : <Button small onClick={() => { setShown(false); setText(""); if (i + 1 < d.data.length) setI(i + 1); else { setI(0); r.reload(); } }}>{t("common.next")}</Button>}
          </div>
        );
      }}</State>
    </section>
  );
}

type Token = { t: string; w?: number | null; p?: string; m?: string };
type Full = { id: number; slug: string; type: string; level: number; title_zh: string; title_pinyin: string | null; title: Text; locked: boolean; sentences: { id: number; speaker: string | null; zh: string; pinyin: string; tokens: Token[] | null; text: Text; audio: Audio }[]; glossary: Record<string, { hanzi: string; pinyin: string; meaning: Text; level: number }>; questions: Practice[]; provenance: Provenance };
export function ArticleView({ slug, initial, listening }: { slug: string; initial: { data: Full }; listening?: boolean }) {
  const { t, pick } = useI18n();
  const save = useSave();
  const r = useApi<{ data: Full }>(`/articles/${slug}`, initial);
  const [py, setPy] = useState(false);
  const [tr, setTr] = useState(false);
  const [show, setShow] = useState(!listening);
  const [word, setWord] = useState<{ t: Token; key: string }>();
  const [playing, setPlaying] = useState(-1);
  const a = r.data!.data;
  useEffect(() => stopSpeaking, []);
  const playAll = async () => {
    for (let i = 0; i < a.sentences.length; i++) {
      setPlaying(i);
      const s = a.sentences[i];
      if (!(await play([{ t: s.zh, s: s.speaker ?? undefined }], s.audio))) break;
    }
    setPlaying(-1);
  };
  const g = word?.t.w ? a.glossary[word.t.w] : undefined;
  return (
    <article className="mx-auto max-w-3xl">
      <p className="flex gap-2"><Badge tone="brand">HSK {a.level}</Badge><Badge>{t(`type.${a.type}`)}</Badge></p>
      <h1 lang="zh-CN" className="mt-2 font-zh text-4xl">{a.title_zh}</h1><p className="mt-1 text-lg text-muted">{pick(a.title)}</p>
      <div className="mt-5 flex flex-wrap items-center gap-x-6 gap-y-2 border-y border-line py-2">
        <Button small onClick={playing >= 0 ? () => { stopSpeaking(); setPlaying(-1); } : playAll}>{playing >= 0 ? t("audio.stop") : t("audio.playAll")}</Button>
        {listening && <Check label={t("listening.showText")} checked={show} onChange={(e) => setShow(e.target.checked)} />}
        <Check label={t("reading.pinyin")} checked={py} onChange={(e) => setPy(e.target.checked)} /><Check label={t("reading.translation")} checked={tr} onChange={(e) => setTr(e.target.checked)} />
      </div>
      <p className="mt-3 text-sm text-muted">{listening && !show ? t("listening.hint") : t("reading.tapHint")}</p>
      <div className="mt-4 space-y-4">
        {a.sentences.map((s, i) => (
          <div key={s.id} className={`flex items-start gap-3 rounded-lg p-2 ${playing === i ? "bg-brand-soft" : ""}`}>
            <Speak text={s.zh} audio={s.audio} />
            <div className="flex-1">
              {s.speaker && <span className="mr-2 font-semibold text-muted">{s.speaker}:</span>}
              {show ? <span lang="zh-CN" className="font-zh text-2xl leading-relaxed">{(s.tokens ?? [{ t: s.zh }]).map((k, j) => { const key = `${s.id}-${j}`; return k.w || k.m ? <button key={j} type="button" aria-pressed={word?.key === key} onClick={() => setWord(word?.key === key ? undefined : { t: k, key })} className={`rounded px-px underline decoration-line decoration-dotted underline-offset-8 hover:bg-brand-soft ${word?.key === key ? "bg-brand-soft text-brand" : ""}`}>{k.t}</button> : <span key={j}>{k.t}</span>; })}</span> : <span className="text-muted">{t("listening.hidden")}</span>}
              {show && py && <p><Pinyin>{s.pinyin}</Pinyin></p>}{tr && <p className="text-muted">{pick(s.text)}</p>}
            </div>
          </div>
        ))}
      </div>
      {word && (
        <div role="status" className="sticky bottom-4 z-10 mt-4 flex items-center gap-4 rounded-xl border border-line bg-surface p-4 shadow-lg">
          <span lang="zh-CN" className="font-zh text-3xl">{word.t.t}</span>
          <span className="flex-1"><Pinyin className="font-semibold">{g?.pinyin ?? word.t.p ?? ""}</Pinyin><span className="block">{g ? pick(g.meaning) : word.t.m}</span></span>
          {g && <span className="flex flex-col items-end gap-1 text-sm"><A href={`/vocabulary/${word.t.w}`} className="font-semibold text-brand underline">{t("reading.more")}</A><button type="button" className="font-semibold text-brand underline" onClick={() => save.addCards({ word_ids: [word.t.w] })}>{t("cards.addOne")}</button></span>}
          <button type="button" aria-label={t("common.close")} className="size-10 text-2xl text-muted" onClick={() => setWord(undefined)}>×</button>
        </div>
      )}
      {a.locked ? <div className="mt-6"><Locked /></div> : <section className="mt-10"><h2 className="text-2xl">{t("reading.questions")}</h2><div className="mt-3 space-y-4">{a.questions.map((q, i) => <PracticeCard key={q.id} q={q} n={i + 1} />)}</div><div className="mt-6"><DoneButton type="article" id={a.id} skill={listening ? "listening" : "reading"} status={null} onDone={r.reload} /></div></section>}
      <ReviewNote of={a.provenance} />
    </article>
  );
}
