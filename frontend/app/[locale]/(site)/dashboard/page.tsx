import { Suspense } from "react";
import { Loading } from "@/components/ui";
import type { P } from "@/lib/page";
import { meta, serverT } from "@/lib/server";
import { Dashboard } from "@/views/dashboard";

export async function generateMetadata({ params }: P) {
  const { locale } = await params;
  const t = await serverT(locale);
  return meta(locale, "/dashboard", t("nav.dashboard"), t("nav.dashboard.meta"), { robots: { index: false } });
}
export default function Page() {
  return <Suspense fallback={<Loading />}><Dashboard /></Suspense>;
}
