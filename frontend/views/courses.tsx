"use client";
import { useState } from "react";
import { Badge, Button, Locked, PageHead, Progress, State, LinkButton, useToast } from "@/components/ui";
import { api, useApi } from "@/lib/api";
import { useAuth, useErrorText } from "@/lib/auth";
import { A, useI18n } from "@/lib/i18n";
import type { Course, Text, Word } from "@/lib/types";
import { DoneButton } from "./grammar";
import { useSave, WordRow } from "./words";

export function CourseList({ initial }: { initial: { data: Course[] } }) {
  const { t, pick, num } = useI18n();
  const r = useApi<{ data: Course[] }>("/courses", initial);
  return (
    <>
      <PageHead title={t("nav.courses")}>{t("courses.intro")}</PageHead>
      <div className="space-y-4">
        {r.data!.data.map((c) => (
          <A key={c.slug} href={`/courses/${c.slug}`} className="card grid gap-4 p-5 hover:border-brand sm:grid-cols-[1fr_auto] sm:items-center">
            <div><h2 className="text-2xl">{pick(c.title)}</h2><p className="text-muted">{pick(c.summary)}</p>{c.completed > 0 && <div className="mt-3 max-w-sm"><Progress done={c.completed} total={c.lessons} label={t("courses.progress")} /><p className="mt-1 text-sm text-muted">{t("courses.done", { done: c.completed, total: c.lessons })}</p></div>}</div>
            <p className="text-sm text-muted">{t("courses.counts", { lessons: c.lessons, words: c.counts!.vocabulary, grammar: c.counts!.grammar })}</p>
          </A>
        ))}
        {[[4, 6], [7, 9]].map(([a, b]) => <div key={a} className="rounded-[10px] border border-dashed border-line p-5 text-muted"><p className="font-head text-xl font-bold">HSK {num(a)}–{num(b)}</p><p>{t("courses.later")}</p></div>)}
      </div>
    </>
  );
}

type Full = { slug: string; level: number; title: Text; summary: Text; exam: Exam | null; lessons: { code: string; position: number; title: Text; items: number; locked: boolean; status: string | null }[] };
export type Exam = { sections: { section: string; questions: number; minutes: number }[]; questions: number; total_minutes: number };
export function CourseView({ slug, initial }: { slug: string; initial: { data: Full } }) {
  const { t, pick, num } = useI18n();
  const { user } = useAuth();
  const toast = useToast();
  const text = useErrorText();
  const r = useApi<{ data: Full }>(`/courses/${slug}`, initial);
  const [cert, setCert] = useState("");
  const c = r.data!.data;
  const done = c.lessons.filter((l) => l.status === "completed").length;
  return (
    <>
      <PageHead title={pick(c.title)}>{pick(c.summary)}</PageHead>
      {user && done > 0 && <div className="mb-6 max-w-md"><Progress done={done} total={c.lessons.length} label={t("courses.progress")} /><p className="mt-1 text-sm text-muted">{t("courses.done", { done, total: c.lessons.length })}</p></div>}
      {user && done === c.lessons.length && (cert ? <LinkButton href={`/certificates/${cert}`} className="mb-6">{t("cert.open")}</LinkButton> : <Button className="mb-6" onClick={async () => { try { setCert((await api<{ data: { serial: string } }>("/me/certificates", "POST", { course: slug })).data.serial); } catch (e) { toast(text(e), true); } }}>{t("cert.claim")}</Button>)}
      <ol className="grid gap-3 md:grid-cols-2">
        {c.lessons.map((l) => <li key={l.code}><A href={`/lessons/${l.code}`} className="card flex h-full items-center gap-4 p-4 hover:border-brand"><span className={`tile w-12 font-head text-lg font-bold ${l.status === "completed" ? "text-brand" : ""}`}><span>{num(l.position)}</span></span><span className="flex-1"><span className="block font-semibold">{pick(l.title)}</span><span className="text-sm text-muted">{t("courses.items", { n: l.items })}</span></span>{l.status === "completed" ? <Badge tone="brand">{t("common.done")}</Badge> : l.locked && <Badge tone="gold">{t("locked.badge")}</Badge>}</A></li>)}
      </ol>
      {c.exam && <section className="mt-10"><h2 className="text-2xl">{t("courses.exam", { level: c.level })}</h2><p className="mt-2 text-muted">{c.exam.sections.map((s) => t("courses.examPart", { name: t(`skill.${s.section}`), questions: s.questions, minutes: s.minutes })).join(" · ")}</p><LinkButton href={`/exams?level=${c.level}`} variant="secondary" className="mt-3">{t("courses.mock")}</LinkButton></section>}
    </>
  );
}

