import type { P } from "@/lib/page";
import { guestOr404, meta, pickText, serverT } from "@/lib/server";
import type { Text } from "@/lib/types";
import { ExamStart } from "@/views/exams";

export async function generateMetadata({ params }: P<"slug">) {
  const { locale, slug } = await params;
  const { data } = await guestOr404<{ data: { title: Text } }>(`/tests/${encodeURIComponent(slug)}`);
  return meta(locale, `/exams/${slug}`, pickText(data.title, locale), (await serverT(locale))("nav.exams.meta"));
}
export default async function Page({ params }: P<"slug">) {
  return <ExamStart slug={(await params).slug} />;
}
