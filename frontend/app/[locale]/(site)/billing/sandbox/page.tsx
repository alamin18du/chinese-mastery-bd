import { Suspense } from "react";
import { Loading } from "@/components/ui";
import type { P } from "@/lib/page";
import { meta, serverT } from "@/lib/server";
import { SandboxPage } from "@/views/pricing";

export async function generateMetadata({ params }: P) {
  const { locale } = await params;
  const t = await serverT(locale);
  return meta(locale, "/billing/sandbox", t("sandbox.title"), t("sandbox.title.meta"), { robots: { index: false } });
}
export default function Page() {
  return <Suspense fallback={<Loading />}><SandboxPage /></Suspense>;
}
