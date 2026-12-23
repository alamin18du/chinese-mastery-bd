"use client";
import { Badge, ErrorBox, LinkButton, Loading, Locked, Progress, Table } from "@/components/ui";
import { Pinyin } from "@/components/zh";
import { useApi } from "@/lib/api";
import { useMember } from "@/lib/auth";
import { A, useI18n } from "@/lib/i18n";
import type { Text } from "@/lib/types";

type Day = { day: string; count: number };
type Data = {
  level: number; streak: number; goal: { target: number; done: number }; due_cards: number; cards: number;
  continue: { code: string; title: Text; position: number; locked: boolean } | null; course: { slug: string; title: Text; done: number; total: number } | null; progress: Record<string, { done: number; total: number }>;
  recent_tests: { id: number; title: Text; score: number; max_score: number; submitted_at: string }[]; week: Day[];
  analytics: { month: Day[]; retention: number | null; skills: { skill: string; total: number; correct: number }[]; weak_grammar: { id: number; pattern: string; wrong: number; total: number }[]; weak_words: { id: number; hanzi: string; pinyin: string; meaning: Text; lapses: number }[] } | null;
};
const LINKS: Record<string, string> = { vocabulary: "/flashcards", grammar: "/grammar", reading: "/reading", listening: "/listening", speaking: "/speaking", characters: "/hanzi" };

