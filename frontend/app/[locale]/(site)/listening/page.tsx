import { Suspense } from "react";
import { Loading } from "@/components/ui";
import type { P } from "@/lib/page";
import { meta, serverT } from "@/lib/server";
import { ArticleList } from "@/views/reading";

export async function generateMetadata({ params }: P) {
  const { locale } = await params;
  const t = await serverT(locale);
  return meta(locale, "/listening", t("nav.listening"), t("nav.listening.meta"));
}
export default function Page() {
  return <Suspense fallback={<Loading />}><ArticleList listening /></Suspense>;
}
