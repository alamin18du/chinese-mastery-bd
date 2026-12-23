"use client";
import { useEffect, useRef, useState } from "react";
import { Area, Badge, Button, Input, Locked, Modal, PageHead, State, useToast } from "@/components/ui";
import { Pinyin, Speak, StrokePad, ReviewNote, Meaning } from "@/components/zh";
import { api, useApi } from "@/lib/api";
import { useAuth, useErrorText } from "@/lib/auth";
import { A, useI18n } from "@/lib/i18n";
import type { Bootstrap, Page, Provenance, Text } from "@/lib/types";
import { LevelSelect, SearchBox, useFilters } from "./words";
import { DoneButton } from "./grammar";
import { Pager } from "@/components/ui";

type Prompt = { id: number; level: number; locked: boolean; question_zh: string; question_pinyin: string; question: Text; sample_zh?: string; sample_pinyin?: string; sample?: Text };
type Rec = { id: number; prompt_id: number; match_percent: number | null; transcript: string | null; created_at: string; url: string };
type Recogniser = { lang: string; onresult: (e: { results: { transcript: string }[][] }) => void; start: () => void; stop: () => void };

export function SpeakingPage() {
  const { t } = useI18n();
  const { user } = useAuth();
  const { q, set } = useFilters();
  const level = q.get("level") ?? "1";
  const r = useApi<{ data: Prompt[] }>(`/speaking?level=${level}`);
  const mine = useApi<{ data: Rec[] }>(user?.verified ? "/me/recordings" : null);
  const boot = useApi<Bootstrap>("/bootstrap");
  useEffect(() => { if (r.data && location.hash) document.querySelector(location.hash)?.scrollIntoView(); }, [r.data]);
  return (
    <>
      <PageHead title={t("nav.speaking")}>{t("speaking.intro")}</PageHead>
      <div className="flex flex-wrap items-end gap-4"><div className="w-40"><LevelSelect all={false} value={level} onChange={(v) => set({ level: v })} /></div><A href="/pinyin" className="min-h-11 content-center font-semibold text-brand underline">{t("speaking.tones")}</A></div>
      <p className="mt-4 rounded-lg bg-gold-soft p-3 text-sm text-gold-ink">{t("speaking.notice")}</p>
      <div className="mt-6 space-y-4"><State of={r}>{(d) => d.data.map((p) => <SpeakingCard key={p.id} p={p} records={mine.data?.data.filter((x) => x.prompt_id === p.id) ?? []} reload={mine.reload} match={(user?.rank ?? 0) >= (boot.data?.settings.speech_match_min_rank ?? 3)} />)}</State></div>
    </>
  );
}

