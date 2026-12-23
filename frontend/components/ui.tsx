"use client";
import { createContext, useCallback, useContext, useEffect, useId, useRef, useState, type ButtonHTMLAttributes, type InputHTMLAttributes, type ReactNode, type SelectHTMLAttributes, type TextareaHTMLAttributes } from "react";
import { A, useI18n } from "@/lib/i18n";
import { useErrorText } from "@/lib/auth";
import { ApiError } from "@/lib/api";

const look = {
  primary: "bg-brand text-brand-ink hover:opacity-90", secondary: "bg-surface border border-line hover:border-brand hover:text-brand", quiet: "text-brand hover:bg-brand-soft", danger: "bg-seal-soft text-seal border border-seal/40 hover:border-seal",
};
type Look = keyof typeof look;
const btn = (v: Look, small?: boolean) => `inline-flex items-center justify-center gap-2 rounded-lg font-semibold transition disabled:opacity-50 ${small ? "min-h-9 px-3 py-1 text-sm" : "min-h-11 px-5 py-2"} ${look[v]}`;

export function Button({ variant = "primary", small, busy, className = "", children, ...p }: ButtonHTMLAttributes<HTMLButtonElement> & { variant?: Look; small?: boolean; busy?: boolean }) {
  return (
    <button type="button" {...p} disabled={p.disabled || busy} aria-busy={busy || undefined} className={`${btn(variant, small)} ${className}`}>
      {busy && <span className="size-4 animate-spin rounded-full border-2 border-current border-t-transparent" aria-hidden />}
      {children}
    </button>
  );
}
export function LinkButton({ variant = "primary", small, className = "", ...p }: { href: string; variant?: Look; small?: boolean; className?: string; children: ReactNode }) {
  return <A {...p} className={`${btn(variant, small)} ${className}`} />;
}

export function Badge({ children, tone = "plain" }: { children: ReactNode; tone?: "plain" | "brand" | "gold" | "seal" }) {
  const c = { plain: "bg-sunken text-muted", brand: "bg-brand-soft text-brand", gold: "bg-gold-soft text-gold-ink", seal: "bg-seal-soft text-seal" }[tone];
  return <span className={`inline-flex items-center rounded px-2 py-0.5 text-xs font-semibold ${c}`}>{children}</span>;
}

type FieldBase = { label: string; hint?: string; error?: string };
function Wrap({ label, hint, error, id, children }: FieldBase & { id: string; children: ReactNode }) {
  return (
    <div className="space-y-1">
      <label htmlFor={id} className="block text-sm font-semibold">{label}</label>
      {children}
      {hint && !error && <p id={`${id}-h`} className="text-sm text-muted">{hint}</p>}
      {error && <p id={`${id}-h`} role="alert" className="text-sm text-seal">{error}</p>}
    </div>
  );
}
export function Input({ label, hint, error, ...p }: FieldBase & InputHTMLAttributes<HTMLInputElement>) {
  const id = useId();
  return <Wrap {...{ label, hint, error, id }}><input id={id} className="field" aria-invalid={!!error} aria-describedby={hint || error ? `${id}-h` : undefined} {...p} /></Wrap>;
}
export function Area({ label, hint, error, ...p }: FieldBase & TextareaHTMLAttributes<HTMLTextAreaElement>) {
  const id = useId();
  return <Wrap {...{ label, hint, error, id }}><textarea id={id} rows={4} className="field" aria-invalid={!!error} aria-describedby={hint || error ? `${id}-h` : undefined} {...p} /></Wrap>;
}
export function Select({ label, hint, error, children, ...p }: FieldBase & SelectHTMLAttributes<HTMLSelectElement>) {
  const id = useId();
  return <Wrap {...{ label, hint, error, id }}><select id={id} className="field" aria-invalid={!!error} {...p}>{children}</select></Wrap>;
}
export function Check({ label, ...p }: { label: ReactNode } & InputHTMLAttributes<HTMLInputElement>) {
  return <label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-5 accent-[var(--brand)]" {...p} /><span>{label}</span></label>;
}

export function Modal({ open, onClose, title, children }: { open: boolean; onClose: () => void; title: string; children: ReactNode }) {
  const ref = useRef<HTMLDialogElement>(null);
  const { t } = useI18n();
  const id = useId();
  useEffect(() => {
    if (open) ref.current?.showModal();
    else ref.current?.close();
  }, [open]);
  return (
    <dialog ref={ref} onClose={onClose} aria-labelledby={id} className="m-auto w-[min(92vw,34rem)] rounded-xl border border-line bg-surface p-0 text-ink backdrop:bg-black/50">
      {open && (
        <div className="p-5">
          <div className="mb-3 flex items-start justify-between gap-4">
            <h2 id={id} className="text-xl">{title}</h2>
            <button type="button" onClick={onClose} aria-label={t("common.close")} className="-m-2 size-11 shrink-0 text-2xl leading-none text-muted">×</button>
          </div>
          {children}
        </div>
      )}
    </dialog>
  );
}

const Toasts = createContext<(text: string, bad?: boolean) => void>(() => {});
export const useToast = () => useContext(Toasts);
export function ToastProvider({ children }: { children: ReactNode }) {
  const [list, setList] = useState<{ id: number; text: string; bad?: boolean }[]>([]);
  const n = useRef(0);
  const show = useCallback((text: string, bad?: boolean) => {
    const id = ++n.current;
    setList((l) => [...l.slice(-2), { id, text, bad }]);
    setTimeout(() => setList((l) => l.filter((x) => x.id !== id)), 5000);
  }, []);
  return (
    <Toasts.Provider value={show}>
      {children}
      <div aria-live="polite" className="pointer-events-none fixed inset-x-0 bottom-4 z-50 flex flex-col items-center gap-2 px-4">
        {list.map((x) => <div key={x.id} className={`rounded-lg px-4 py-3 text-sm font-semibold shadow-lg ${x.bad ? "bg-seal text-surface" : "bg-ink text-bg"}`}>{x.text}</div>)}
      </div>
    </Toasts.Provider>
  );
}

