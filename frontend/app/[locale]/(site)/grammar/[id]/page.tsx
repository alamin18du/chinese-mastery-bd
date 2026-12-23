import type { P } from "@/lib/page";
import { guestOr404, meta, pickText, serverT } from "@/lib/server";
import { GrammarView } from "@/views/grammar";

// eslint-disable-next-line @typescript-eslint/no-explicit-any
const load = (id: string) => guestOr404<{ data: any }>(`/grammar/${encodeURIComponent(id)}`);
export async function generateMetadata({ params }: P<"id">) {
  const { locale, id: raw } = await params;
  const id = decodeURIComponent(raw);
  const { data: d } = await load(id);
  const t = await serverT(locale);
  return meta(locale, `/grammar/${encodeURIComponent(id)}`, `${d.pattern} (HSK ${d.level})`, t("meta.grammar", { pattern: d.pattern, level: d.level, text: pickText(d.explanation, locale) }));
}
export default async function Page({ params }: P<"id">) {
  const id = decodeURIComponent((await params).id);
  return <GrammarView id={id} initial={await load(id)} />;
}
