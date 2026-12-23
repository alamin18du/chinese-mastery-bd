"use client";
import { useRouter } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { Answer } from "@/components/question";
import { Badge, Button, ErrorBox, LinkButton, Loading, Locked, Modal, PageHead, Pager, Progress, State, Table, useToast } from "@/components/ui";
import { Pinyin, Speak } from "@/components/zh";
import { api, ApiError, useApi } from "@/lib/api";
import { useAuth, useErrorText, useMember } from "@/lib/auth";
import { A, useI18n } from "@/lib/i18n";
import { stopSpeaking } from "@/lib/speech";
import type { Audio, Option, Page, Text } from "@/lib/types";
import type { Exam } from "./courses";
import { LevelSelect, useFilters } from "./words";

type Test = { slug: string; kind: string; skill: string | null; level: number; title: Text; minutes: number | null; questions: number; pass_percent: number; locked: boolean };
export function ExamList() {
  const { t, pick } = useI18n();
  const { user } = useAuth();
  const { q, set } = useFilters();
  const level = q.get("level") ?? "";
  const r = useApi<Page<Test>>(`/tests?level=${level}`);
  const row = (x: Test) => <li key={x.slug}><A href={`/exams/${x.slug}`} className="card flex h-full items-center gap-3 p-4 hover:border-brand"><span className="flex-1"><span className="block font-semibold">{pick(x.title)}</span><span className="text-sm text-muted">{t("exam.questions", { n: x.questions })}{x.minutes && ` · ${t("exam.minutes", { n: x.minutes })}`}</span></span>{x.locked && <Badge tone="gold">{t("locked.badge")}</Badge>}</A></li>;
  return (
    <>
      <PageHead title={t("nav.exams")}>{t("exam.intro")}</PageHead>
      <p className="mb-6 rounded-lg bg-gold-soft p-3 text-sm text-gold-ink">{t("exam.disclaimer")}</p>
      <div className="flex items-end justify-between gap-4"><div className="w-40"><LevelSelect value={level} onChange={(v) => set({ level: v })} /></div>{user && <LinkButton variant="secondary" href="/attempts">{t("exam.history")}</LinkButton>}</div>
      <State of={r}>{(d) => <>{(["mock", "practice"] as const).map((k) => <section key={k} className="mt-8"><h2 className="text-2xl">{t(`exam.${k}`)}</h2><p className="text-muted">{t(`exam.${k}Text`)}</p><ul className="mt-3 grid gap-3 md:grid-cols-2 lg:grid-cols-3">{d.data.filter((x) => x.kind === k).map(row)}</ul></section>)}</>}</State>
    </>
  );
}

export function ExamStart({ slug }: { slug: string }) {
  const { t, pick, date, num } = useI18n();
  const { user } = useAuth();
  const router = useRouter();
  const { href } = useI18n();
  const toast = useToast();
  const text = useErrorText();
  const [busy, setBusy] = useState(false);
  const r = useApi<{ data: Test & { exam: Exam | null; attempts: { id: number; score: number; max_score: number; submitted_at: string }[] } }>(`/tests/${slug}`);
  const start = async () => {
    if (!user) return router.push(`${href("/login")}?next=${encodeURIComponent(location.pathname)}`);
    setBusy(true);
    try { router.push(href(`/attempts/${(await api<{ id: number }>(`/tests/${slug}/attempts`, "POST")).id}`)); } catch (e) { toast(text(e), true); setBusy(false); }
  };
  return (
    <State of={r}>{({ data: x }) => (
      <div className="mx-auto max-w-2xl"><h1 className="text-3xl md:text-4xl">{pick(x.title)}</h1>
        <p className="mt-2 text-lg text-muted">{t("exam.questions", { n: x.questions })}{x.minutes ? ` · ${t("exam.minutes", { n: x.minutes })}` : ` · ${t("exam.noLimit")}`} · {t("exam.pass", { n: x.pass_percent })}</p>
        {x.exam && <><ul className="mt-4 space-y-1">{x.exam.sections.map((s) => <li key={s.section}>{t("courses.examPart", { name: t(`skill.${s.section}`), questions: s.questions, minutes: s.minutes })}</li>)}</ul><p className="mt-3 text-sm text-muted">{t("exam.mockNote")}</p></>}
        {x.locked ? <div className="mt-6"><Locked /></div> : <Button className="mt-6" busy={busy} onClick={start}>{t("exam.start")}</Button>}
        <p className="mt-4 text-sm text-muted">{t("exam.disclaimer")}</p>
        {x.attempts.length > 0 && <section className="mt-8"><h2 className="mb-3 text-2xl">{t("exam.previous")}</h2><Table caption={t("exam.previous")} head={[t("common.date"), t("exam.score"), ""]} rows={x.attempts.map((a) => [date(a.submitted_at, true), `${num(a.score)} / ${num(a.max_score)}`, <A key="a" href={`/attempts/${a.id}`} className="font-semibold text-brand underline">{t("exam.review")}</A>])} /></section>}
      </div>
    )}</State>
  );
}