function SpeakingCard({ p, records, reload, match }: { p: Prompt; records: Rec[]; reload: () => void; match: boolean }) {
  const { t, pick, date } = useI18n();
  const { user } = useAuth();
  const toast = useToast();
  const text = useErrorText();
  const [state, setState] = useState<"idle" | "on" | "saving">("idle");
  const [sample, setSample] = useState(false);
  const rec = useRef<{ media: MediaRecorder; speech?: Recogniser; timer: number }>(null);
  useEffect(() => () => { if (rec.current?.media.state === "recording") rec.current.media.stop(); }, []);
  const start = async () => {
    let stream: MediaStream;
    try { stream = await navigator.mediaDevices.getUserMedia({ audio: true }); } catch { return toast(t("speaking.noMic"), true); }
    const type = ["audio/webm", "audio/mp4", "audio/ogg"].find((x) => MediaRecorder.isTypeSupported(x));
    const media = new MediaRecorder(stream, type ? { mimeType: type } : undefined);
    const chunks: Blob[] = [];
    let heard = "";
    let speech: Recogniser | undefined;
    const Ctor = (window as unknown as { webkitSpeechRecognition?: new () => Recogniser; SpeechRecognition?: new () => Recogniser });
    const Rec = Ctor.SpeechRecognition ?? Ctor.webkitSpeechRecognition;
    if (match && Rec) {
      speech = new Rec();
      speech.lang = "zh-CN";
      speech.onresult = (e) => { heard = [...e.results].map((x) => x[0].transcript).join(""); };
      try { speech.start(); } catch { speech = undefined; }
    }
    media.ondataavailable = (e) => chunks.push(e.data);
    media.onstop = async () => {
      clearTimeout(rec.current?.timer);
      stream.getTracks().forEach((x) => x.stop());
      setState("saving");
      if (speech) await new Promise((r) => setTimeout(r, 900));   // the last words arrive a moment later
      const f = new FormData();
      const mime = media.mimeType.split(";")[0];
      f.set("prompt_id", String(p.id));
      f.set("audio", new Blob(chunks, { type: mime }), `answer.${mime.split("/")[1]}`);
      if (heard) f.set("transcript", heard);
      try { await api("/me/recordings", "POST", f); toast(t("speaking.saved")); reload(); } catch (e) { toast(text(e), true); }
      setState("idle");
    };
    rec.current = { media, speech, timer: window.setTimeout(() => media.state === "recording" && media.stop(), 60000) };
    media.start();
    setState("on");
  };
  const stop = () => { rec.current?.speech?.stop(); rec.current?.media.stop(); };
  return (
    <section id={`s${p.id}`} className="card p-5">
      <div className="flex items-start gap-3"><div className="flex-1"><h2 lang="zh-CN" className="font-zh text-2xl">{p.question_zh}</h2><Pinyin>{p.question_pinyin}</Pinyin><p className="text-muted">{pick(p.question)}</p></div><Speak text={p.question_zh} /></div>
      {p.locked ? <div className="mt-4"><Locked /></div> : (
        <>
          <div className="mt-4 flex flex-wrap gap-3">
            {user?.verified ? <Button variant={state === "on" ? "danger" : "primary"} busy={state === "saving"} onClick={state === "on" ? stop : start}>{state === "on" ? t("speaking.stop") : t("speaking.record")}</Button> : <A href="/login" className="min-h-11 content-center font-semibold text-brand underline">{t("speaking.signIn")}</A>}
            <Button variant="secondary" aria-expanded={sample} onClick={() => setSample(!sample)}>{t(sample ? "speaking.hideSample" : "speaking.showSample")}</Button>
          </div>
          <p aria-live="polite" className="sr-only">{state === "on" ? t("speaking.recording") : ""}</p>
          {sample && <div className="mt-4 flex items-start gap-3 rounded-lg bg-sunken p-3"><div className="flex-1"><p lang="zh-CN" className="font-zh text-xl">{p.sample_zh}</p><Pinyin className="text-sm">{p.sample_pinyin!}</Pinyin><p className="text-muted">{pick(p.sample)}</p></div><Speak text={p.sample_zh!} /></div>}
          {records.length > 0 && <ul className="mt-4 space-y-3 border-t border-line pt-3">{records.map((x) => <li key={x.id} className="flex flex-wrap items-center gap-3"><audio controls preload="none" src={x.url} className="h-11 max-w-full" /><span className="text-sm text-muted">{date(x.created_at, true)}</span>{x.match_percent !== null && <Badge>{t("speaking.match", { n: x.match_percent })}</Badge>}{x.transcript && <span lang="zh-CN" className="font-zh text-sm">{x.transcript}</span>}<Button small variant="quiet" onClick={async () => { await api(`/me/recordings/${x.id}`, "DELETE"); reload(); }}>{t("common.delete")}</Button></li>)}</ul>}
        </>
      )}
    </section>
  );
}