type Lesson = { id: number; code: string; position: number; title: Text; level: number; course: string; locked: boolean; status: string | null; quiz: string | null; words: Word[]; grammar: { id: number; pattern: string; title: Text }[]; articles: { slug: string; type: string; title_zh: string; title: Text }[]; speaking: { id: number; question_zh: string }[]; writing: { id: number; title: Text }[]; previous: string | null; next: string | null };
export function LessonView({ code, initial }: { code: string; initial: { data: Lesson } }) {
  const { t, pick } = useI18n();
  const save = useSave();
  const r = useApi<{ data: Lesson }>(`/lessons/${code}`, initial);
  return (
    <State of={r}>{({ data: l }) => (
      <article className="mx-auto max-w-4xl">
        <p className="text-sm font-semibold"><A href={`/courses/${l.course}`} className="text-brand underline">HSK {l.level}</A> · {t("lesson.number", { n: l.position })}</p>
        <h1 className="mt-1 text-3xl md:text-4xl">{pick(l.title)}</h1>
        {l.locked ? <div className="mt-6"><Locked /></div> : (
          <>
            <div className="mt-4 flex flex-wrap items-center gap-3"><Button onClick={() => save.addCards({ lesson: l.code })}>{t("cards.addLesson")}</Button>{l.quiz && <LinkButton variant="secondary" href={`/exams/${l.quiz}`}>{t("lesson.quiz")}</LinkButton>}<DoneButton type="lesson" id={l.id} status={l.status} onDone={r.reload} /></div>
            <section className="mt-8"><h2 className="text-2xl">{t("lesson.words", { n: l.words.length })}</h2><ul className="mt-3 grid gap-3 lg:grid-cols-2">{l.words.map((w) => <WordRow key={w.id} w={w} />)}</ul></section>
            <section className="mt-10"><h2 className="text-2xl">{t("lesson.grammar")}</h2><ul className="mt-3 grid gap-3 md:grid-cols-2">{l.grammar.map((g) => <li key={g.id}><A href={`/grammar/${g.id}`} className="card block h-full p-4 hover:border-brand"><span lang="zh-CN" className="block font-zh text-lg font-semibold">{g.pattern}</span><span className="text-muted">{pick(g.title)}</span></A></li>)}</ul></section>
            {l.articles.length + l.speaking.length + l.writing.length > 0 && <section className="mt-10"><h2 className="text-2xl">{t("lesson.use")}</h2><ul className="mt-3 space-y-2">
              {l.articles.map((a) => <li key={a.slug}><A href={`/${a.type === "dialogue" ? "listening" : "reading"}/${a.slug}`} className="card flex min-h-14 items-center gap-3 px-4 hover:border-brand"><Badge>{t(a.type === "dialogue" ? "nav.listening" : "nav.reading")}</Badge><span lang="zh-CN" className="font-zh">{a.title_zh}</span><span className="text-muted">{pick(a.title)}</span></A></li>)}
              {l.speaking.map((s) => <li key={s.id}><A href={`/speaking?level=${l.level}#s${s.id}`} className="card flex min-h-14 items-center gap-3 px-4 hover:border-brand"><Badge>{t("nav.speaking")}</Badge><span lang="zh-CN" className="font-zh">{s.question_zh}</span></A></li>)}
              {l.writing.map((s) => <li key={s.id}><A href={`/writing?level=${l.level}#w${s.id}`} className="card flex min-h-14 items-center gap-3 px-4 hover:border-brand"><Badge>{t("nav.writing")}</Badge>{pick(s.title)}</A></li>)}
            </ul></section>}
          </>
        )}
        <nav className="mt-10 flex justify-between gap-3">{l.previous ? <LinkButton variant="secondary" href={`/lessons/${l.previous}`}>← {t("lesson.previous")}</LinkButton> : <span />}{l.next && <LinkButton variant="secondary" href={`/lessons/${l.next}`}>{t("lesson.next")} →</LinkButton>}</nav>
      </article>
    )}</State>
  );
}
