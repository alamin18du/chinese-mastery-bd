import type { P } from "@/lib/page";
import { guest, meta, serverT } from "@/lib/server";
import { PricingPage } from "@/views/pricing";

export async function generateMetadata({ params }: P) {
  const { locale } = await params;
  const t = await serverT(locale);
  return meta(locale, "/pricing", t("nav.pricing"), t("nav.pricing.meta"));
}
export default async function Page() {
  return <PricingPage data={(await guest("/plans", 60)) as never} />;
}