export function Dashboard() {
  const user = useMember();
  const { t, pick, num, date, locale } = useI18n();
  const r = useApi<Data>(user ? "/me/dashboard" : null);
  if (!user || (!r.data && !r.error)) return <Loading rows={5} />;
  if (!r.data) return <ErrorBox error={r.error} retry={r.reload} />;
  const d = r.data;
  const week = Math.max(1, ...d.week.map((x) => x.count));
  const month = Math.max(1, ...(d.analytics?.month.map((x) => x.count) ?? []));
  return (
    <div className="space-y-10">
      <header className="flex flex-wrap items-end justify-between gap-4"><div><h1 className="text-3xl md:text-4xl">{t("dash.hello", { name: user.name })}</h1><p className="mt-1 flex flex-wrap items-center gap-2 text-muted"><Badge tone="brand">HSK {d.level}</Badge><A href="/billing" className="underline">{t("dash.plan", { plan: user.plan.name })}{user.plan.ends_at && ` · ${t("dash.until", { date: date(user.plan.ends_at) })}`}</A></p></div><LinkButton href="/profile" variant="secondary" small>{t("nav.profile")}</LinkButton></header>
      <section className="grid gap-4 md:grid-cols-[1.4fr_1fr]">
        <div className="card flex flex-col justify-between gap-5 bg-brand p-6 text-brand-ink">
          {d.continue ? <><div><p className="font-semibold opacity-80">{t("dash.continue")}</p><p className="mt-1 font-head text-3xl font-bold">{pick(d.continue.title)}</p><p className="opacity-80">{t("lesson.number", { n: d.continue.position })}{d.course && ` · ${t("courses.done", { done: d.course.done, total: d.course.total })}`}</p></div><LinkButton href={d.continue.locked ? "/pricing" : `/lessons/${d.continue.code}`} variant="secondary" className="self-start text-ink">{d.continue.locked ? t("locked.cta") : t("dash.open")}</LinkButton></> : <><p className="font-head text-3xl font-bold">{t("dash.allDone")}</p>{d.course && <LinkButton href={`/courses/${d.course.slug}`} variant="secondary" className="self-start text-ink">{t("dash.course")}</LinkButton>}</>}
        </div>
        <A href="/flashcards" className="card flex flex-col justify-between p-6 hover:border-brand"><p className="font-semibold text-muted">{t("dash.due")}</p><p className="font-head text-6xl font-extrabold tabular-nums">{num(d.due_cards)}</p><p className="text-brand underline">{d.cards ? t("dash.review") : t("dash.firstCards")}</p></A>
      </section>
      <section className="grid gap-4 md:grid-cols-2">
        <div className="card p-5"><h2 className="text-xl">{t("dash.goal")}</h2><p className="mt-1 mb-3 text-muted">{d.goal.done >= d.goal.target ? t("dash.goalDone") : t("dash.goalText", { done: d.goal.done, target: d.goal.target })}</p><Progress done={Math.min(d.goal.done, d.goal.target)} total={d.goal.target} label={t("dash.goal")} /></div>
        <div className="card p-5"><h2 className="text-xl">{d.streak ? t("dash.streak", { n: d.streak }) : t("dash.noStreak")}</h2><ul className="mt-3 flex h-16 items-end gap-2">{d.week.map((x) => <li key={x.day} className="flex flex-1 flex-col items-center justify-end text-xs text-muted"><span aria-hidden className={`w-full rounded-t ${x.count ? "bg-brand" : "bg-sunken"}`} style={{ height: `${Math.max(4, (x.count / week) * 40)}px` }} /><span className="mt-1">{new Intl.DateTimeFormat(locale, { weekday: "short", timeZone: "UTC" }).format(new Date(x.day))}</span><span className="sr-only">{x.count}</span></li>)}</ul></div>
      </section>
      <section><h2 className="text-2xl">{t("dash.progress", { level: d.level })}</h2><div className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{Object.entries(d.progress).map(([k, p]) => <A key={k} href={LINKS[k]} className="card p-4 hover:border-brand"><p className="mb-2 flex justify-between"><span className="font-semibold">{t(`skill.${k}`)}</span><span className="text-muted tabular-nums">{num(p.done)} / {num(p.total)}</span></p><Progress done={p.done} total={p.total} label={t(`skill.${k}`)} /></A>)}</div><p className="mt-2 text-sm text-muted">{t("dash.progressNote")}</p></section>
      <section><div className="mb-3 flex items-end justify-between"><h2 className="text-2xl">{t("dash.tests")}</h2><A href="/attempts" className="font-semibold text-brand underline">{t("exam.history")}</A></div>{d.recent_tests.length ? <Table caption={t("dash.tests")} head={[t("common.date"), t("exam.test"), t("exam.score")]} rows={d.recent_tests.map((x) => [date(x.submitted_at), <A key="a" href={`/attempts/${x.id}`} className="font-semibold text-brand underline">{pick(x.title)}</A>, `${num(x.score)} / ${num(x.max_score)}`])} /> : <p className="text-muted">{t("dash.noTests")} <A href="/exams" className="text-brand underline">{t("nav.exams")}</A></p>}</section>
      <section><h2 className="mb-3 text-2xl">{t("dash.analytics")}</h2>
        {!d.analytics ? <Locked plan="premium" /> : (
          <div className="grid gap-4 md:grid-cols-2">
            <div className="card p-5 md:col-span-2"><h3>{t("dash.month")}</h3><div className="mt-3 flex h-24 items-end gap-1" role="img" aria-label={t("dash.monthLabel", { n: d.analytics.month.reduce((a, b) => a + b.count, 0) })}>{d.analytics.month.map((x) => <span key={x.day} title={`${date(x.day)}: ${x.count}`} className={`flex-1 rounded-t ${x.count ? "bg-brand" : "bg-sunken"}`} style={{ height: `${Math.max(3, (x.count / month) * 90)}px` }} />)}</div></div>
            <div className="card p-5"><h3>{t("dash.skills")}</h3><div className="mt-3 space-y-3">{d.analytics.skills.length ? d.analytics.skills.map((s) => <div key={s.skill}><p className="flex justify-between text-sm"><span>{t(`skill.${s.skill}`)}</span><span className="tabular-nums">{num(Math.round((s.correct / s.total) * 100))}%</span></p><Progress done={s.correct} total={s.total} label={t(`skill.${s.skill}`)} /></div>) : <p className="text-muted">{t("dash.noTests")}</p>}</div>{d.analytics.retention !== null && <p className="mt-4">{t("dash.retention", { n: d.analytics.retention })}</p>}</div>
            <div className="card p-5"><h3>{t("dash.weakGrammar")}</h3><ul className="mt-2">{d.analytics.weak_grammar.map((g) => <li key={g.id}><A href={`/grammar/${g.id}`} className="flex min-h-10 items-center justify-between gap-3 hover:text-brand"><span lang="zh-CN" className="font-zh">{g.pattern}</span><span className="text-sm text-muted">{t("dash.wrong", { n: g.wrong })}</span></A></li>)}</ul>{!d.analytics.weak_grammar.length && <p className="text-muted">{t("dash.noWeak")}</p>}<h3 className="mt-4">{t("dash.weakWords")}</h3><ul className="mt-2 flex flex-wrap gap-2">{d.analytics.weak_words.map((w) => <li key={w.id}><A href={`/vocabulary/${w.id}`} className="block rounded-lg border border-line px-3 py-1 hover:border-brand"><span lang="zh-CN" className="font-zh text-lg">{w.hanzi}</span> <Pinyin className="text-sm">{w.pinyin}</Pinyin></A></li>)}</ul>{!d.analytics.weak_words.length && <p className="text-muted">{t("dash.noWeak")}</p>}</div>
          </div>
        )}
      </section>
    </div>
  );
}
