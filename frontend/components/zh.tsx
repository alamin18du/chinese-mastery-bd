"use client";
import { useEffect, useRef, useState } from "react";
import { useI18n } from "@/lib/i18n";
import { play } from "@/lib/speech";
import type { Audio, Option, Provenance, Text } from "@/lib/types";
import { Badge, useToast } from "./ui";

const MARKS = ["āēīōūǖĀĒĪŌŪ", "áéíóúǘÁÉÍÓÚ", "ǎěǐǒǔǚǍĚǏǑǓ", "àèìòùǜÀÈÌÒÙ"];
const toneOf = (s: string) => MARKS.findIndex((m) => [...s].some((c) => m.includes(c))) + 1;

/** Pinyin with each word coloured by its tone. Colour repeats what the tone mark already says. */
export function Pinyin({ children, className = "" }: { children: string; className?: string }) {
  // Cut before every tone-marked syllable so that several syllables written together keep their own colours.
  const parts = children.split(/(\s+)/).flatMap((w) => w.match(/[^aeiouüāáǎàēéěèīíǐìōóǒòūúǔùǖǘǚǜ]*[aeiouüāáǎàēéěèīíǐìōóǒòūúǔùǖǘǚǜ]+(?:ng(?![aeiouüāáǎàēéěèīíǐìōóǒòūúǔùǖǘǚǜ])|n(?![aeiouügāáǎàēéěèīíǐìōóǒòūúǔùǖǘǚǜ])|r(?![aeiouüāáǎàēéěèīíǐìōóǒòūúǔùǖǘǚǜ]))?|.+/gi) ?? [w]);
  return <span lang="zh-Latn-pinyin" className={className}>{parts.map((p, i) => /[a-zü]/i.test(p) || toneOf(p) ? <span key={i} style={{ color: `var(--tone${toneOf(p)})` }}>{p}</span> : p)}</span>;
}

export function Speak({ text, audio, big }: { text: string | { t: string; s?: string }[]; audio?: Audio; big?: boolean }) {
  const { t } = useI18n();
  const toast = useToast();
  const [on, setOn] = useState(false);
  const label = audio ? t(`audio.${audio.origin}`) : t("audio.device");
  return (
    <button type="button" title={label} aria-label={`${t("audio.play")} (${label})`} aria-pressed={on}
      onClick={async () => { setOn(true); if (!(await play(text, audio))) toast(t("audio.none"), true); setOn(false); }}
      className={`inline-grid shrink-0 place-items-center rounded-full border border-line text-brand hover:border-brand hover:bg-brand-soft ${big ? "size-16" : "size-11"} ${on ? "bg-brand-soft" : "bg-surface"}`}>
      <svg viewBox="0 0 24 24" className={big ? "size-8" : "size-5"} fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden><path d="M4 9v6h4l5 4V5L8 9H4z" fill="currentColor" /><path d="M16.5 8.5a5 5 0 0 1 0 7M19 6a8.5 8.5 0 0 1 0 12" /></svg>
    </button>
  );
}

/** Both teaching languages, the reader's own first. */
export function Meaning({ of, className = "" }: { of: Text; className?: string }) {
  const { locale } = useI18n();
  const [a, b] = locale === "bn" ? ["bn", "en"] : ["en", "bn"];
  return <span className={className}>{of[a] && <span lang={a} className="block">{of[a]}</span>}{of[b] && <span lang={b} className={`block ${of[a] ? "text-sm text-muted" : ""}`}>{of[b]}</span>}</span>;
}

export function OptionText({ o }: { o: Option }) {
  const { locale } = useI18n();
  if (o.zh) return <span><span lang="zh-CN" className="font-zh text-lg">{o.zh}</span></span>;
  return <span>{(locale === "bn" ? o.bn : o.en) ?? o.en ?? o.bn}</span>;
}

export function ReviewNote({ of }: { of: Provenance }) {
  const { t } = useI18n();
  return (
    <div className="mt-8 border-t border-line pt-3 text-sm text-muted">
      <p className="flex flex-wrap items-center gap-2">
        {of.reviewed ? <Badge tone="brand">{t("review.done")}</Badge> : <Badge tone="gold">{t("review.pending")}</Badge>}
        {of.headword === "official" && <Badge>{t("review.official")}</Badge>}
      </p>
      <p className="mt-2">{of.reviewed ? t("review.doneText") : t("review.pendingText")} {of.source && t("review.source", { source: of.source })}</p>
    </div>
  );
}

type Strokes = { strokes: string[]; medians: number[][][] };
/** Stroke animation and handwriting practice on the practice grid. */
export function StrokePad({ hanzi, data, onDone, autoplay = true }: { hanzi: string; data: Strokes; onDone?: (mistakes: number) => void; autoplay?: boolean }) {
  const { t } = useI18n();
  const box = useRef<HTMLDivElement>(null);
  const writer = useRef<import("hanzi-writer").default | null>(null);
  const [mode, setMode] = useState<"watch" | "write">("watch");
  const [result, setResult] = useState("");
  const [ready, setReady] = useState(false);
  const doneRef = useRef(onDone);
  doneRef.current = onDone;
  useEffect(() => {
    let alive = true;
    const el = box.current!;
    setMode("watch");
    setResult("");
    setReady(false);
    import("hanzi-writer").then(({ default: HanziWriter }) => {
      if (!alive) return;
      el.innerHTML = "";
      const css = getComputedStyle(document.documentElement);
      writer.current = HanziWriter.create(el, hanzi, {
        width: 280, height: 280, padding: 14, strokeAnimationSpeed: 1.2, delayBetweenStrokes: 160, drawingWidth: 18,
        strokeColor: css.getPropertyValue("--ink").trim(), radicalColor: css.getPropertyValue("--brand").trim(), outlineColor: css.getPropertyValue("--line").trim(), drawingColor: css.getPropertyValue("--ink").trim(), highlightColor: css.getPropertyValue("--brand").trim(),
        charDataLoader: () => data as never,
      });
      setReady(true);
      if (autoplay && !matchMedia("(prefers-reduced-motion: reduce)").matches) writer.current.animateCharacter();
    });
    return () => { alive = false; writer.current?.cancelQuiz(); el.innerHTML = ""; };
  }, [hanzi, data, autoplay]);
  const quiz = () => {
    setMode("write");
    setResult("");
    writer.current?.quiz({ showHintAfterMisses: 2, onComplete: ({ totalMistakes }) => { setResult(totalMistakes === 0 ? t("hanzi.perfect") : t("hanzi.mistakes", { n: totalMistakes })); doneRef.current?.(totalMistakes); } });
  };
  const watch = () => { setMode("watch"); setResult(""); writer.current?.cancelQuiz(); writer.current?.showCharacter(); writer.current?.animateCharacter(); };
  const tab = (on: boolean) => `min-h-11 flex-1 font-semibold ${on ? "bg-brand text-brand-ink" : "text-muted hover:text-ink"}`;
  return (
    <div className="w-[283px] max-w-full">
      <div className="tile touch-none" ref={box} role="img" aria-label={t("hanzi.canvas", { hanzi })} />
      <div className="mt-3 flex overflow-hidden rounded-lg border border-line bg-surface">
        <button type="button" disabled={!ready} className={tab(mode === "watch")} onClick={watch}>{t("hanzi.watch")}</button>
        <button type="button" disabled={!ready} className={tab(mode === "write")} onClick={quiz}>{t("hanzi.write")}</button>
      </div>
      <p aria-live="polite" className="mt-2 min-h-6 text-sm font-semibold">{result || (mode === "write" ? t("hanzi.writeHint") : "")}</p>
    </div>
  );
}
