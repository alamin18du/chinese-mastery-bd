import type { P } from "@/lib/page";
import { guestOr404, meta, pickText, serverT } from "@/lib/server";
import { WordView } from "@/views/words";

// eslint-disable-next-line @typescript-eslint/no-explicit-any
const load = (id: string) => guestOr404<{ data: any }>(`/words/${encodeURIComponent(id)}`);
export async function generateMetadata({ params }: P<"id">) {
  const { locale, id: raw } = await params;
  const id = decodeURIComponent(raw);
  const { data: d } = await load(id);
  const t = await serverT(locale);
  return meta(locale, `/vocabulary/${encodeURIComponent(id)}`, `${d.hanzi} (${d.pinyin}): ${pickText(d.meaning, locale)}`, t("meta.word", { hanzi: d.hanzi, pinyin: d.pinyin, meaning: pickText(d.meaning, locale), level: d.level }));
}
export default async function Page({ params }: P<"id">) {
  const id = decodeURIComponent((await params).id);
  return <WordView id={id} initial={await load(id)} />;
}
