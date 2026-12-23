"use client";
import { useEffect, useState } from "react";
import { LinkButton, Loading } from "@/components/ui";
import { Meaning, Pinyin, Speak, StrokePad } from "@/components/zh";
import { useApi } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { A, useI18n } from "@/lib/i18n";
import type { Bootstrap, Course, Plan, Word } from "@/lib/types";
import { PlanCards } from "./pricing";

type Char = { data: { hanzi: string; pinyin: string[]; stroke_data: { strokes: string[]; medians: number[][][] } } };

export function Home({ boot, courses, chars, daily, plans }: { boot: Bootstrap; courses: Course[]; chars: Char[]; daily: Word[]; plans: { data: Plan[]; gateways: Record<string, string[]> } }) {
  const { t, pick, num } = useI18n();
  const { user } = useAuth();
  const [n, setN] = useState(0);
  const c = chars[n].data;
  const fresh = useApi<{ data: Word[] }>("/words/daily?level=1", { data: daily });
  useEffect(() => setN(Math.floor(Math.random() * chars.length)), [chars.length]);
  const steps = ["words", "grammar", "reading", "listening", "speaking", "hanzi", "flashcards", "exams"] as const;
  return (
    <div className="space-y-20">
      <section className="grid items-center gap-10 pt-4 md:grid-cols-[1fr_auto]">
        <div>
          <h1 className="text-4xl leading-tight font-extrabold sm:text-5xl lg:text-6xl">{t("home.title")}</h1>
          <p className="mt-5 max-w-xl text-lg text-muted">{t("home.intro", { words: boot.counts.words, grammar: boot.counts.grammar, characters: boot.counts.characters })}</p>
          <div className="mt-7 flex flex-wrap gap-3">
            <LinkButton href={user ? "/dashboard" : "/register"}>{user ? t("home.continue") : t("home.start")}</LinkButton>
            <LinkButton href="/lessons/L1-01" variant="secondary">{t("home.try")}</LinkButton>
          </div>
        </div>
        <div className="mx-auto">
          <div className="mb-2 flex items-end justify-between"><Pinyin className="font-head text-2xl font-bold">{c.pinyin[0]}</Pinyin><Speak text={c.hanzi} /></div>
          <StrokePad hanzi={c.hanzi} data={c.stroke_data} />
          <div className="mt-1 flex gap-2" role="group" aria-label={t("home.pickChar")}>{chars.map((x, i) => <button key={i} type="button" aria-pressed={i === n} lang="zh-CN" onClick={() => setN(i)} className={`size-11 rounded-lg border font-zh text-xl ${i === n ? "border-seal text-seal" : "border-line bg-surface"}`}>{x.data.hanzi}</button>)}</div>
        </div>
      </section>

      <section>
        <h2 className="text-3xl">{t("home.levels")}</h2>
        <p className="mt-2 max-w-2xl text-muted">{t("home.levelsText")}</p>
        <div className="mt-6 grid gap-4 md:grid-cols-3">
          {courses.map((x) => (
            <A key={x.slug} href={`/courses/${x.slug}`} className="card group flex flex-col p-5 hover:border-brand">
              <h3 className="text-xl group-hover:text-brand">{pick(x.title)}</h3>
              <p className="mt-1 text-muted">{pick(x.summary)}</p>
              <dl className="mt-4 grid grid-cols-3 gap-2 border-t border-line pt-3 text-sm">
                {([["words", x.counts!.vocabulary], ["characters", x.counts!.characters], ["grammar", x.counts!.grammar]] as const).map(([k, v]) => <div key={k} className="flex flex-col-reverse"><dt className="text-muted">{t(`count.${k}`)}</dt><dd className="font-head text-2xl font-bold tabular-nums">{num(v)}</dd></div>)}
              </dl>
            </A>
          ))}
        </div>
        <p className="mt-4 text-muted">{t("home.nextLevels")}</p>
      </section>

      <section>
        <h2 className="text-3xl">{t("home.features")}</h2>
        <ul className="mt-6 grid gap-x-10 sm:grid-cols-2">
          {steps.map((s) => <li key={s} className="border-t border-line py-4"><A href={`/${s === "words" ? "vocabulary" : s}`} className="font-head text-lg font-bold hover:text-brand">{t(`feature.${s}`)}</A><p className="text-muted">{t(`feature.${s}Text`)}</p></li>)}
        </ul>
      </section>

      <section>
        <div className="flex flex-wrap items-end justify-between gap-3"><h2 className="text-3xl">{t("home.today")}</h2><A href="/vocabulary" className="font-semibold text-brand underline">{t("home.allWords")}</A></div>
        <div className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {fresh.data ? fresh.data.data.slice(0, 4).map((w) => (
            <div key={w.id} className="card flex flex-col p-4">
              <div className="flex items-start justify-between"><A href={`/vocabulary/${w.id}`} lang="zh-CN" className="font-zh text-4xl hover:text-brand">{w.hanzi}</A><Speak text={w.hanzi} audio={w.audio} /></div>
              <Pinyin className="mt-2 text-lg font-semibold">{w.pinyin}</Pinyin>
              <Meaning of={w.meaning} />
            </div>
          )) : <Loading />}
        </div>
      </section>

      {boot.testimonials.length > 0 && (
        <section><h2 className="text-3xl">{t("home.students")}</h2><div className="mt-6 grid gap-4 md:grid-cols-3">{boot.testimonials.map((x, i) => <figure key={i} className="card p-5"><blockquote>{x.quote}</blockquote><figcaption className="mt-3 text-sm font-semibold">{x.student_name}{x.detail && <span className="block font-normal text-muted">{x.detail}</span>}</figcaption></figure>)}</div></section>
      )}

      <section><h2 className="mb-6 text-3xl">{t("home.plans")}</h2><PlanCards data={plans} compact /></section>

      <section>
        <h2 className="text-3xl">{t("home.faq")}</h2>
        <div className="mt-4 max-w-3xl">{boot.faqs.map((f, i) => <details key={i} className="border-b border-line py-1"><summary className="flex min-h-12 list-none items-center justify-between gap-4 font-semibold">{pick(f.question)}<span aria-hidden className="text-xl text-brand">+</span></summary><p className="pb-4 text-muted">{pick(f.answer)}</p></details>)}</div>
      </section>
    </div>
  );
}
