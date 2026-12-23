import { Suspense } from "react";
import { Loading } from "@/components/ui";
import type { P } from "@/lib/page";
import { meta, serverT } from "@/lib/server";
import { ExamList } from "@/views/exams";

export async function generateMetadata({ params }: P) {
  const { locale } = await params;
  const t = await serverT(locale);
  return meta(locale, "/exams", t("nav.exams"), t("nav.exams.meta"));
}
export default function Page() {
  return <Suspense fallback={<Loading />}><ExamList /></Suspense>;
}