type Q = { id: number; section: string; type: "choice" | "order" | "text"; format: string | null; stem_zh: string | null; stem_pinyin: string | null; prompt: Text; script: { t: string; s?: string }[] | null; audio: Audio; options: Option[] | null; response: number | string | number[] | null; answer?: unknown; is_correct?: boolean; explanation?: Text };
type Attempt = { id: number; status: string; test: { slug: string; title: Text; kind: string; level: number; pass_percent: number }; seconds_left: number | null; score: number | null; max_score: number | null; breakdown: Record<string, { correct: number; total: number }> | null; questions: Q[] };

export function AttemptPage({ id }: { id: string }) {
  const member = useMember();
  const r = useApi<{ data: Attempt }>(member ? `/attempts/${id}` : null);
  if (!member || (!r.data && !r.error)) return <Loading />;
  if (!r.data) return <ErrorBox error={r.error} retry={r.reload} />;
  const a = r.data.data;
  return a.status === "submitted" ? <Result a={a} /> : <Running key={a.id} a={a} onEnd={(d) => r.setData({ data: d })} />;
}

function Running({ a, onEnd }: { a: Attempt; onEnd: (a: Attempt) => void }) {
  const { t, pick, num } = useI18n();
  const toast = useToast();
  const text = useErrorText();
  const [i, setI] = useState(0);
  const [answers, setAnswers] = useState<Record<number, Q["response"]>>(() => Object.fromEntries(a.questions.map((q) => [q.id, q.response])));
  const [left, setLeft] = useState(a.seconds_left);
  const [ask, setAsk] = useState(false);
  const [busy, setBusy] = useState(false);
  const [unsaved, setUnsaved] = useState(false);
  const timers = useRef<Record<number, { timer: number; value: Q["response"] }>>({});
  const head = useRef<HTMLHeadingElement>(null);
  const ending = useRef(false);
  const q = a.questions[i];
  const answered = (x: Q) => { const v = answers[x.id]; return x.type === "order" ? (v as number[])?.length === x.options!.length : v !== null && v !== undefined && v !== ""; };
  const count = a.questions.filter(answered).length;

  const send = async (id: number, value: Q["response"]) => {
    delete timers.current[id];
    try {
      await api(`/attempts/${a.id}/answers`, "PUT", { question_id: id, response: value });
      setUnsaved(false);
    } catch (e) {
      if (e instanceof ApiError && e.status === 409) return finish();
      // Kept here and sent again with the next change or on submit.
      timers.current[id] = { timer: 0, value };
      setUnsaved(true);
    }
  };
  const change = (value: Q["response"]) => {
    setAnswers((x) => ({ ...x, [q.id]: value }));
    clearTimeout(timers.current[q.id]?.timer);
    timers.current[q.id] = { value, timer: window.setTimeout(() => send(q.id, value), q.type === "choice" ? 0 : 600) };
  };
  const finish = async () => {
    if (ending.current) return;
    ending.current = true;
    setBusy(true);
    try {
      for (const [id, x] of Object.entries(timers.current)) { clearTimeout(x.timer); await api(`/attempts/${a.id}/answers`, "PUT", { question_id: +id, response: x.value }).catch((e) => { if (!(e instanceof ApiError && e.status === 409)) throw e; }); }
      onEnd((await api<{ data: Attempt }>(`/attempts/${a.id}/submit`, "POST")).data);
      window.scrollTo(0, 0);
    } catch (e) {
      ending.current = false;
      setBusy(false);
      setAsk(false);
      toast(text(e), true);
    }
  };
  const finishRef = useRef(finish);
  finishRef.current = finish;
  useEffect(() => {
    if (a.seconds_left === null) return;
    const end = Date.now() + a.seconds_left * 1000;   // measured by the clock, so a sleeping tab stays right
    const timer = setInterval(() => { const s = Math.max(0, Math.round((end - Date.now()) / 1000)); setLeft(s); if (s === 0) { clearInterval(timer); finishRef.current(); } }, 500);
    return () => clearInterval(timer);
  }, [a.seconds_left]);
  useEffect(() => stopSpeaking, [i]);
  const go = (n: number) => { setI(n); setTimeout(() => head.current?.focus(), 0); };
  return (
    <div className="mx-auto max-w-4xl">
      <div className="sticky top-16 z-20 -mx-4 flex items-center gap-4 border-b border-line bg-bg px-4 py-3"><p className="flex-1 truncate font-semibold">{pick(a.test.title)}</p>{left !== null && <p role="timer" className={`font-head text-xl font-bold tabular-nums ${left < 60 ? "text-seal" : ""}`}>{Math.floor(left / 60)}:{String(left % 60).padStart(2, "0")}</p>}<Button small onClick={() => setAsk(true)}>{t("exam.submit")}</Button></div>
      {unsaved && <p role="alert" className="mt-3 rounded-lg bg-seal-soft p-3 text-sm">{t("exam.unsaved")}</p>}
      <div className="mt-6 grid gap-8 md:grid-cols-[1fr_15rem]">
        <section className="card p-5">
          <h2 ref={head} tabIndex={-1} className="text-sm font-semibold text-muted">{t(`skill.${q.section}`)} · {t("exam.position", { n: i + 1, total: a.questions.length })}</h2>
          <p className="mt-2 text-lg">{pick(q.prompt)}</p>
          {(q.script || q.audio) && <div className="my-4 flex items-center gap-4"><Speak big text={q.script ?? ""} audio={q.audio} /><span className="text-sm text-muted">{q.audio ? t(`audio.${q.audio.origin}`) : t("audio.device")}</span></div>}
          {q.stem_zh && <p lang="zh-CN" className="my-3 font-zh text-2xl whitespace-pre-line">{q.stem_zh}</p>}
          {q.format === "pinyin_to_hanzi" && <p className="my-3 text-2xl"><Pinyin>{q.stem_pinyin!}</Pinyin></p>}
          <div className="mt-4"><Answer key={q.id} type={q.type} options={q.options} value={answers[q.id] ?? null} onChange={change} name={`q${q.id}`} /></div>
          <div className="mt-6 flex justify-between"><Button variant="secondary" disabled={i === 0} onClick={() => go(i - 1)}>{t("common.previous")}</Button>{i + 1 < a.questions.length ? <Button onClick={() => go(i + 1)}>{t("common.next")}</Button> : <Button onClick={() => setAsk(true)}>{t("exam.submit")}</Button>}</div>
        </section>
        <nav aria-label={t("exam.navigator")}><p className="mb-2 text-sm font-semibold">{t("exam.answered", { n: count, total: a.questions.length })}</p>
          {[...new Set(a.questions.map((x) => x.section))].map((s) => <div key={s} className="mb-3"><p className="text-sm text-muted">{t(`skill.${s}`)}</p><div className="mt-1 grid grid-cols-6 gap-1.5 md:grid-cols-5">{a.questions.map((x, n) => x.section === s && <button key={x.id} type="button" aria-current={n === i || undefined} aria-label={`${t("exam.position", { n: n + 1, total: a.questions.length })}${answered(x) ? `, ${t("exam.isAnswered")}` : ""}`} onClick={() => go(n)} className={`h-10 rounded border text-sm font-semibold tabular-nums ${answered(x) ? "border-brand bg-brand-soft text-brand" : "border-line bg-surface"} ${n === i ? "ring-2 ring-brand" : ""}`}>{num(n + 1)}</button>)}</div></div>)}
        </nav>
      </div>
      <Modal open={ask} onClose={() => setAsk(false)} title={t("exam.submitTitle")}><p>{count < a.questions.length ? t("exam.submitMissing", { n: a.questions.length - count }) : t("exam.submitAll")}</p><div className="mt-5 flex justify-end gap-3"><Button variant="secondary" onClick={() => setAsk(false)}>{t("exam.keepGoing")}</Button><Button busy={busy} onClick={finish}>{t("exam.submit")}</Button></div></Modal>
    </div>
  );
}

