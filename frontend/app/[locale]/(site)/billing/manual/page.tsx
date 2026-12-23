import { Suspense } from "react";
import { Loading } from "@/components/ui";
import type { P } from "@/lib/page";
import { meta, serverT } from "@/lib/server";
import { ManualPayment } from "@/views/pricing";

export async function generateMetadata({ params }: P) {
  const { locale } = await params;
  const t = await serverT(locale);
  return meta(locale, "/billing/manual", t("manual.title"), t("manual.title.meta"), { robots: { index: false } });
}
export default function Page() {
  return <Suspense fallback={<Loading />}><ManualPayment /></Suspense>;
}
