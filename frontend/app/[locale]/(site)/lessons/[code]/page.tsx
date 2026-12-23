import type { P } from "@/lib/page";
import { guestOr404, meta, pickText, serverT } from "@/lib/server";
import { LessonView } from "@/views/courses";

// eslint-disable-next-line @typescript-eslint/no-explicit-any
const load = (id: string) => guestOr404<{ data: any }>(`/lessons/${encodeURIComponent(id)}`);
export async function generateMetadata({ params }: P<"code">) {
  const { locale, code: raw } = await params;
  const id = decodeURIComponent(raw);
  const { data: d } = await load(id);
  const t = await serverT(locale);
  return meta(locale, `/lessons/${encodeURIComponent(id)}`, `${pickText(d.title, locale)} (HSK ${d.level})`, t("meta.lesson", { title: pickText(d.title, locale), level: d.level }));
}
export default async function Page({ params }: P<"code">) {
  const id = decodeURIComponent((await params).code);
  return <LessonView code={id} initial={await load(id)} />;
}
