import Link from "next/link";
import { PageHead } from "@/components/ui";
import type { P } from "@/lib/page";
import { guest, meta, pickText, serverT } from "@/lib/server";
import type { Page as List, Text } from "@/lib/types";

export async function generateMetadata({ params }: P) {
  const { locale } = await params;
  const t = await serverT(locale);
  return meta(locale, "/blog", t("nav.blog"), t("nav.blog.meta"));
}
export default async function Page({ params, searchParams }: P & { searchParams: Promise<{ page?: string }> }) {
  const { locale } = await params;
  const page = Math.max(1, Number((await searchParams).page) || 1);
  const t = await serverT(locale);
  const r = (await guest<List<{ slug: string; published_at: string; title: Text; excerpt: Text }>>(`/posts?page=${page}`))!;
  const date = new Intl.DateTimeFormat(locale, { dateStyle: "long", timeZone: "Asia/Dhaka" });
  return (
    <div className="mx-auto max-w-3xl"><PageHead title={t("nav.blog")} />
      <ul>{r.data.map((p) => <li key={p.slug} className="border-t border-line py-6"><h2 className="text-2xl"><Link href={`/${locale}/blog/${p.slug}`} className="hover:text-brand">{pickText(p.title, locale)}</Link></h2><p className="text-sm text-muted">{date.format(new Date(p.published_at))}</p><p className="mt-2">{pickText(p.excerpt, locale)}</p></li>)}</ul>
      <nav className="flex justify-between font-semibold text-brand underline">{page > 1 ? <Link href={`?page=${page - 1}`}>{t("common.previous")}</Link> : <span />}{page < r.meta.pages && <Link href={`?page=${page + 1}`}>{t("common.next")}</Link>}</nav>
    </div>
  );
}
