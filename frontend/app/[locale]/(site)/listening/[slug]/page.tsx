import type { P } from "@/lib/page";
import { guestOr404, meta, pickText, serverT } from "@/lib/server";
import { ArticleView } from "@/views/reading";

// eslint-disable-next-line @typescript-eslint/no-explicit-any
const load = (id: string) => guestOr404<{ data: any }>(`/articles/${encodeURIComponent(id)}`);
export async function generateMetadata({ params }: P<"slug">) {
  const { locale, slug: raw } = await params;
  const id = decodeURIComponent(raw);
  const { data: d } = await load(id);
  const t = await serverT(locale);
  return meta(locale, `/listening/${encodeURIComponent(id)}`, `${d.title_zh}: ${pickText(d.title, locale)}`, t("meta.article", { title: pickText(d.title, locale), level: d.level }));
}
export default async function Page({ params }: P<"slug">) {
  const id = decodeURIComponent((await params).slug);
  return <ArticleView slug={id} initial={await load(id)} listening />;
}