function Result({ a }: { a: Attempt }) {
  const { t, pick, num } = useI18n();
  const [onlyWrong, setOnly] = useState(false);
  const percent = a.max_score ? Math.round((a.score! / a.max_score) * 100) : 0;
  const list = a.questions.map((q, n) => ({ q, n })).filter(({ q }) => !onlyWrong || !q.is_correct);
  return (
    <div className="mx-auto max-w-3xl">
      <h1 className="text-3xl">{pick(a.test.title)}</h1>
      <div className="card mt-5 grid gap-6 p-6 sm:grid-cols-[auto_1fr]">
        <div className="text-center"><p className="font-head text-6xl font-extrabold tabular-nums">{num(percent)}%</p><p className="text-muted">{t("exam.scoreOf", { score: a.score!, max: a.max_score! })}</p><p className="mt-2"><Badge tone={percent >= a.test.pass_percent ? "brand" : "gold"}>{percent >= a.test.pass_percent ? t("exam.passed") : t("exam.notYet")}</Badge></p></div>
        <div className="space-y-3">{Object.entries(a.breakdown ?? {}).map(([s, b]) => <div key={s}><p className="flex justify-between text-sm"><span className="font-semibold">{t(`skill.${s}`)}</span><span className="tabular-nums">{num(b.correct)} / {num(b.total)}</span></p><Progress done={b.correct} total={b.total} label={t(`skill.${s}`)} /></div>)}</div>
      </div>
      <p className="mt-3 text-sm text-muted">{t("exam.disclaimer")}</p>
      <div className="mt-5 flex flex-wrap gap-3"><LinkButton href={`/exams/${a.test.slug}`}>{t("exam.retry")}</LinkButton><LinkButton variant="secondary" href="/exams">{t("exam.all")}</LinkButton></div>
      <div className="mt-10 flex flex-wrap items-center justify-between gap-3"><h2 className="text-2xl">{t("exam.answers")}</h2><Button small variant="secondary" aria-pressed={onlyWrong} onClick={() => setOnly(!onlyWrong)}>{t(onlyWrong ? "exam.showAll" : "exam.showWrong")}</Button></div>
      <ol className="mt-4 space-y-4">{list.map(({ q, n }) => <li key={q.id} className="card p-4"><p className="flex items-center gap-2 text-sm"><span className="font-semibold text-muted">{t("q.number", { n: n + 1 })}</span><Badge tone={q.is_correct ? "brand" : "seal"}>{q.is_correct ? t("q.correct") : t("q.incorrect")}</Badge>{(q.script || q.audio) && <span className="ml-auto"><Speak text={q.script ?? ""} audio={q.audio} /></span>}</p><p>{pick(q.prompt)}</p>{q.stem_zh && <p lang="zh-CN" className="my-2 font-zh text-xl whitespace-pre-line">{q.stem_zh}</p>}<div className="mt-2"><Answer type={q.type} options={q.options} value={q.response} answer={q.answer} name={`r${q.id}`} /></div><p className="mt-3 text-sm whitespace-pre-line text-muted">{pick(q.explanation)}</p></li>)}</ol>
    </div>
  );
}

export function HistoryPage() {
  const member = useMember();
  const { t, pick, date, num } = useI18n();
  const { q, set } = useFilters();
  const r = useApi<Page<{ id: number; status: string; title: Text; score: number | null; max_score: number | null; started_at: string }>>(member ? `/attempts?page=${q.get("page") ?? 1}` : null);
  return <><PageHead title={t("exam.history")} /><State of={r}>{(d) => <><Table caption={t("exam.history")} head={[t("common.date"), t("exam.test"), t("exam.score"), ""]} rows={d.data.map((a) => [date(a.started_at, true), pick(a.title), a.status === "submitted" ? `${num(a.score!)} / ${num(a.max_score!)}` : t("exam.open"), <A key="a" href={`/attempts/${a.id}`} className="font-semibold text-brand underline">{a.status === "submitted" ? t("exam.review") : t("exam.resume")}</A>])} /><Pager meta={d.meta} onPage={(p) => set({ page: String(p) })} /></>}</State></>;
}