export function Progress({ done, total, label }: { done: number; total: number; label: string }) {
  const p = total ? Math.round((done / total) * 100) : 0;
  return <div role="progressbar" aria-label={label} aria-valuenow={p} aria-valuemin={0} aria-valuemax={100} className="h-2 overflow-hidden rounded-full bg-sunken"><div className="h-full rounded-full bg-brand" style={{ width: `${p}%` }} /></div>;
}

export function Loading({ rows = 3 }: { rows?: number }) {
  const { t } = useI18n();
  return <div role="status" className="space-y-3"><span className="sr-only">{t("common.loading")}</span>{Array.from({ length: rows }, (_, i) => <div key={i} className="h-20 animate-pulse rounded-lg bg-sunken" />)}</div>;
}
export function Empty({ title, children }: { title: string; children?: ReactNode }) {
  return <div className="card px-6 py-10 text-center"><p className="text-lg font-semibold">{title}</p>{children && <div className="mx-auto mt-2 max-w-md text-muted">{children}</div>}</div>;
}
export function ErrorBox({ error, retry }: { error: unknown; retry?: () => void }) {
  const { t } = useI18n();
  const text = useErrorText();
  if (error instanceof ApiError && error.status === 402) return <Locked plan={error.data.required_plan as string} />;
  return <div role="alert" className="card border-seal/40 p-5"><p>{text(error)}</p>{retry && <Button variant="secondary" small className="mt-3" onClick={retry}>{t("common.retry")}</Button>}</div>;
}
/** Shows loading, error or content for a request. */
export function State<T>({ of, children, rows }: { of: { data?: T; error?: unknown; reload: () => void }; children: (d: T) => ReactNode; rows?: number }) {
  if (of.data !== undefined) return <>{children(of.data)}</>;
  return of.error ? <ErrorBox error={of.error} retry={of.reload} /> : <Loading rows={rows} />;
}
export function Locked({ plan }: { plan?: string }) {
  const { t } = useI18n();
  return (
    <div className="card bg-gold-soft p-6">
      <p className="text-lg font-semibold">{t("locked.title")}</p>
      <p className="mt-1">{plan ? t("locked.plan", { plan: plan[0].toUpperCase() + plan.slice(1) }) : t("locked.text")}</p>
      <LinkButton href="/pricing" className="mt-4">{t("locked.cta")}</LinkButton>
    </div>
  );
}

export function Pager({ meta, onPage }: { meta: { page: number; pages: number; total: number }; onPage: (p: number) => void }) {
  const { t } = useI18n();
  if (meta.pages < 2) return null;
  return (
    <nav aria-label={t("common.pages")} className="mt-6 flex items-center justify-center gap-4">
      <Button variant="secondary" small disabled={meta.page <= 1} onClick={() => onPage(meta.page - 1)}>{t("common.previous")}</Button>
      <span className="text-sm tabular-nums">{t("common.pageOf", { page: meta.page, pages: meta.pages })}</span>
      <Button variant="secondary" small disabled={meta.page >= meta.pages} onClick={() => onPage(meta.page + 1)}>{t("common.next")}</Button>
    </nav>
  );
}

export function Table({ head, rows, caption }: { head: ReactNode[]; rows: ReactNode[][]; caption: string }) {
  return (
    <div className="card overflow-x-auto" tabIndex={0} role="region" aria-label={caption}>
      <table className="w-full text-left text-sm">
        <caption className="sr-only">{caption}</caption>
        <thead><tr className="border-b border-line text-muted">{head.map((h, i) => <th key={i} scope="col" className="px-3 py-2.5 font-semibold whitespace-nowrap">{h}</th>)}</tr></thead>
        <tbody>{rows.map((r, i) => <tr key={i} className="border-b border-line last:border-0">{r.map((c, j) => <td key={j} className="px-3 py-2.5 align-top">{c}</td>)}</tr>)}</tbody>
      </table>
    </div>
  );
}

export function PageHead({ title, children }: { title: string; children?: ReactNode }) {
  return <header className="mb-6"><h1 className="text-3xl md:text-4xl">{title}</h1>{children && <div className="mt-2 max-w-2xl text-muted">{children}</div>}</header>;
}

/** Headings, lists, bold and links only. Text is never inserted as HTML. */
export function Markdown({ text }: { text: string }) {
  const inline = (s: string) => s.split(/(\*\*[^*]+\*\*|\[[^\]]+\]\((?:https?:\/\/|\/)[^)\s]+\))/).map((x, i) => {
    const link = x.match(/^\[([^\]]+)\]\(([^)]+)\)$/);
    return link ? <a key={i} href={link[2]} className="text-brand underline">{link[1]}</a> : x.startsWith("**") ? <strong key={i}>{x.slice(2, -2)}</strong> : x;
  });
  return (
    <div className="prose-lite max-w-2xl">
      {text.trim().split(/\n{2,}/).flatMap((b, i) => {
        const lines = b.split("\n");
        const out: ReactNode[] = [];
        if (lines[0].startsWith("## ")) out.push(<h2 key={`${i}h`}>{inline(lines.shift()!.slice(3))}</h2>);
        if (lines.length && lines.every((l) => l.startsWith("- "))) out.push(<ul key={i}>{lines.map((l, j) => <li key={j}>{inline(l.slice(2))}</li>)}</ul>);
        else if (lines.length) out.push(<p key={i}>{inline(lines.join(" "))}</p>);
        return out;
      })}
    </div>
  );
}
