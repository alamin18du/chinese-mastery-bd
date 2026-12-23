import type { MetadataRoute } from "next";
import { LOCALES } from "@/lib/locales";
import { guest, SITE } from "@/lib/server";

export const dynamic = "force-dynamic";
export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const s = (await guest<Record<string, (string | number)[]>>("/sitemap", 3600))!;
  const e = (base: string, ids: (string | number)[]) => ids.map((id) => `/${base}/${encodeURIComponent(id)}`);
  const paths = ["", "/courses", "/vocabulary", "/grammar", "/reading", "/listening", "/speaking", "/writing", "/hanzi", "/pinyin", "/dictionary", "/exams", "/pricing", "/blog", "/about", "/terms", "/privacy", "/refund-policy",
    ...e("courses", s.courses), ...e("vocabulary", s.words), ...e("grammar", s.grammar), ...e("hanzi", s.characters), ...e("reading", s.articles), ...e("blog", s.posts)];
  return paths.map((p) => ({ url: `${SITE}/en${p}`, alternates: { languages: Object.fromEntries(LOCALES.map((l) => [l, `${SITE}/${l}${p}`])) } }));
}