type WPrompt = { id: number; level: number; locked: boolean; title: Text; task?: Text; outline?: Text; keywords?: string[]; model_zh?: string; model_pinyin?: string; model?: Text; suggested_length: number | null; mine?: string };
export function WritingPage() {
  const { t } = useI18n();
  const { q, set } = useFilters();
  const level = q.get("level") ?? "1";
  const r = useApi<{ data: WPrompt[] }>(`/writing?level=${level}`);
  return (
    <>
      <PageHead title={t("nav.writing")}>{t("writing.intro")}</PageHead>
      <div className="w-40"><LevelSelect all={false} value={level} onChange={(v) => set({ level: v })} /></div>
      <div className="mt-6 space-y-4"><State of={r}>{(d) => d.data.map((w) => <WritingCard key={w.id} w={w} />)}</State></div>
      <p className="mt-6"><A href={`/exams/hsk-${level}-writing-practice`} className="font-semibold text-brand underline">{t("writing.quiz")}</A> · <A href="/hanzi" className="font-semibold text-brand underline">{t("writing.strokes")}</A></p>
    </>
  );
}
function WritingCard({ w }: { w: WPrompt }) {
  const { t, pick } = useI18n();
  const { user } = useAuth();
  const toast = useToast();
  const text = useErrorText();
  const [body, setBody] = useState(w.mine ?? "");
  const [model, setModel] = useState(false);
  if (w.locked) return <section className="card p-5"><h2 className="mb-3 text-xl">{pick(w.title)}</h2><Locked /></section>;
  const used = w.keywords!.filter((k) => body.includes(k));
  return (
    <section id={`w${w.id}`} className="card p-5">
      <h2 className="text-xl">{pick(w.title)}</h2><p>{pick(w.task)}</p>
      <ul className="mt-2 list-disc pl-5 text-muted">{pick(w.outline).split("\n").map((x) => <li key={x}>{x}</li>)}</ul>
      <p className="mt-3 flex flex-wrap items-center gap-2 text-sm">{t("writing.keywords")}: {w.keywords!.map((k) => <Badge key={k} tone={used.includes(k) ? "brand" : "plain"}><span lang="zh-CN" className="font-zh text-base">{k}</span></Badge>)}</p>
      <div className="mt-3"><Area label={t("writing.yours")} lang="zh-CN" value={body} maxLength={3000} onChange={(e) => setBody(e.target.value)} hint={t("writing.count", { n: [...body.replace(/\s/g, "")].length, goal: w.suggested_length ?? 30 })} /></div>
      <div className="mt-3 flex flex-wrap gap-3">{user?.verified && <Button disabled={!body.trim()} onClick={async () => { try { await api("/me/writing", "POST", { prompt_id: w.id, body }); toast(t("writing.saved")); } catch (e) { toast(text(e), true); } }}>{t("common.save")}</Button>}<Button variant="secondary" aria-expanded={model} onClick={() => setModel(!model)}>{t(model ? "writing.hideModel" : "writing.showModel")}</Button></div>
      {model && <div className="mt-4 rounded-lg bg-sunken p-3"><p lang="zh-CN" className="font-zh text-xl">{w.model_zh}</p><p className="mt-1 text-sm"><Pinyin>{w.model_pinyin!}</Pinyin></p><p className="mt-1 text-muted">{pick(w.model)}</p></div>}
      <p className="mt-3 text-sm text-muted">{t("writing.notice")}</p>
    </section>
  );
}

