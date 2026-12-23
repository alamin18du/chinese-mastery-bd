import type { P } from "@/lib/page";
import { guestOr404, meta, pickText, serverT } from "@/lib/server";
import { HanziView } from "@/views/speaking";

// eslint-disable-next-line @typescript-eslint/no-explicit-any
const load = (id: string) => guestOr404<{ data: any }>(`/characters/${encodeURIComponent(id)}`);
export async function generateMetadata({ params }: P<"char">) {
  const { locale, char: raw } = await params;
  const id = decodeURIComponent(raw);
  const { data: d } = await load(id);
  const t = await serverT(locale);
  return meta(locale, `/hanzi/${encodeURIComponent(id)}`, `${d.hanzi} ${d.pinyin[0]}: ${t("nav.hanzi")}`, t("meta.hanzi", { hanzi: d.hanzi, strokes: d.strokes, meaning: pickText(d.meaning, locale) }));
}
export default async function Page({ params }: P<"char">) {
  const id = decodeURIComponent((await params).char);
  return <HanziView hanzi={id} initial={await load(id)} />;
}
