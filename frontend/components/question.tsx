"use client";
import { useState } from "react";
import { api } from "@/lib/api";
import { useErrorText } from "@/lib/auth";
import { useI18n } from "@/lib/i18n";
import type { Option, Practice } from "@/lib/types";
import { Button, useToast } from "./ui";
import { OptionText } from "./zh";

type Response = number | string | number[] | null;

/** Input for one question. With `answer` set it shows the marked result instead. */
export function Answer({ type, options, value, onChange, answer, name }: { type: Practice["type"]; options: Option[] | null; value: Response; onChange?: (v: Response) => void; answer?: unknown; name: string }) {
  const { t } = useI18n();
  const done = answer !== undefined;
  if (type === "text") {
    return (
      <div>
        <label className="block text-sm font-semibold">{t("q.typeHanzi")}<input lang="zh-CN" className="field mt-1 max-w-sm font-zh text-xl" autoComplete="off" value={(value as string) ?? ""} disabled={done} onChange={(e) => onChange?.(e.target.value)} /></label>
        {done && <p className="mt-2">{t("q.answer")}: <span lang="zh-CN" className="font-zh text-xl font-semibold">{(answer as string[]).join(" / ")}</span></p>}
      </div>
    );
  }
  if (type === "order") {
    const picked = (value as number[]) ?? [];
    return (
      <div>
        <div aria-label={t("q.yourSentence")} role="group" className="flex min-h-14 flex-wrap gap-2 rounded-lg border-2 border-dashed border-line p-2">
          {picked.length === 0 && <span className="self-center text-sm text-muted">{done ? t("q.noAnswer") : t("q.orderHint")}</span>}
          {picked.map((i) => <button key={i} type="button" disabled={done} lang="zh-CN" className="min-h-11 rounded-md bg-brand-soft px-3 font-zh text-lg" onClick={() => onChange?.(picked.filter((x) => x !== i))}>{options![i]?.zh}</button>)}
        </div>
        {!done && <div className="mt-3 flex flex-wrap gap-2">{options!.map((o, i) => !picked.includes(i) && <button key={i} type="button" lang="zh-CN" className="min-h-11 rounded-md border border-line bg-surface px-3 font-zh text-lg hover:border-brand" onClick={() => onChange?.([...picked, i])}>{o.zh}</button>)}</div>}
        {done && <p className="mt-2">{t("q.answer")}: <span lang="zh-CN" className="font-zh text-lg font-semibold">{answer as string}</span></p>}
      </div>
    );
  }
  return (
    <div role="radiogroup" aria-label={t("q.options")} className="grid gap-2 sm:grid-cols-2">
      {options!.map((o, i) => {
        const right = done && i === answer;
        const wrong = done && i === value && !right;
        return (
          <label key={i} className={`flex min-h-12 items-center gap-3 rounded-lg border px-4 py-2 ${right ? "border-brand bg-brand-soft" : wrong ? "border-seal bg-seal-soft" : value === i ? "border-brand bg-brand-soft" : "border-line bg-surface hover:border-brand"} ${done ? "" : "cursor-pointer"}`}>
            <input type="radio" name={name} checked={value === i} disabled={done} onChange={() => onChange?.(i)} className="size-4 shrink-0 accent-[var(--brand)]" />
            <OptionText o={o} />
            {(right || wrong) && <span className="ml-auto text-sm font-semibold">{right ? t("q.right") : t("q.wrong")}</span>}
          </label>
        );
      })}
    </div>
  );
}

/** One practice question with immediate feedback, used on grammar and reading pages. */
export function PracticeCard({ q, n }: { q: Practice; n: number }) {
  const { t, pick } = useI18n();
  const toast = useToast();
  const text = useErrorText();
  const [value, setValue] = useState<Response>(null);
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState<{ correct: boolean; answer: unknown; explanation: Record<string, string> }>();
  const check = async () => {
    setBusy(true);
    try {
      setResult(await api(`/questions/${q.id}/check`, "POST", { response: value }));
    } catch (e) {
      toast(text(e), true);
    }
    setBusy(false);
  };
  const ready = q.type === "order" ? (value as number[])?.length === q.options!.length : value !== null && value !== "";
  return (
    <div className="card p-4">
      <p className="mb-1 text-sm font-semibold text-muted">{t("q.number", { n })}</p>
      {q.stem_zh && <p lang="zh-CN" className="font-zh text-xl whitespace-pre-line">{q.stem_zh}</p>}
      <p className="mb-3">{pick(q.prompt)}</p>
      <Answer type={q.type} options={q.options} value={value} onChange={setValue} answer={result?.answer} name={`p${q.id}`} />
      <div aria-live="polite" className="mt-3">
        {result ? (
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div><p className={`font-semibold ${result.correct ? "text-brand" : "text-seal"}`}>{result.correct ? t("q.correct") : t("q.incorrect")}</p><p className="text-sm whitespace-pre-line text-muted">{pick(result.explanation)}</p></div>
            {!result.correct && <Button small variant="secondary" onClick={() => { setResult(undefined); setValue(null); }}>{t("q.again")}</Button>}
          </div>
        ) : <Button small disabled={!ready} busy={busy} onClick={check}>{t("q.check")}</Button>}
      </div>
    </div>
  );
}