type CRow = { id: number; hanzi: string; pinyin: string[]; radical: string | null; strokes: number | null; level: number; meaning: Text; locked: boolean };
export function HanziList() {
  const { t, pick } = useI18n();
  const { q, set } = useFilters();
  const r = useApi<Page<CRow>>(`/characters?${q}`);
  return (
    <>
      <PageHead title={t("nav.hanzi")}>{t("hanzi.intro")}</PageHead>
      <SearchBox label={t("hanzi.search")} value={q.get("q") ?? ""} onSearch={(v) => set({ q: v })} />
      <div className="mt-4 w-40"><LevelSelect value={q.get("level") ?? ""} onChange={(v) => set({ level: v })} /></div>
      <div className="mt-6"><State of={r}>{(d) => <><ul className="grid grid-cols-3 gap-3 sm:grid-cols-5 lg:grid-cols-8">{d.data.map((c) => <li key={c.id}><A href={`/hanzi/${encodeURIComponent(c.hanzi)}`} className="group block text-center"><span className="tile group-hover:text-brand"><span lang="zh-CN" className="font-zh text-5xl">{c.hanzi}</span></span><Pinyin className="text-sm font-semibold">{c.pinyin[0]}</Pinyin><span className="block truncate text-sm text-muted">{pick(c.meaning).split(/[;,；]/)[0]}</span></A></li>)}</ul><Pager meta={d.meta} onPage={(p) => set({ page: String(p) })} /></>}</State></div>
    </>
  );
}
type CFull = CRow & { writing_level: number | null; stroke_data: { strokes: string[]; medians: number[][][] } | null; words: { id: number; hanzi: string; pinyin: string; meaning: Text; level: number }[]; provenance: Provenance; previous: string | null; next: string | null; status: string | null };
export function HanziView({ hanzi, initial }: { hanzi: string; initial: { data: CFull } }) {
  const { t, pick } = useI18n();
  const { user } = useAuth();
  const r = useApi<{ data: CFull }>(`/characters/${encodeURIComponent(hanzi)}`, initial);
  const c = r.data!.data;
  return (
    <article className="mx-auto max-w-3xl">
      <nav className="mb-4 flex justify-between text-sm font-semibold text-brand">{c.previous ? <A href={`/hanzi/${encodeURIComponent(c.previous)}`}>← {c.previous}</A> : <span />}{c.next ? <A href={`/hanzi/${encodeURIComponent(c.next)}`}>{c.next} →</A> : <span />}</nav>
      <div className="grid gap-8 sm:grid-cols-[auto_1fr]">
        {c.stroke_data ? <StrokePad hanzi={c.hanzi} data={c.stroke_data} onDone={() => user?.verified && api("/me/progress", "POST", { type: "character", id: c.id, status: "completed" }).then(r.reload).catch(() => {})} /> : <Locked />}
        <div><h1 lang="zh-CN" className="font-zh text-5xl">{c.hanzi}</h1><p className="mt-1 flex items-center gap-3"><Pinyin className="font-head text-2xl font-bold">{c.pinyin.join(", ")}</Pinyin><Speak text={c.hanzi} /></p><Meaning of={c.meaning} className="text-lg" />
          <dl className="mt-4 grid grid-cols-2 gap-3 text-sm">{[[t("hanzi.strokes"), c.strokes], [t("hanzi.radical"), c.radical], [t("filter.level"), `HSK ${c.level}`], [t("hanzi.writingLevel"), c.writing_level ? `HSK ${c.writing_level}` : "–"]].map(([k, v]) => <div key={k as string}><dt className="text-muted">{k}</dt><dd className="text-lg font-semibold">{v}</dd></div>)}</dl>
          <div className="mt-3"><DoneButton type="character" id={c.id} status={c.status} onDone={r.reload} /></div></div>
      </div>
      <section className="mt-8"><h2 className="text-2xl">{t("hanzi.words")}</h2><ul className="mt-3 grid gap-2 sm:grid-cols-2">{c.words.map((w) => <li key={w.id}><A href={`/vocabulary/${w.id}`} className="card flex items-center gap-3 p-3 hover:border-brand"><span lang="zh-CN" className="font-zh text-2xl">{w.hanzi}</span><span><Pinyin className="text-sm">{w.pinyin}</Pinyin><span className="block">{pick(w.meaning)}</span></span></A></li>)}</ul></section>
      <ReviewNote of={c.provenance} />
    </article>
  );
}

