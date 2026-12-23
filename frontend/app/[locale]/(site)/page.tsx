import type { P } from "@/lib/page";
import { guest, meta, serverT } from "@/lib/server";
import type { Bootstrap, Course, Word } from "@/lib/types";
import { Home } from "@/views/home";

export async function generateMetadata({ params }: P) {
  const { locale } = await params;
  const t = await serverT(locale);
  return meta(locale, "", t("home.metaTitle"), t("home.metaText"), { title: { absolute: t("home.metaTitle") } });
}
const CHARS = ["学", "你", "好", "爱", "书"];
export default async function Page() {
  const [boot, courses, daily, plans, ...chars] = await Promise.all([
    guest<Bootstrap>("/bootstrap"), guest<{ data: Course[] }>("/courses"), guest<{ data: Word[] }>("/words/daily?level=1"), guest("/plans"),
    ...CHARS.map((c) => guest(`/characters/${encodeURIComponent(c)}`)),
  ]);
  return <Home boot={boot!} courses={courses!.data} daily={daily!.data} plans={plans as never} chars={chars.filter(Boolean) as never} />;
}
