"use client";
import { useCallback, useEffect, useRef, useState } from "react";
import { Badge, Button, Empty, ErrorBox, LinkButton, Loading, PageHead, Select, useToast } from "@/components/ui";
import { Meaning, Pinyin, Speak } from "@/components/zh";
import { api, ApiError, useApi } from "@/lib/api";
import { useErrorText, useMember } from "@/lib/auth";
import { useI18n } from "@/lib/i18n";
import { stopSpeaking } from "@/lib/speech";
import type { Audio, Sentence, Text } from "@/lib/types";
import { useSave } from "./words";

const RATINGS = ["again", "hard", "good", "easy"] as const;
type Card = { id: number; state: string; word_id: number; hanzi: string; pinyin: string; meaning: Text; level: number; audio: Audio; example: Sentence | null; preview: Record<string, { minutes?: number; days?: number }> };
type Queue = { due: number; new_left: number; total: number; next_due: string | null; cards: Card[] };
type Stats = { states: Record<string, number>; mature: number; reviewed_today: number; ratings: Record<string, number>; forecast: { day: string; count: number }[] };

export function FlashcardsPage() {
  const member = useMember();
  const { t, date, num, locale } = useI18n();
  const r = useApi<Queue>(member ? "/flashcards" : null);
  const stats = useApi<Stats>(member ? "/flashcards/stats" : null);
  const toast = useToast();
  const text = useErrorText();
  const save = useSave();
  const [i, setI] = useState(0);
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [level, setLevel] = useState("1");
  const since = useRef(Date.now());
  const answer = useRef<HTMLDivElement>(null);
  const card = r.data?.cards[i];
  const rate = useCallback(async (rating: string) => {
    if (!card || busy) return;
    setBusy(true);
    try {
      await api(`/flashcards/${card.id}/review`, "POST", { rating, duration_ms: Math.min(600000, Date.now() - since.current) });
    } catch (e) {
      if (!(e instanceof ApiError && e.status === 409)) { toast(text(e), true); setBusy(false); return; }
    }
    stopSpeaking();
    setOpen(false);
    setBusy(false);
    since.current = Date.now();
    if (i + 1 < r.data!.cards.length) setI(i + 1);
    else { await r.reload(); setI(0); stats.reload(); }
  }, [card, busy, i, r, stats, toast, text]);
  useEffect(() => {
    const f = (e: KeyboardEvent) => {
      if (!card || /INPUT|SELECT|TEXTAREA|BUTTON|A/.test((e.target as HTMLElement).tagName) && e.key === " ") return;
      if (e.key === " " && !open) { e.preventDefault(); setOpen(true); }
      else if (open && "1234".includes(e.key) && e.key) rate(RATINGS[+e.key - 1]);
    };
    addEventListener("keydown", f);
    return () => removeEventListener("keydown", f);
  }, [card, open, rate]);
  useEffect(() => { if (open) answer.current?.focus(); }, [open]);
  if (!member || (!r.data && !r.error)) return <Loading />;
  if (!r.data) return <ErrorBox error={r.error} retry={r.reload} />;
  const q = r.data;
  const when = (p: { minutes?: number; days?: number }) => p.days ? t("cards.days", { n: p.days }) : t("cards.minutes", { n: p.minutes ?? 1 });
  const max = Math.max(1, ...(stats.data?.forecast.map((x) => x.count) ?? []));
  return (
    <>
      <PageHead title={t("nav.flashcards")}>{t("cards.intro")}</PageHead>
      <div className="grid gap-8 lg:grid-cols-[1fr_18rem]">
        <div>
          {card ? (
            <section aria-label={t("cards.card")} className="card p-6">
              <p className="flex justify-between text-sm text-muted"><span>{t("cards.left", { n: q.cards.length - i })}</span><Badge tone={card.state === "new" ? "gold" : "plain"}>{t(`card.${card.state}`)}</Badge></p>
              <div className="my-8 flex justify-center">{[...card.hanzi].map((c, k) => <div key={k} className="tile w-24 sm:w-32"><span lang="zh-CN" className="font-zh text-6xl sm:text-7xl">{c}</span></div>)}</div>
              {open ? (
                <div ref={answer} tabIndex={-1} className="text-center outline-none">
                  <div className="flex items-center justify-center gap-3"><Pinyin className="font-head text-3xl font-bold">{card.pinyin}</Pinyin><Speak text={card.hanzi} audio={card.audio} /></div>
                  <Meaning of={card.meaning} className="mt-2 block text-lg" />
                  {card.example && <div className="mx-auto mt-5 flex max-w-lg items-start gap-3 rounded-lg bg-sunken p-3 text-left"><div className="flex-1"><p lang="zh-CN" className="font-zh text-lg">{card.example.zh}</p><Pinyin className="text-sm">{card.example.pinyin}</Pinyin><Meaning of={card.example.text} className="block text-sm" /></div><Speak text={card.example.zh} audio={card.example.audio} /></div>}
                  <div className="mt-6 grid grid-cols-2 gap-2 sm:grid-cols-4">{RATINGS.map((x, n) => <button key={x} type="button" disabled={busy} onClick={() => rate(x)} className={`min-h-16 rounded-lg border font-semibold ${x === "again" ? "border-seal/50 text-seal hover:bg-seal-soft" : x === "good" ? "border-brand bg-brand text-brand-ink" : "border-line hover:border-brand"}`}>{t(`cards.${x}`)}<span className="block text-xs font-normal">{when(card.preview[x])}<span className="ml-1 hidden sm:inline">[{n + 1}]</span></span></button>)}</div>
                </div>
              ) : <div className="text-center"><Button onClick={() => setOpen(true)}>{t("cards.show")}</Button><p className="mt-2 hidden text-sm text-muted sm:block">{t("cards.keys")}</p></div>}
            </section>
          ) : <Empty title={q.total ? t("cards.finished") : t("cards.none")}>{q.total ? q.next_due && t("cards.nextDue", { when: date(q.next_due, true) }) : t("cards.noneText")}</Empty>}
        </div>
        <aside className="space-y-4">
          <section className="card p-4"><h2 className="text-xl">{t("cards.addTitle")}</h2><div className="mt-2 flex items-end gap-2"><div className="flex-1"><Select label={t("filter.level")} value={level} onChange={(e) => setLevel(e.target.value)}>{[1, 2, 3].map((n) => <option key={n} value={n}>HSK {n}</option>)}</Select></div><Button variant="secondary" onClick={() => save.addCards({ level: +level, count: 20 }, () => { r.reload(); stats.reload(); })}>{t("cards.add20")}</Button></div><LinkButton href="/vocabulary" variant="quiet" small className="mt-2">{t("cards.pick")}</LinkButton></section>
          {stats.data && <section className="card p-4"><h2 className="text-xl">{t("cards.stats")}</h2><dl className="mt-2 grid grid-cols-2 gap-3">{[["due", q.due], ["today", stats.data.reviewed_today], ["total", q.total], ["mature", stats.data.mature]].map(([k, v]) => <div key={k} className="flex flex-col-reverse"><dt className="text-sm text-muted">{t(`cards.stat.${k}`)}</dt><dd className="font-head text-2xl font-bold tabular-nums">{num(+v)}</dd></div>)}</dl>
            <h3 className="mt-4 text-base">{t("cards.forecast")}</h3><ul className="mt-2 flex h-28 items-end gap-1.5">{stats.data.forecast.map((f) => <li key={f.day} className="flex flex-1 flex-col items-center justify-end text-xs text-muted"><span className="tabular-nums">{num(f.count)}</span><span aria-hidden className="w-full rounded-t bg-brand" style={{ height: `${Math.max(2, (f.count / max) * 60)}px` }} /><span className="mt-1">{new Intl.DateTimeFormat(locale, { weekday: "narrow", timeZone: "UTC" }).format(new Date(f.day))}<span className="sr-only"> {f.day}</span></span></li>)}</ul></section>}
        </aside>
      </div>
    </>
  );
}