type Unit = { symbol: string; group: string | null; guide: Text; name: Text; examples: { zh: string; pinyin: string; bn?: string; spoken?: string }[] };
export function PinyinPage({ initial }: { initial: { data: Record<string, Unit[]> } }) {
  const { t, pick } = useI18n();
  const d = initial.data;
  const shape: Record<string, string> = { "1": "M5 12H95", "2": "M5 45L95 8", "3": "M5 25Q45 75 60 48T95 20", "4": "M5 8L95 50", "0": "M44 30h12" };
  return (
    <>
      <PageHead title={t("nav.pinyin")}>{t("pinyin.intro")}</PageHead>
      <h2 className="text-2xl">{t("pinyin.tones")}</h2>
      <div className="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">{d.tone.map((x) => <div key={x.symbol} className="card p-4"><div className="flex items-start justify-between"><span className="font-head text-4xl font-bold" style={{ color: `var(--tone${x.group})` }}>{x.symbol}</span><Speak text={x.examples[0].zh} /></div><svg viewBox="0 0 100 60" className="my-2 h-12 w-full" aria-hidden><path d={shape[x.group!]} fill="none" stroke={`var(--tone${x.group})`} strokeWidth="5" strokeLinecap="round" /></svg><h3>{pick(x.name)}</h3><p className="text-sm text-muted">{pick(x.guide)}</p></div>)}</div>
      <TonePractice pairs={d.pair} tones={d.tone} />
      <h2 className="mt-10 text-2xl">{t("pinyin.sandhi")}</h2>
      <div className="mt-3 grid gap-4 md:grid-cols-2">{d.sandhi.map((x) => <div key={x.symbol} className="card p-4"><h3>{pick(x.name)}</h3><p className="text-muted">{pick(x.guide)}</p><ul className="mt-2">{x.examples.map((e) => <li key={e.zh} className="flex items-center gap-3"><span lang="zh-CN" className="font-zh text-lg">{e.zh}</span><Pinyin>{e.pinyin}</Pinyin> → <Pinyin className="font-semibold">{e.spoken!}</Pinyin><span className="ml-auto"><Speak text={e.zh} /></span></li>)}</ul></div>)}</div>
      {(["initial", "final"] as const).map((k) => <section key={k}><h2 className="mt-10 text-2xl">{t(`pinyin.${k}s`)}</h2><ul className="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">{d[k].map((x) => <li key={x.symbol} className="card flex items-center gap-3 p-3"><span className="w-14 font-head text-2xl font-bold">{x.symbol}</span><span className="flex-1 text-sm">{pick(x.guide)}<span className="block text-muted"><span lang="zh-CN" className="font-zh">{x.examples[0].zh}</span> {x.examples[0].pinyin}</span></span><Speak text={x.examples[0].zh} /></li>)}</ul></section>)}
    </>
  );
}
/** Listen to one of two similar sounds and choose which it was. */
function TonePractice({ pairs, tones }: { pairs: Unit[]; tones: Unit[] }) {
  const { t, pick } = useI18n();
  const sets = [{ name: t("pinyin.tones"), guide: "", words: [tones.slice(0, 4).map((x) => x.examples[0])] }, ...pairs.map((p) => ({ name: p.symbol, guide: pick(p.guide), words: p.examples as unknown as { zh: string; pinyin: string }[][] }))];
  const [set, setSet] = useState(0);
  const [round, setRound] = useState<{ row: number; right: number; choice?: number }>({ row: 0, right: 0 });
  const [score, setScore] = useState([0, 0]);
  const next = (s = set) => { const row = Math.floor(Math.random() * sets[s].words.length); setRound({ row, right: Math.floor(Math.random() * sets[s].words[row].length) }); };
  const row = sets[set].words[round.row] ?? sets[set].words[0];
  return (
    <section className="card mt-8 p-5"><h2 className="text-2xl">{t("pinyin.practice")}</h2>
      <div className="mt-3 flex flex-wrap gap-2">{sets.map((s, i) => <button key={i} type="button" aria-pressed={i === set} onClick={() => { setSet(i); setScore([0, 0]); next(i); }} className={`min-h-11 rounded-lg border px-3 font-semibold ${i === set ? "border-brand bg-brand-soft text-brand" : "border-line"}`}>{s.name}</button>)}</div>
      {sets[set].guide && <p className="mt-3 text-muted">{sets[set].guide}</p>}
      <div className="mt-4 flex flex-wrap items-center gap-3"><Speak big text={row[round.right]?.zh ?? row[0].zh} />{row.map((w, i) => <button key={w.zh} type="button" disabled={round.choice !== undefined} onClick={() => { setRound({ ...round, choice: i }); setScore([score[0] + (i === round.right ? 1 : 0), score[1] + 1]); }} className={`min-h-14 min-w-20 rounded-lg border px-4 text-xl font-semibold ${round.choice !== undefined && i === round.right ? "border-brand bg-brand-soft" : round.choice === i ? "border-seal bg-seal-soft" : "border-line hover:border-brand"}`}>{w.pinyin}{round.choice !== undefined && <span lang="zh-CN" className="block font-zh text-base">{w.zh}</span>}</button>)}{round.choice !== undefined && <Button small onClick={() => next()}>{t("common.next")}</Button>}</div>
      <p aria-live="polite" className="mt-3 text-sm text-muted">{round.choice !== undefined && `${round.choice === round.right ? t("q.correct") : t("q.incorrect")} `}{score[1] > 0 && t("pinyin.score", { right: score[0], total: score[1] })}</p>
    </section>
  );
}
