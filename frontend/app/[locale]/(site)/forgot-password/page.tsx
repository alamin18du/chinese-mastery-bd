import { Suspense } from "react";
import { Loading } from "@/components/ui";
import type { P } from "@/lib/page";
import { meta, serverT } from "@/lib/server";
import { ForgotPage } from "@/views/account";

export async function generateMetadata({ params }: P) {
  const { locale } = await params;
  const t = await serverT(locale);
  return meta(locale, "/forgot-password", t("auth.forgotTitle"), t("auth.forgotTitle.meta"), { robots: { index: false } });
}
export default function Page() {
  return <Suspense fallback={<Loading />}><ForgotPage /></Suspense>;
}
