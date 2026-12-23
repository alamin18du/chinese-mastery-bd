import type { P } from "@/lib/page";
import { guestOr404, meta, pickText, SITE } from "@/lib/server";
import { CourseView } from "@/views/courses";

// eslint-disable-next-line @typescript-eslint/no-explicit-any
const load = (slug: string) => guestOr404<{ data: any }>(`/courses/${encodeURIComponent(slug)}`);
export async function generateMetadata({ params }: P<"slug">) {
  const { locale, slug } = await params;
  const { data: d } = await load(slug);
  return meta(locale, `/courses/${slug}`, pickText(d.title, locale), pickText(d.summary, locale));
}
export default async function Page({ params }: P<"slug">) {
  const { locale, slug } = await params;
  const initial = await load(slug);
  const d = initial.data;
  const ld = { "@context": "https://schema.org", "@type": "Course", name: pickText(d.title, locale), description: pickText(d.summary, locale), inLanguage: locale, educationalLevel: `HSK ${d.level}`, url: `${SITE}/${locale}/courses/${slug}`, provider: { "@type": "Organization", name: "Chinese Mastery BD", url: SITE } };
  return <><script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(ld).replace(/</g, "\\u003c") }} /><CourseView slug={slug} initial={initial} /></>;
}
