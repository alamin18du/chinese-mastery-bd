import { Suspense } from "react";
import { Loading } from "@/components/ui";
import type { P } from "@/lib/page";
import { meta, serverT } from "@/lib/server";
import { GrammarList } from "@/views/grammar";

export async function generateMetadata({ params }: P) {
  const { locale } = await params;
  const t = await serverT(locale);
  return meta(locale, "/grammar", t("nav.grammar"), t("nav.grammar.meta"));
}
export default function Page() {
  return <Suspense fallback={<Loading />}><GrammarList /></Suspense>;
}
