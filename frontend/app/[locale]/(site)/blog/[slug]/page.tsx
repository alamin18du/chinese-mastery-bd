import { Markdown } from "@/components/ui";
import type { P } from "@/lib/page";
import { guestOr404, meta, pickText, serverT, SITE } from "@/lib/server";
import type { Text } from "@/lib/types";

type Post = { slug: string; published_at: string; updated_at: string; author: string | null; title: Text; excerpt: Text; body: Text };
const load = (slug: string) => guestOr404<{ data: Post }>(`/posts/${encodeURIComponent(slug)}`);
export async function generateMetadata({ params }: P<"slug">) {
  const { locale, slug } = await params;
  const { data } = await load(slug);
  return meta(locale, `/blog/${slug}`, pickText(data.title, locale), pickText(data.excerpt, locale));
}
export default async function Page({ params }: P<"slug">) {
  const { locale, slug } = await params;
  const { data: p } = await load(slug);
  const t = await serverT(locale);
  const title = pickText(p.title, locale);
  const url = `${SITE}/${locale}/blog/${slug}`;
  const ld = { "@context": "https://schema.org", "@type": "Article", headline: title, datePublished: p.published_at, dateModified: p.updated_at, inLanguage: locale, author: { "@type": p.author ? "Person" : "Organization", name: p.author ?? "Chinese Mastery BD" }, mainEntityOfPage: url };
  const share = [["Facebook", `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(url)}`], ["WhatsApp", `https://wa.me/?text=${encodeURIComponent(`${title} ${url}`)}`], ["X", `https://x.com/intent/post?url=${encodeURIComponent(url)}&text=${encodeURIComponent(title)}`]];
  return (
    <article className="mx-auto max-w-3xl"><script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(ld).replace(/</g, "\\u003c") }} />
      <h1 className="text-4xl">{title}</h1><p className="mt-2 mb-8 text-muted">{new Intl.DateTimeFormat(locale, { dateStyle: "long", timeZone: "Asia/Dhaka" }).format(new Date(p.published_at))}{p.author && ` · ${p.author}`}</p>
      <Markdown text={pickText(p.body, locale)} />
      <p className="mt-10 flex gap-4 border-t border-line pt-4">{t("blog.share")}: {share.map(([n, u]) => <a key={n} href={u} target="_blank" rel="noopener noreferrer" className="font-semibold text-brand underline">{n}</a>)}</p>
    </article>
  );
}
