import { Suspense } from "react";
import { Loading } from "@/components/ui";
import type { P } from "@/lib/page";
import { meta, serverT } from "@/lib/server";
import { HistoryPage } from "@/views/exams";

export async function generateMetadata({ params }: P) {
  const { locale } = await params;
  const t = await serverT(locale);
  return meta(locale, "/attempts", t("exam.history"), t("exam.history.meta"), { robots: { index: false } });
}
export default function Page() {
  return <Suspense fallback={<Loading />}><HistoryPage /></Suspense>;
}
