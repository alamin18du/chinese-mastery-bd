import { Markdown } from "@/components/ui";
import type { P } from "./page";
import { guestOr404, meta, pickText } from "./server";
import type { Text } from "./types";

/** A page whose text is edited in the admin area. */
export function cmsPage(slug: string) {
  const load = () => guestOr404<{ data: { title: Text; body: Text } }>(`/pages/${slug}`);
  async function generateMetadata({ params }: P) {
    const { locale } = await params;
    const { data } = await load();
    return meta(locale, `/${slug}`, pickText(data.title, locale), pickText(data.body, locale).replace(/[#*\n-]+/g, " "));
  }
  async function Page({ params }: P) {
    const { locale } = await params;
    const { data } = await load();
    return <div className="mx-auto max-w-3xl"><h1 className="mb-6 text-4xl">{pickText(data.title, locale)}</h1><Markdown text={pickText(data.body, locale)} /></div>;
  }
  return { generateMetadata, Page };
}
