import { Suspense } from "react";
import { Loading } from "@/components/ui";
import type { P } from "@/lib/page";
import { meta, serverT } from "@/lib/server";
import { ProfilePage } from "@/views/account";

export async function generateMetadata({ params }: P) {
  const { locale } = await params;
  const t = await serverT(locale);
  return meta(locale, "/profile", t("nav.profile"), t("nav.profile.meta"), { robots: { index: false } });
}
export default function Page() {
  return <Suspense fallback={<Loading />}><ProfilePage /></Suspense>;
}
