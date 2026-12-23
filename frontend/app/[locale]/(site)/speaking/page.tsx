import { Suspense } from "react";
import { Loading } from "@/components/ui";
import type { P } from "@/lib/page";
import { meta, serverT } from "@/lib/server";
import { SpeakingPage } from "@/views/speaking";

export async function generateMetadata({ params }: P) {
  const { locale } = await params;
  const t = await serverT(locale);
  return meta(locale, "/speaking", t("nav.speaking"), t("nav.speaking.meta"));
}
export default function Page() {
  return <Suspense fallback={<Loading />}><SpeakingPage /></Suspense>;
}
