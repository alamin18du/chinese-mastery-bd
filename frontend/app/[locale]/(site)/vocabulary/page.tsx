import { Suspense } from "react";
import { Loading } from "@/components/ui";
import type { P } from "@/lib/page";
import { meta, serverT } from "@/lib/server";
import { WordList } from "@/views/words";

export async function generateMetadata({ params }: P) {
  const { locale } = await params;
  const t = await serverT(locale);
  return meta(locale, "/vocabulary", t("nav.vocabulary"), t("nav.vocabulary.meta"));
}
export default function Page() {
  return <Suspense fallback={<Loading />}><WordList /></Suspense>;
}
