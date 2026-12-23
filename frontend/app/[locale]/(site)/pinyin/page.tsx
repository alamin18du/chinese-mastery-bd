import type { P } from "@/lib/page";
import { guest, meta, serverT } from "@/lib/server";
import { PinyinPage } from "@/views/speaking";

export async function generateMetadata({ params }: P) {
  const { locale } = await params;
  const t = await serverT(locale);
  return meta(locale, "/pinyin", t("nav.pinyin"), t("nav.pinyin.meta"));
}
export default async function Page() {
  return <PinyinPage initial={(await guest("/pinyin")) as never} />;
}
